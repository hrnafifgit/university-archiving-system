@extends('layouts.app')

@section('title', 'جامعة إب - المستودع الرقمي والأرشيف')

@section('content')
@php
    $isSuperArchive = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
    $archivePerms = session('logged_permissions', []);
    $canManageArchive = $isSuperArchive || in_array('manage_archive', $archivePerms);
    $canDeleteArchive = $isSuperArchive || in_array('delete_archive', $archivePerms);
    $canViewCompliance = $isSuperArchive || in_array('manage_archive', $archivePerms) || in_array('view_reports', $archivePerms);
@endphp
<div class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0">

    <!-- 1. شريط العمليات والفلترة -->
    <div class="bg-white border border-slate-200 p-2 px-3 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none">
        
        <!-- نموذج البحث والتصفية المباشر والمتجاوب -->
        <form method="GET" action="{{ route('archive.index') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1 min-w-0 text-xs">
            
            <!-- حقل البحث الموسع المريح -->
            <div class="relative w-full sm:w-64 md:w-72 lg:w-[360px] shrink-0">
                <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                       placeholder="بحث بالعنوان، الرقم، الكادر، أو الرقم الوظيفي..." 
                       class="w-full bg-slate-50 border border-slate-300 px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-8 font-medium rounded-md shadow-2xs">
                <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
            </div>

            <!-- تصنيف الوثيقة الأساسي -->
            <div class="w-full sm:w-48 md:w-52 shrink-0">
                <select name="type_id" onchange="this.form.submit()" class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                    <option value="">-- كافة تصنيفات الوثائق --</option>
                    @foreach($documentTypes as $dt)
                        <option value="{{ $dt->document_type_id }}" {{ request('type_id') == $dt->document_type_id ? 'selected' : '' }}>
                            {{ $dt->type_name_ar }}
                        </option>
                    @endforeach
                </select>
            </div>

            @if(request()->anyFilled(['search', 'type_id']))
                <a href="{{ route('archive.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1.5 px-2.5 rounded-md text-xs transition border border-slate-300 text-center shrink-0" title="إلغاء التصفية">
                    <i class="fa-solid fa-rotate-left text-[11px]"></i>
                </a>
            @endif

        </form>

        <!-- عدادات الأرشيف وأزرار الإجراء -->
        <div class="flex flex-wrap items-center justify-between md:justify-end gap-1.5 shrink-0 text-xs">
            @if($canViewCompliance)
                <a href="{{ route('archive.compliance') }}"
                   class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-2.5 py-1.5 rounded-md text-xs transition flex items-center gap-1.5 shrink-0">
                    <i class="fa-solid fa-list-check text-primary text-xs"></i>
                    <span>اكتمال الأرشيف</span>
                </a>
            @endif
            <span class="bg-slate-50 text-slate-700 font-bold px-2.5 py-1.5 rounded-md border border-slate-200 font-mono text-[11px] sm:text-xs">
                وثائق: <strong class="text-slate-900">{{ $totalDocsCount }}</strong>
                <span class="text-slate-300 mx-1">|</span>
                إصدارات: <strong class="text-slate-900">{{ $totalVersionsCount }}</strong>
            </span>
            @if($canManageArchive)
                <button type="button" onclick="document.getElementById('directUploadModal').classList.remove('hidden')" class="bg-primary hover:bg-primary-dark text-white font-bold px-3.5 py-1.5 rounded-md text-xs transition flex items-center gap-1.5 shadow-xs cursor-pointer shrink-0">
                    <i class="fa-solid fa-cloud-arrow-up text-xs"></i> أرشفة وثيقة
                </button>
            @endif
        </div>

    </div>

    <!-- 2. جدول وثائق الأرشيف (بطاقات واضحة للهاتف + جدول مكتبي للديسكتوب) -->
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">
        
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
                            <div class="text-[11px] text-slate-500 mt-0.5">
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
                        <span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-[10px] border border-slate-200 shrink-0 font-bold">
                            {{ $doc->documentType?->type_name_ar ?? 'عام' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-1.5 text-[10.5px]">
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">القيد</span><strong class="font-mono">{{ $doc->auto_link_number ?? '—' }}</strong></div>
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">الحجم</span><strong class="font-mono">{{ $hasFile ? number_format($v->file_size_bytes / 1024, 0) . ' KB' : 'ورقي' }}</strong></div>
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">التاريخ</span><strong class="font-mono">{{ $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—') }}</strong></div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-100">
                        @if($v)
                            @php
                                $viewerData = [
                                    'title' => $doc->document_title,
                                    'typeName' => $doc->documentType?->type_name_ar ?? 'عام',
                                    'autoLinkNumber' => $doc->auto_link_number,
                                    'employeeName' => $doc->employee?->full_name_ar,
                                    'employeeUrl' => $doc->employee ? route('employees.show', $doc->employee->employee_id, false) : null,
                                    'versionId' => $v->document_version_id,
                                    'versionNumber' => (int) $v->version_number,
                                    'mimeType' => $v->mime_type,
                                    'fileName' => $v->original_file_name,
                                    'fileSizeBytes' => (int) $v->file_size_bytes,
                                    'sha256' => $v->checksum_sha256,
                                    'previewUrl' => route('archive.preview', $v->document_version_id, false),
                                    'downloadUrl' => route('archive.download', $v->document_version_id, false),
                                    'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                                ];
                            @endphp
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
                        @if($canManageArchive)
                            <button type="button" data-update-url="{{ route('archive.update_metadata', $doc->document_id) }}" data-doc='@json($doc)' onclick="openArchiveEditMetaModal(this)" class="px-2.5 py-1.5 bg-white text-slate-700 border border-slate-300 rounded font-bold inline-flex items-center gap-1 cursor-pointer" title="تعديل بيانات وربط الوثيقة">
                                <i class="fa-solid fa-pen-to-square text-slate-600 text-[10px]"></i> تعديل
                            </button>
                            <button type="button" data-upgrade-url="{{ route('archive.versions.store', $doc->document_id) }}" data-doc='@json($doc)' onclick="upgradeDocVersion(this)" class="px-2.5 py-1.5 bg-white text-slate-700 border border-slate-300 rounded font-bold inline-flex items-center gap-1 cursor-pointer">
                                <i class="fa-solid fa-cloud-arrow-up text-primary text-[10px]"></i> ترقية
                            </button>
                        @endif
                        <button type="button" data-doc='@json($doc)' onclick="openVersionsModal(this)" class="px-2.5 py-1.5 bg-white text-slate-700 border border-slate-300 rounded font-bold font-mono inline-flex items-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-layer-group text-slate-500 text-[10px]"></i> v{{ $doc->versions->count() }}
                        </button>
                        @if($canDeleteArchive)
                            <form method="POST" action="{{ route('archive.destroy', $doc->document_id) }}" onsubmit="return confirm('تأكيد حذف الوثيقة وكافة إصداراتها من الأرشيف؟')" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="px-2.5 py-1.5 bg-rose-50 text-rose-600 border border-rose-200 rounded cursor-pointer"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="py-10 text-center text-slate-400 font-medium px-4">
                    <i class="fa-solid fa-inbox text-3xl text-slate-300 mb-2 block"></i>
                    لا توجد وثائق مؤرشفة مطابقة للبحث أو التصفية.
                </div>
            @endforelse
        </div>

        <div id="archive-scroll-container" class="hidden md:block flex-1 overflow-x-auto overflow-y-auto min-h-0 relative">
            <table class="w-full min-w-[760px] text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        <th class="py-2.5 px-3 w-12 text-center font-mono text-slate-500 font-bold">#</th>
                        <th class="py-2.5 px-3 min-w-[220px] text-slate-900">عنوان الوثيقة</th>
                        <th class="py-2.5 px-3 w-40 text-slate-700">التصنيف</th>
                        <th class="py-2.5 px-3 w-52 text-slate-700">الكادر المعني</th>
                        <th class="py-2.5 px-3 w-28 text-center font-mono text-slate-700">رقم القيد</th>
                        <th class="py-2.5 px-3 w-36 text-center text-slate-700">حالة الملف</th>
                        <th class="py-2.5 px-3 w-28 text-center text-slate-700">تاريخ الأرشفة</th>
                        <th class="py-2.5 px-3 w-36 text-center text-slate-700">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    @forelse($documents as $index => $doc)
                        @php 
                            $v = $doc->currentVersion ?? $doc->versions->first(); 
                            $hasFile = $v && $v->file_size_bytes > 0;
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition {{ $index % 2 == 0 ? 'bg-white' : 'bg-slate-50/30' }}">
                            <td class="py-2.5 px-3 text-center text-slate-400 font-mono text-xs">{{ $documents->firstItem() + $index }}</td>
                            <td class="py-2.5 px-3">
                                <span class="font-bold text-slate-800 flex items-center gap-2">
                                    <i class="fa-regular fa-file-lines text-slate-400 text-sm shrink-0"></i>
                                    <span class="truncate max-w-[260px]" title="{{ $doc->document_title }}">{{ $doc->document_title }}</span>
                                    @if($doc->is_confidential)
                                        <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[9.5px] font-bold shrink-0">سري</span>
                                    @endif
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 font-medium whitespace-nowrap">
                                <span class="bg-slate-100 text-slate-700 px-2.5 py-0.5 rounded text-[11px] border border-slate-200">
                                    {{ $doc->documentType?->type_name_ar ?? 'عام' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3">
                                @if($doc->employee)
                                    <a href="{{ route('employees.show', $doc->employee->employee_id) }}" class="font-bold text-primary hover:underline flex items-center gap-1.5">
                                        <span class="truncate max-w-[170px]">{{ $doc->employee->full_name_ar }}</span>
                                        <span class="text-[11px] text-slate-400 font-mono font-normal">({{ $doc->employee->employee_number }})</span>
                                    </a>
                                @else
                                    <span class="text-slate-400 font-normal">سجل عام</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap">
                                {{ $doc->auto_link_number ?? '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                @if($hasFile)
                                    <span class="inline-flex items-center gap-1.5 bg-slate-100 text-slate-700 border border-slate-200 px-2 py-0.5 rounded text-[11px] font-medium" title="بصمة التحقق الرقمية: {{ $v?->checksum_sha256 }}">
                                        <i class="fa-solid fa-check text-slate-500 text-[10px]"></i>
                                        <span>مؤرشف ({{ number_format($v->file_size_bytes / 1024, 0) }} KB)</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 bg-slate-50 text-slate-400 border border-slate-200 px-2 py-0.5 rounded text-[11px]">
                                        <span>قيد ورقي</span>
                                    </span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-slate-600 text-xs whitespace-nowrap">
                                {{ $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—') }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1">
                                    @if($v)
                                        @php
                                            $viewerRowData = [
                                                'title' => $doc->document_title,
                                                'typeName' => $doc->documentType?->type_name_ar ?? 'عام',
                                                'autoLinkNumber' => $doc->auto_link_number,
                                                'employeeName' => $doc->employee?->full_name_ar,
                                                'employeeUrl' => $doc->employee ? route('employees.show', $doc->employee->employee_id, false) : null,
                                                'versionId' => $v->document_version_id,
                                                'versionNumber' => (int) $v->version_number,
                                                'mimeType' => $v->mime_type,
                                                'fileName' => $v->original_file_name,
                                                'fileSizeBytes' => (int) $v->file_size_bytes,
                                                'sha256' => $v->checksum_sha256,
                                                'previewUrl' => route('archive.preview', $v->document_version_id, false),
                                                'downloadUrl' => route('archive.download', $v->document_version_id, false),
                                                'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                                            ];
                                        @endphp
                                        <a href="{{ route('archive.preview', $v->document_version_id) }}"
                                           data-doc-viewer="{{ json_encode($viewerRowData, JSON_UNESCAPED_UNICODE) }}"
                                           class="bg-white hover:bg-slate-50 text-slate-700 hover:text-primary px-2 py-1 rounded-md border border-slate-300 transition text-xs font-bold inline-flex items-center shadow-2xs cursor-pointer" 
                                           title="معاينة الوثيقة">
                                            <i class="fa-regular fa-eye"></i>
                                        </a>
                                        @if($hasFile)
                                            <a href="{{ route('archive.download', $v->document_version_id) }}" 
                                               class="bg-white hover:bg-slate-50 text-slate-700 hover:text-primary px-2 py-1 rounded-md border border-slate-300 transition text-xs font-bold inline-flex items-center shadow-2xs cursor-pointer" 
                                               title="تنزيل الملف">
                                                <i class="fa-solid fa-download text-slate-500"></i>
                                            </a>
                                        @endif
                                    @endif
                                    @if($canManageArchive)
                                        <button type="button" data-update-url="{{ route('archive.update_metadata', $doc->document_id) }}" data-doc='@json($doc)' onclick="openArchiveEditMetaModal(this)"
                                                class="bg-white hover:bg-slate-50 text-slate-700 hover:text-primary px-2 py-1 rounded-md border border-slate-300 transition text-xs font-bold inline-flex items-center cursor-pointer shadow-2xs"
                                                title="تعديل بيانات وربط الوثيقة">
                                            <i class="fa-solid fa-pen-to-square text-slate-600"></i>
                                        </button>
                                        <button type="button" data-upgrade-url="{{ route('archive.versions.store', $doc->document_id) }}" data-doc='@json($doc)' onclick="upgradeDocVersion(this)" 
                                                class="bg-white hover:bg-slate-50 text-slate-700 hover:text-primary px-2 py-1 rounded-md border border-slate-300 transition text-xs font-bold inline-flex items-center gap-1 cursor-pointer shadow-2xs" 
                                                title="تحديث أو ترقية إصدار الوثيقة">
                                            <i class="fa-solid fa-cloud-arrow-up text-primary text-[10px]"></i>
                                            <span class="text-[11px]">ترقية</span>
                                        </button>
                                    @endif
                                    <button type="button" data-doc='@json($doc)' onclick="openVersionsModal(this)"
                                            class="bg-white hover:bg-slate-50 text-slate-700 hover:text-primary px-2 py-1 rounded-md border border-slate-300 transition text-xs font-bold inline-flex items-center gap-1 cursor-pointer shadow-2xs"
                                            title="عرض وإدارة إصدارات الوثيقة ({{ $doc->versions->count() }})">
                                        <i class="fa-solid fa-layer-group text-slate-500 text-[10px]"></i>
                                        <span class="font-mono text-[11px]">v{{ $doc->versions->count() }}</span>
                                    </button>
                                    @if($canDeleteArchive)
                                        <form method="POST" action="{{ route('archive.destroy', $doc->document_id) }}" onsubmit="return confirm('تأكيد حذف الوثيقة وكافة إصداراتها من الأرشيف؟')" class="inline">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="bg-white hover:bg-rose-50 text-slate-400 hover:text-rose-600 px-2 py-1 rounded-md border border-slate-300 transition text-xs cursor-pointer shadow-2xs" title="حذف الوثيقة">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-400 font-medium bg-white">
                                <i class="fa-solid fa-inbox text-3xl text-slate-300 mb-2 block"></i>
                                لا توجد وثائق مؤرشفة مطابقة للبحث أو التصفية.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- مؤشر التمرير الهادئ (رمز ^ معكوس / v) للدلالة على توفر بيانات إضافية للتمرير -->
        <button type="button" id="scroll-down-indicator" onclick="scrollArchiveDown()" 
                class="hidden absolute bottom-3 left-1/2 -translate-x-1/2 z-30 transition-all duration-300 bg-white/95 hover:bg-white text-slate-600 hover:text-primary border border-slate-200/90 rounded-full w-8 h-8 shadow-sm flex items-center justify-center cursor-pointer select-none"
                title="توجد وثائق إضافية (انقر أو مرر للتمرير لأسفل)">
            <i class="fa-solid fa-chevron-down text-primary text-[11px] animate-subtle-bounce"></i>
        </button>
    </div>

</div>

@if($canManageArchive)
<!-- Modal أرشفة وثيقة مباشرة من المستودع -->
<div id="directUploadModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-lg max-h-[90vh] flex flex-col shadow-2xl rounded-lg overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-cloud-arrow-up text-primary"></i> أرشفة وثيقة جديدة في المستودع
            </span>
            <button onclick="document.getElementById('directUploadModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="{{ route('archive.store') }}" enctype="multipart/form-data" class="p-3.5 sm:p-4 text-xs space-y-2.5 overflow-y-auto flex-1">
            @csrf
            <div>
                <label class="block font-bold mb-1 text-slate-700">الكادر المعني بالوثيقة: <span class="text-rose-600">*</span></label>
                <select name="employee_id" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">-- حدد الكادر --</option>
                    @foreach($employees as $e)
                        <option value="{{ $e->employee_id }}">{{ $e->full_name_ar }} ({{ $e->employee_number }})</option>
                    @endforeach
                </select>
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
            <div class="flex items-center gap-2 pt-1">
                <input type="checkbox" id="conf_check" name="is_confidential" value="1" class="rounded text-primary border-slate-300">
                <label for="conf_check" class="text-slate-700 font-medium cursor-pointer">وثيقة سرية / محمية</label>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('directUploadModal').classList.add('hidden')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <i class="fa-solid fa-cloud-arrow-up text-xs"></i> رفع وأرشفة
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal رفع إصدار أحدث v+ لوثيقة موجودة -->
<div id="upgradeVersionModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-md flex flex-col shadow-2xl rounded-lg overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-code-branch text-primary"></i> ترقية إصدار الوثيقة الأرشيفية
            </span>
            <button onclick="document.getElementById('upgradeVersionModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form id="form-upgrade-version" method="POST" action="" enctype="multipart/form-data" class="p-4 text-xs space-y-3">
            @csrf
            <div class="bg-slate-50 border border-slate-200 rounded-md p-2.5 text-slate-800">
                <div class="font-bold text-xs mb-0.5 text-primary" id="upgrade_doc_title"></div>
                <div class="text-[11px] text-slate-600" id="upgrade_doc_meta"></div>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">الملف الإلكتروني المحدث (PDF أو صورة حتى 50MB): <span class="text-rose-600">*</span></label>
                <input type="file" name="document_file" required accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 p-1 text-xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs text-xs">
            </div>
            <p class="text-[11px] text-slate-500 leading-relaxed">
                <i class="fa-solid fa-shield-halved text-emerald-600"></i> سيتم أرشفة النسخة السابقة تلقائياً وتعيين الملف الجديد كإصدار حالي مع حساب بصمة رقمية SHA-256 جديدة.
            </p>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('upgradeVersionModal').classList.add('hidden')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <i class="fa-solid fa-upload text-xs"></i> تأكيد الترقية
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- Modal استعراض وإدارة كافة إصدارات الوثيقة -->
<div id="manageVersionsModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-2xl flex flex-col shadow-2xl rounded-lg overflow-hidden max-h-[85vh]">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs flex items-center gap-2">
                <i class="fa-solid fa-layer-group text-gold"></i>
                <span id="versions_modal_title">سجل إصدارات الوثيقة</span>
            </span>
            <button type="button" onclick="document.getElementById('manageVersionsModal').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold text-base cursor-pointer">&times;</button>
        </div>
        <div class="p-4 overflow-y-auto space-y-3 text-xs">
            <div class="bg-slate-50 border border-slate-200 rounded p-2.5 text-slate-700 font-medium" id="versions_modal_meta"></div>
            <div class="overflow-x-auto border border-slate-200 rounded">
                <table class="w-full text-right text-xs">
                    <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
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
    </div>
</div>

@if($canManageArchive)
<!-- Modal تعديل البيانات الوصفية والربط للوثيقة -->
<div id="archiveEditMetaModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-md max-h-[90vh] flex flex-col shadow-2xl rounded-lg overflow-hidden">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-gold"></i> تعديل البيانات الوصفية للوثيقة
            </span>
            <button type="button" onclick="document.getElementById('archiveEditMetaModal').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form id="form-archive-edit-meta" method="POST" action="" class="p-4 text-xs space-y-3 overflow-y-auto flex-1">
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
            <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="is_confidential" id="arch_meta_confidential" value="1" class="rounded text-primary">
                <span>وثيقة سرية / محمية</span>
            </label>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('archiveEditMetaModal').classList.add('hidden')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold cursor-pointer">حفظ التعديلات</button>
            </div>
        </form>
    </div>
</div>
@endif

@endsection

@section('scripts')
<script>
    const archiveCanManage = @json($canManageArchive);
    const archiveCanDelete = @json($canDeleteArchive);
    const archiveCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const scrollContainer = document.getElementById('archive-scroll-container');
    const scrollIndicator = document.getElementById('scroll-down-indicator');

    // دالة فحص وتحديث مؤشر التمرير السفلي (رمز ^ معكوس)
    function updateScrollIndicator() {
        if (!scrollIndicator || !scrollContainer) return;
        const canScroll = scrollContainer.scrollHeight > scrollContainer.clientHeight + 10;
        const isNearBottom = (scrollContainer.scrollTop + scrollContainer.clientHeight) >= (scrollContainer.scrollHeight - 25);

        if (canScroll && !isNearBottom) {
            scrollIndicator.classList.remove('hidden');
        } else {
            scrollIndicator.classList.add('hidden');
        }
    }

    // التمرير السلس للأسفل عند النقر على الرمز
    function scrollArchiveDown() {
        if (!scrollContainer) return;
        scrollContainer.scrollBy({
            top: 220,
            behavior: 'smooth'
        });
    }

    if (scrollContainer) {
        scrollContainer.addEventListener('scroll', updateScrollIndicator);
    }

    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(updateScrollIndicator, 200);
    });

    window.addEventListener('resize', updateScrollIndicator);

    function openArchiveEditMetaModal(btn) {
        const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
        document.getElementById('form-archive-edit-meta').action = btn.getAttribute('data-update-url') || '';
        document.getElementById('arch_meta_type_id').value = doc.document_type_id || '';
        document.getElementById('arch_meta_title').value = doc.document_title || '';
        document.getElementById('arch_meta_link_num').value = doc.auto_link_number || '';
        document.getElementById('arch_meta_date').value = doc.document_date ? String(doc.document_date).substring(0, 10) : '';
        document.getElementById('arch_meta_confidential').checked = Boolean(doc.is_confidential);
        document.getElementById('archiveEditMetaModal').classList.remove('hidden');
    }

    function upgradeDocVersion(btnOrDoc) {
        const isEl = btnOrDoc instanceof HTMLElement;
        const doc = isEl ? JSON.parse(btnOrDoc.getAttribute('data-doc') || '{}') : btnOrDoc;
        const upgradeUrl = isEl ? btnOrDoc.getAttribute('data-upgrade-url') : '';
        if (upgradeUrl) {
            document.getElementById('form-upgrade-version').action = upgradeUrl;
        }
        document.getElementById('upgrade_doc_title').innerText = doc.document_title || 'وثيقة';
        const empName = doc.employee ? doc.employee.full_name_ar : 'سجل عام';
        document.getElementById('upgrade_doc_meta').innerText = 'الكادر: ' + empName + ' | عدد الإصدارات المسجلة: ' + (doc.versions ? doc.versions.length : 1);
        document.getElementById('upgradeVersionModal').classList.remove('hidden');
    }

    function openVersionsModal(btn) {
        const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
        const versions = Array.isArray(doc.versions) ? doc.versions : [];
        const empName = doc.employee ? doc.employee.full_name_ar : 'سجل عام';

        document.getElementById('versions_modal_title').textContent = 'سجل إصدارات: ' + (doc.document_title || 'وثيقة');
        document.getElementById('versions_modal_meta').textContent = 'الكادر: ' + empName + ' | إجمالي الإصدارات: ' + versions.length;

        const tbody = document.getElementById('versions_modal_tbody');
        tbody.innerHTML = '';

        versions.forEach(function (v) {
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-slate-50';
            const vid = v.document_version_id;
            const sizeKb = v.file_size_bytes ? Math.max(1, Math.round(v.file_size_bytes / 1024)) + ' KB' : '—';
            const uploadedAt = v.uploaded_at ? String(v.uploaded_at).substring(0, 10) : '—';

            let actionsHtml = ''
                + '<a href="/archive/preview/' + encodeURIComponent(vid) + '" target="_blank" class="px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 hover:text-primary font-bold" title="معاينة"><i class="fa-regular fa-eye"></i></a> '
                + '<a href="/archive/download/' + encodeURIComponent(vid) + '" class="px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 hover:text-primary font-bold" title="تنزيل"><i class="fa-solid fa-download"></i></a> ';

            if (archiveCanManage && !v.is_current) {
                actionsHtml += '<form method="POST" action="/archive/' + encodeURIComponent(doc.document_id) + '/versions/' + encodeURIComponent(vid) + '/activate" class="inline">'
                    + '<input type="hidden" name="_token" value="' + archiveCsrfToken + '">'
                    + '<button type="submit" class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100 font-bold cursor-pointer">اعتماد كحالي</button>'
                    + '</form> ';
            }

            if (archiveCanDelete && versions.length > 1) {
                actionsHtml += '<form method="POST" action="/archive/' + encodeURIComponent(doc.document_id) + '/versions/' + encodeURIComponent(vid) + '" onsubmit="return confirm(\'حذف هذا الإصدار نهائياً؟\')" class="inline">'
                    + '<input type="hidden" name="_token" value="' + archiveCsrfToken + '">'
                    + '<input type="hidden" name="_method" value="DELETE">'
                    + '<button type="submit" class="px-1.5 py-0.5 rounded border border-rose-200 text-rose-600 hover:bg-rose-50 cursor-pointer" title="حذف الإصدار"><i class="fa-solid fa-trash-can"></i></button>'
                    + '</form>';
            }

            tr.innerHTML = ''
                + '<td class="p-2 text-center font-mono font-bold text-primary">v' + (v.version_number || 1) + '</td>'
                + '<td class="p-2 font-mono text-slate-700 max-w-[180px] truncate"></td>'
                + '<td class="p-2 text-center font-mono text-slate-600">' + sizeKb + '</td>'
                + '<td class="p-2 text-center font-mono text-slate-600">' + uploadedAt + '</td>'
                + '<td class="p-2 text-center">' + (v.is_current ? '<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold">الحالي</span>' : '<span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600">سابق</span>') + '</td>'
                + '<td class="p-2 text-center whitespace-nowrap">' + actionsHtml + '</td>';

            tr.children[1].textContent = v.original_file_name || '—';
            tbody.appendChild(tr);
        });

        document.getElementById('manageVersionsModal').classList.remove('hidden');
    }
</script>
@endsection
