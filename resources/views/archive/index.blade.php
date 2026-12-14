@extends('layouts.app')

@section('title', 'جامعة إب - المستودع الرقمي والأرشيف')

@section('content')
@php
    $canCreateArchive = \App\Models\AppUser::canCurrent('archive.create');
    $canUpdateArchive = \App\Models\AppUser::canCurrent('archive.update');
    $canManageArchive = $canCreateArchive || $canUpdateArchive;
    $canManageConfidentialDocs = \App\Models\AppUser::current()?->canViewConfidentialDocuments() ?? false;
    $canDeleteArchive = (\App\Models\AppUser::current()?->isSystemOwner() ?? false)
        && \App\Models\AppUser::canCurrent('archive.delete');
@endphp
<div id="archive-workspace" class="flex-1 lg:min-h-0 flex flex-col lg:flex-row gap-2 lg:gap-1.5 lg:overflow-hidden pb-12 lg:pb-0 transition-opacity duration-150">

    @include('archive.partials._tabs_bar', ['activeArchiveTab' => 'index', 'totalDocsCount' => $totalDocsCount, 'totalVersionsCount' => $totalVersionsCount, 'documentTypes' => $documentTypes, 'faculties' => $faculties, 'isGlobalPrivileged' => $isGlobalPrivileged])

    @include('archive.partials._folder_tree')

    <div id="archive-center-panel" class="flex-1 min-w-0 lg:min-h-0 bg-white border border-slate-200 shadow-xs flex flex-col rounded-lg lg:h-full lg:overflow-hidden relative">

        <div id="archive-inline-preview" class="hidden flex-1 min-h-[60vh] lg:min-h-0 flex-col relative bg-slate-800">
            <div class="flex items-center justify-between gap-2 px-3 py-2 bg-slate-900 text-white border-b border-white/10 shrink-0">
                <span class="text-xs font-bold text-slate-200 truncate">معاينة الوثيقة</span>
                <button type="button"
                        onclick="closeArchiveDocumentInCenter()"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-white/10 hover:bg-white/20 text-white text-compact font-bold border border-white/15 cursor-pointer transition shrink-0"
                        title="إغلاق المعاينة">
                    <i class="fa-solid fa-xmark"></i>
                    <span>إغلاق</span>
                </button>
            </div>
            <iframe id="archive-inline-preview-iframe" title="معاينة الملف" class="hidden h-full w-full flex-1 border-0 bg-white"></iframe>
            <div id="archive-inline-preview-image-wrap" class="hidden h-full w-full flex-1 items-center justify-center overflow-auto p-2">
                <img id="archive-inline-preview-image" src="" alt="صورة الوثيقة" class="max-h-full max-w-full object-contain">
            </div>
            <div id="archive-inline-preview-placeholder" class="m-auto w-full max-w-md rounded-xl border border-slate-200 bg-white p-5 sm:p-6 text-center shadow-lg">
                <i class="fa-solid fa-file-circle-question mb-3 text-2xl text-amber-600"></i>
                <p id="archive-inline-preview-message" class="text-xs font-semibold leading-relaxed text-slate-700">اختر وثيقة من القائمة الجانبية لعرضها هنا.</p>
                <a id="archive-inline-preview-download" href="#"
                   class="hidden mt-3 items-center gap-1 rounded bg-primary px-2.5 py-1.5 text-compact font-bold text-white hover:bg-primary-dark">
                    <i class="fa-solid fa-download"></i>
                    تنزيل الملف
                </a>
            </div>
        </div>

        @php
            $centerActiveUnitId = (string) request('unit_id', '');
            $centerActiveRootId = '';
            if ($centerActiveUnitId !== '') {
                $findCenterRoot = function ($node, string $targetId) use (&$findCenterRoot, $archiveUnitsByParent): bool {
                    if ((string) $node->organizational_unit_id === $targetId) return true;
                    foreach ($archiveUnitsByParent[$node->organizational_unit_id] ?? [] as $child) {
                        if ($findCenterRoot($child, $targetId)) return true;
                    }
                    return false;
                };
                foreach ($faculties as $fac) {
                    if ($findCenterRoot($fac, $centerActiveUnitId)) {
                        $centerActiveRootId = (string) $fac->organizational_unit_id;
                        break;
                    }
                }
            }
            $showSubunitsBox = $faculties->count() > 0 && ($centerActiveRootId === '' || ($archiveUnitsByParent[$centerActiveRootId] ?? collect())->isNotEmpty());
        @endphp

        <div id="archive-tree-container" class="flex-1 min-h-0 flex flex-col overflow-y-auto no-scrollbar px-2.5 py-2 text-xs">
            @if($faculties->count() > 0)
                <ul id="archive-center-tree-list" class="space-y-1 lg:space-y-0.5">
                    @foreach($faculties as $fac)
                        @php
                            $isRootVisible = $centerActiveRootId === '' || $centerActiveRootId === (string) $fac->organizational_unit_id;
                        @endphp
                        <div class="archive-center-root-group {{ $isRootVisible ? '' : 'lg:hidden' }}" data-root-group-id="{{ $fac->organizational_unit_id }}">
                            @include('archive.partials._folder_tree_node', [
                                'node'                 => $fac,
                                'depth'                => 2,
                                'rootId'               => $fac->organizational_unit_id,
                                'archiveUnitsByParent' => $archiveUnitsByParent ?? collect(),
                                'staffCountsByUnit'    => $staffCountsByUnit,
                                'docCountsByUnit'      => $docCountsByUnit,
                            ])
                        </div>
                    @endforeach
                </ul>
            @else
                <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
            @endif
        </div>
    </div>

    @include('archive.partials._stats_panel')

@if($canManageArchive)
<x-modal id="directUploadModal" title="أرشفة وثيقة جديدة في المستودع" icon="fa-solid fa-cloud-arrow-up" iconClass="text-primary" headerClass="bg-slate-50 border-b border-slate-200 text-slate-800" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-lg">
        <form method="POST" action="{{ route('archive.store') }}" enctype="multipart/form-data" onsubmit="return validateArchiveUploadEmp()" class="p-3.5 sm:p-4 text-xs space-y-2.5">
            @csrf
            <div id="archive-upload-emp-picker">
                <label class="block font-bold mb-1 text-slate-700">الكادر المعني بالوثيقة: <span class="text-rose-600">*</span></label>
                <input type="hidden" name="employee_id" id="archive_upload_employee_id" value="">
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                    <input type="search"
                           id="archive-emp-search-input"
                           value=""
                           data-search-url="{{ route('employees.search') }}"
                           autocomplete="off"
                           placeholder="ابحث عن الكادر بالاسم أو الرقم الوظيفي..."
                           oninput="debouncedArchiveEmpSearch(this)"
                           class="w-full bg-slate-50 border border-slate-300 pr-8 pl-2.5 py-1.5 text-xs focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                    <div id="archive-emp-search-results"
                         class="hidden absolute right-0 left-0 top-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg max-h-48 overflow-y-auto no-scrollbar z-50 divide-y divide-slate-100">
                    </div>
                </div>
                <p id="archive-upload-emp-error" class="hidden mt-1 text-compact text-rose-600 font-semibold">يرجى البحث واختيار الكادر المعني من القائمة.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تصنيف الوثيقة: <span class="text-rose-600">*</span></label>
                    <select name="document_type_id" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
                        @foreach($documentTypes as $dt)
                            <option value="{{ $dt->document_type_id }}">{{ $dt->type_name_ar }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم الربط الآلي / القيد:</label>
                    <input type="text" name="auto_link_number" placeholder="رقم القيد أو القرار..." class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">عنوان وموضوع الوثيقة: <span class="text-rose-600">*</span></label>
                <input type="text" name="document_title" required placeholder="مثال: شهادة دكتوراه، قرار ترقية، وثيقة هوية..." class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ الوثيقة:</label>
                    <input type="date" name="document_date" value="{{ date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">ملف الوثيقة (PDF أو صورة حتى 50MB): <span class="text-rose-600">*</span></label>
                    <input type="file" name="document_file" required accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 p-1 text-xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs text-xs">
                </div>
            </div>
            @if($canManageConfidentialDocs)
                <div class="flex items-center gap-2 pt-1">
                    <input type="checkbox" id="conf_check" name="is_confidential" value="1" class="rounded text-primary border-slate-300">
                    <label for="conf_check" class="text-slate-700 font-medium cursor-pointer">وثيقة سرية / محمية</label>
                </div>
            @endif
            <x-modal-footer closeId="directUploadModal" submitLabel="رفع وأرشفة" submitIcon="fa-solid fa-cloud-arrow-up text-xs" />
        </form>
</x-modal>

<x-modal id="upgradeVersionModal" title="ترقية إصدار الوثيقة الأرشيفية" icon="fa-solid fa-code-branch" iconClass="text-primary" headerClass="bg-slate-50 border-b border-slate-200 text-slate-800" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-md">
        <form id="form-upgrade-version" method="POST" action="" enctype="multipart/form-data" class="p-3.5 sm:p-4 text-xs space-y-3">
            @csrf
            <div class="bg-slate-50 border border-slate-200 rounded-md p-2.5 text-slate-800">
                <div class="font-bold text-xs mb-0.5 text-primary" id="upgrade_doc_title"></div>
                <div class="text-compact text-slate-600" id="upgrade_doc_meta"></div>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">الملف الإلكتروني المحدث (PDF أو صورة حتى 50MB): <span class="text-rose-600">*</span></label>
                <input type="file" name="document_file" required accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 p-1 text-xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs text-xs">
            </div>
            <p class="text-compact text-slate-500 leading-relaxed">
                <i class="fa-solid fa-shield-halved text-emerald-600"></i> سيتم أرشفة النسخة السابقة تلقائياً وتعيين الملف الجديد كإصدار حالي مع حساب بصمة رقمية SHA-256 جديدة.
            </p>
            <x-modal-footer closeId="upgradeVersionModal" submitLabel="تأكيد الترقية" submitIcon="fa-solid fa-upload text-xs" />
        </form>
</x-modal>
@endif

<x-modal id="manageVersionsModal" title="سجل إصدارات الوثيقة" titleId="versions_modal_title" icon="fa-solid fa-layer-group" iconClass="text-gold" headerClass="bg-slate-900 text-white" maxWidth="max-w-2xl">
        <div class="p-4 space-y-3 text-xs">
            <div class="bg-slate-50 border border-slate-200 rounded p-2.5 text-slate-700 font-medium" id="versions_modal_meta"></div>
            <div class="overflow-x-auto no-scrollbar border border-slate-200 rounded">
                <table class="w-full text-right text-xs">
                    <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact">
                        <tr>
                            <th class="p-2 text-center">الإصدار</th>
                            <th class="p-2">اسم الملف</th>
                            <th class="p-2 text-center">الحجم</th>
                            <th class="p-2 text-center">التاريخ</th>
                            <th class="p-2 text-center">الحالة</th>
                            <th class="p-2 text-center">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="versions_modal_tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>
</x-modal>

@if($canUpdateArchive)
<x-modal id="archiveEditMetaModal" title="تعديل البيانات الوصفية للوثيقة" icon="fa-solid fa-pen-to-square" iconClass="text-gold" headerClass="bg-slate-900 text-white" maxWidth="max-w-md">
        <form id="form-archive-edit-meta" method="POST" action="" class="p-4 text-xs space-y-3">
            @csrf
            @method('PUT')
            <div>
                <label class="block font-bold mb-1 text-slate-700">تصنيف الوثيقة: <span class="text-rose-600">*</span></label>
                <select name="document_type_id" id="arch_meta_type_id" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs font-medium rounded-md">
                    @foreach($documentTypes as $dt)
                        <option value="{{ $dt->document_type_id }}">{{ $dt->type_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">عنوان الوثيقة: <span class="text-rose-600">*</span></label>
                <input type="text" name="document_title" id="arch_meta_title" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs font-bold rounded-md">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم القيد / الربط الآلي:</label>
                    <input type="text" name="auto_link_number" id="arch_meta_link_num" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ الوثيقة:</label>
                    <input type="date" name="document_date" id="arch_meta_date" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs font-mono rounded-md">
                </div>
            </div>
            @if($canManageConfidentialDocs)
                <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_confidential" id="arch_meta_confidential" value="1" class="rounded text-primary">
                    <span>وثيقة سرية / محمية</span>
                </label>
            @endif
            <x-modal-footer closeId="archiveEditMetaModal" submitLabel="حفظ التعديلات" submitIcon="" />
        </form>
</x-modal>
@endif

<script type="application/json" id="archive-page-config">@json(['canManageArchive' => $canManageArchive, 'canDeleteArchive' => $canDeleteArchive])</script>
</div>
@endsection
