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
<div id="archive-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-12 lg:pb-0 transition-opacity duration-150">

    @include('archive.partials._tabs_bar', ['activeArchiveTab' => 'index', 'totalDocsCount' => $totalDocsCount, 'totalVersionsCount' => $totalVersionsCount, 'documentTypes' => $documentTypes, 'faculties' => $faculties, 'isGlobalPrivileged' => $isGlobalPrivileged])

    <!-- مساحة العمل: شجرة الوحدات، قائمة الوثائق، وملخص قابل للطي -->
    <div class="lg:flex-1 lg:min-h-0 flex flex-col lg:overflow-hidden">
        <div class="lg:flex-1 min-w-0 lg:min-h-0 w-full flex flex-col lg:flex-row gap-2 lg:gap-1.5 lg:h-full lg:overflow-hidden">
            @include('archive.partials._folder_tree')
            <div class="lg:flex-1 min-w-0 min-h-[280px] lg:min-h-0 bg-white border border-slate-200 flex flex-col rounded-lg overflow-hidden relative">

        <div id="archive-inline-preview" class="hidden flex-1 min-h-[260px] lg:min-h-0 flex-col relative bg-slate-800 p-3 sm:p-0">
            <button type="button"
                    onclick="closeArchiveDocumentInCenter()"
                    class="absolute top-2.5 left-2.5 z-20 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-900/80 hover:bg-slate-900 text-white text-compact font-bold border border-white/15 shadow-sm cursor-pointer transition"
                    title="إغلاق المعاينة">
                <i class="fa-solid fa-xmark"></i>
                <span>إغلاق</span>
            </button>
            <iframe id="archive-inline-preview-iframe" title="معاينة الملف" class="hidden h-full w-full flex-1 border-0 bg-white"></iframe>
            <div id="archive-inline-preview-image-wrap" class="hidden h-full w-full flex-1 items-center justify-center overflow-auto">
                <img id="archive-inline-preview-image" src="" alt="صورة الوثيقة" class="h-full w-full object-contain">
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

        <div id="archive-document-list" class="flex flex-1 min-h-0 flex-col">
        <!-- بطاقات الهاتف لوثائق الأرشيف -->
        <div class="md:hidden divide-y divide-slate-200">
            @forelse($documents as $index => $doc)
                @php 
                    $v = $doc->currentVersion ?? $doc->versions->first(); 
                    $hasFile = $v && $v->file_size_bytes > 0;
                @endphp
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="font-extrabold text-slate-900 flex items-center gap-1.5">
                                <i class="fa-regular fa-file-lines text-primary shrink-0"></i>
                                <span class="truncate">{{ $doc->document_title }}</span>
                            </div>
                            <div class="text-compact text-slate-500 mt-0.5">
                                @if($doc->employee)
                                    <a href="{{ route('employees.show', $doc->employee->employee_id) }}" class="font-bold text-primary hover:underline">
                                        {{ $doc->employee->full_name_ar }}
                                    </a>
                                    <span class="font-mono text-slate-400">({{ $doc->employee->employee_number }})</span>
                                @else
                                    <span>سجل عام</span>
                                @endif
                            </div>
                        </div>
                        <span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-2xs border border-slate-200 shrink-0 font-bold">
                            {{ $doc->documentType?->type_name_ar ?? 'عام' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-1.5 text-2xs-plus">
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">القيد</span><strong class="font-mono">{{ $doc->auto_link_number ?? '—' }}</strong></div>
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">الحجم</span><strong class="font-mono">{{ $hasFile ? number_format($v->file_size_bytes / 1024, 0) . ' KB' : 'ورقي' }}</strong></div>
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">التاريخ</span><strong class="font-mono">{{ $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—') }}</strong></div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-100">
                        @if($v)
                            @php $viewerData = $doc->toViewerPayload($v); @endphp
                            <a href="{{ route('archive.preview', $v->document_version_id) }}"
                               data-doc-viewer="{{ json_encode($viewerData, JSON_UNESCAPED_UNICODE) }}"
                               class="flex-1 justify-center bg-primary-surface text-primary px-2.5 py-1.5 rounded font-bold inline-flex items-center gap-1">
                                <i class="fa-regular fa-eye"></i> معاينة
                            </a>
                            @if($hasFile)
                                <a href="{{ route('archive.download', $v->document_version_id) }}" class="px-2.5 py-1.5 bg-slate-100 text-slate-700 rounded border border-slate-200 font-bold inline-flex items-center gap-1">
                                    <i class="fa-solid fa-download"></i>
                                </a>
                            @endif
                        @endif
                        @if($canUpdateArchive)
                            <x-button type="button" variant="secondary" size="sm" class="rounded" data-update-url="{{ route('archive.update_metadata', $doc->document_id) }}" :data-doc="$doc->toJson()" onclick="openArchiveEditMetaModal(this)" title="تعديل بيانات وربط الوثيقة" icon="fa-solid fa-pen-to-square text-slate-600 text-2xs">
                                تعديل
                            </x-button>
                        @endif
                        @if($canCreateArchive)
                            <x-button type="button" variant="secondary" size="sm" class="rounded" data-upgrade-url="{{ route('archive.versions.store', $doc->document_id) }}" :data-doc="$doc->toJson()" onclick="upgradeDocVersion(this)" icon="fa-solid fa-cloud-arrow-up text-primary text-2xs">
                                ترقية
                            </x-button>
                        @endif
                        <x-button type="button" variant="secondary" size="sm" class="rounded font-mono" :data-doc="$doc->toJson()" onclick="openVersionsModal(this)" icon="fa-solid fa-layer-group text-slate-500 text-2xs">
                            v{{ $doc->versions_count ?? 0 }}
                        </x-button>
                        @if($canDeleteArchive)
                            <x-delete-button :action="route('archive.destroy', $doc->document_id)" confirm="تأكيد حذف الوثيقة وكافة إصداراتها من الأرشيف؟" btnClass="px-2.5 py-1.5 bg-rose-50 text-rose-600 border border-rose-200 rounded cursor-pointer">
                                <input type="hidden" name="return_to" value="{{ route('archive.index', request()->query()) }}">
                            </x-delete-button>
                        @endif
                    </div>
                </div>
            @empty
                <x-empty-state icon="fa-solid fa-inbox" title="لا توجد وثائق مؤرشفة مطابقة للبحث أو التصفية." />
            @endforelse
        </div>

        <div id="archive-scroll-container" class="hidden md:block flex-1 overflow-x-auto overflow-y-auto no-scrollbar min-h-0 relative">
            <table class="w-full min-w-[680px] table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        <th class="py-2.5 px-2 w-9 text-center font-mono text-slate-500 font-bold">#</th>
                        <th class="py-2.5 px-2 w-[24%] text-slate-900">عنوان الوثيقة</th>
                        <th class="py-2.5 px-2 w-[13%] text-slate-700">التصنيف</th>
                        <th class="py-2.5 px-2 w-[20%] text-slate-700">الكادر المعني</th>
                        <th class="py-2.5 px-2 w-[13%] text-center text-slate-700">حالة الملف</th>
                        <th class="py-2.5 px-2 w-[10%] text-center text-slate-700">تاريخ الأرشفة</th>
                        <th class="py-2.5 px-2 w-[18%] text-center text-slate-700">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    @forelse($documents as $index => $doc)
                        @php 
                            $v = $doc->currentVersion ?? $doc->versions->first(); 
                            $hasFile = $v && $v->file_size_bytes > 0;
                            $viewerRowData = $v ? $doc->toViewerPayload($v) : null;
                        @endphp
                        <tr class="archive-doc-row cursor-pointer select-none hover:bg-slate-50/80 transition {{ $index % 2 == 0 ? 'bg-white' : 'bg-slate-50/30' }}"
                            onclick="selectArchiveRow(this, event)"
                            ondblclick="previewSelectedArchiveRow(this, event)"
                            data-preview-url="{{ $v ? route('archive.preview', $v->document_version_id) : '' }}"
                            data-download-url="{{ $hasFile ? route('archive.download', $v->document_version_id) : '' }}"
                            data-delete-url="{{ $canDeleteArchive ? route('archive.destroy', $doc->document_id) : '' }}"
                            data-viewer='@json($viewerRowData, JSON_UNESCAPED_UNICODE)'>
                            <td class="py-2.5 px-2 text-center text-slate-400 font-mono text-xs">{{ $documents->firstItem() + $index }}</td>
                            <td class="py-2.5 px-2 min-w-0">
                                <span class="font-bold text-slate-800 flex items-center gap-1.5 min-w-0">
                                    <i class="fa-regular fa-file-lines text-slate-400 text-sm shrink-0"></i>
                                    <span class="truncate" title="{{ $doc->document_title }}">{{ $doc->document_title }}</span>
                                    @if($doc->is_confidential)
                                        <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-micro-plus font-bold shrink-0">سري</span>
                                    @endif
                                </span>
                            </td>
                            <td class="py-2.5 px-2 text-slate-700 font-medium min-w-0">
                                <span class="inline-block max-w-full truncate bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-compact border border-slate-200" title="{{ $doc->documentType?->type_name_ar ?? 'عام' }}">
                                    {{ $doc->documentType?->type_name_ar ?? 'عام' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-2 min-w-0">
                                @if($doc->employee)
                                    <a href="{{ route('employees.show', $doc->employee->employee_id) }}" class="font-bold text-primary hover:underline flex items-center gap-1 min-w-0" title="{{ $doc->employee->full_name_ar }} ({{ $doc->employee->employee_number }})">
                                        <span class="truncate">{{ $doc->employee->full_name_ar }}</span>
                                        <span class="text-2xs-plus text-slate-400 font-mono font-normal shrink-0">({{ $doc->employee->employee_number }})</span>
                                    </a>
                                @else
                                    <span class="text-slate-400 font-normal">سجل عام</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-2 text-center min-w-0">
                                @if($hasFile)
                                    <span class="inline-flex items-center gap-1 max-w-full bg-slate-100 text-slate-700 border border-slate-200 px-2 py-0.5 rounded text-compact font-medium" title="بصمة التحقق الرقمية: {{ $v?->checksum_sha256 }}">
                                        <i class="fa-solid fa-check text-slate-500 text-2xs shrink-0"></i>
                                        <span class="truncate">مؤرشف ({{ number_format($v->file_size_bytes / 1024, 0) }} KB)</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 bg-slate-50 text-slate-400 border border-slate-200 px-2 py-0.5 rounded text-compact">
                                        <span>قيد ورقي</span>
                                    </span>
                                @endif
                            </td>
                            <td class="py-2.5 px-2 text-center font-mono text-slate-600 text-compact whitespace-nowrap">
                                {{ $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—') }}
                            </td>
                            <td class="py-2.5 px-2 text-center">
                                <div class="flex flex-nowrap items-center justify-center gap-1">
                                    @if($v)
                                        <a href="{{ route('archive.preview', $v->document_version_id) }}"
                                           data-doc-viewer="{{ json_encode($viewerRowData, JSON_UNESCAPED_UNICODE) }}"
                                           class="w-6 h-6 bg-white hover:bg-slate-50 text-slate-700 hover:text-primary rounded border border-slate-300 transition text-compact inline-flex items-center justify-center shrink-0 shadow-2xs cursor-pointer"
                                           title="معاينة الوثيقة">
                                            <i class="fa-regular fa-eye"></i>
                                        </a>
                                        @if($hasFile)
                                            <a href="{{ route('archive.download', $v->document_version_id) }}"
                                               class="w-6 h-6 bg-white hover:bg-slate-50 text-slate-700 hover:text-primary rounded border border-slate-300 transition text-compact inline-flex items-center justify-center shrink-0 shadow-2xs cursor-pointer"
                                               title="تنزيل الملف">
                                                <i class="fa-solid fa-download text-slate-500"></i>
                                            </a>
                                        @endif
                                    @endif
                                    @if($canManageArchive)
                                        <x-button data-update-url="{{ route('archive.update_metadata', $doc->document_id) }}" :data-doc="$doc->toJson()" onclick="openArchiveEditMetaModal(this)"
                                                  variant="secondary" size="icon-xs" class="w-6 h-6 p-0 text-compact shrink-0 shadow-2xs"
                                                  icon="fa-solid fa-pen-to-square text-slate-600" title="تعديل بيانات وربط الوثيقة" />
                                        <x-button data-upgrade-url="{{ route('archive.versions.store', $doc->document_id) }}" :data-doc="$doc->toJson()" onclick="upgradeDocVersion(this)"
                                                  variant="secondary" size="icon-xs" class="w-6 h-6 p-0 text-primary text-compact shrink-0 shadow-2xs"
                                                  icon="fa-solid fa-cloud-arrow-up" title="تحديث أو ترقية إصدار الوثيقة" />
                                    @endif
                                    <x-button :data-doc="$doc->toJson()" onclick="openVersionsModal(this)"
                                              variant="secondary" size="icon-xs" class="w-6 h-6 p-0 text-slate-600 hover:text-primary text-compact shrink-0 shadow-2xs"
                                              icon="fa-solid fa-layer-group" title="عرض وإدارة إصدارات الوثيقة ({{ $doc->versions_count ?? 0 }})" />
                                    @if($canDeleteArchive)
                                        <x-delete-button :action="route('archive.destroy', $doc->document_id)" confirm="تأكيد حذف الوثيقة وكافة إصداراتها من الأرشيف؟" title="حذف الوثيقة" formClass="inline-flex shrink-0" btnClass="w-6 h-6 bg-white hover:bg-rose-50 text-slate-400 hover:text-rose-600 rounded border border-slate-300 transition text-compact inline-flex items-center justify-center cursor-pointer shadow-2xs">
                                            <input type="hidden" name="return_to" value="{{ route('archive.index', request()->query()) }}">
                                        </x-delete-button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="7" icon="fa-solid fa-inbox" title="لا توجد وثائق مؤرشفة مطابقة للبحث أو التصفية." />
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($documents->hasPages())
            <div class="px-3 py-1.5 border-t border-slate-100 bg-white flex items-center justify-between gap-2 text-compact shrink-0 select-none">
                <span class="text-slate-500 font-mono">
                    صفحة <strong class="text-slate-800">{{ $documents->currentPage() }}</strong> من <strong class="text-slate-800">{{ $documents->lastPage() }}</strong>
                </span>
                <div class="flex items-center gap-1.5">
                    @if($documents->onFirstPage())
                        <span class="px-2.5 py-0.5 rounded border border-slate-200 bg-slate-50 text-slate-400 cursor-not-allowed">السابق</span>
                    @else
                        <a href="{{ $documents->previousPageUrl() }}" class="px-2.5 py-0.5 rounded border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold transition">السابق</a>
                    @endif
                    @if($documents->hasMorePages())
                        <a href="{{ $documents->nextPageUrl() }}" class="px-2.5 py-0.5 rounded border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold transition">التالي</a>
                    @else
                        <span class="px-2.5 py-0.5 rounded border border-slate-200 bg-slate-50 text-slate-400 cursor-not-allowed">التالي</span>
                    @endif
                </div>
            </div>
        @endif
        <x-browse-cap-banner
            :capReached="$documentsCapReached ?? false"
            :actualTotal="$documentsActualTotal ?? 0"
            searchTarget="#archive-tree-search" />
            </div>
        </div>
            @include('archive.partials._stats_panel')
        </div>
    </div>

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
