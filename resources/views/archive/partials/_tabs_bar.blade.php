@php
    $isSuperArchiveTab = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
    $archiveTabPerms = session('logged_permissions', []);
    $canViewComplianceTab = $isSuperArchiveTab || in_array('manage_archive', $archiveTabPerms) || in_array('view_reports', $archiveTabPerms);
    $canManageArchiveTab = $isSuperArchiveTab || in_array('manage_archive', $archiveTabPerms);
@endphp

<div class="bg-white border border-slate-300 p-2 sm:p-1.5 sm:px-2.5 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center justify-between gap-2 shadow-xs shrink-0 rounded-md sm:rounded-xs select-none print:hidden w-full max-w-full">
    <div class="flex items-center gap-1.5 sm:gap-1 text-xs">
        <a href="{{ route('archive.index') }}"
           class="px-2.5 py-1.5 sm:py-0.5 rounded text-xs font-bold transition flex items-center gap-1.5 {{ $activeArchiveTab === 'index' ? 'bg-primary text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
            <i class="fa-solid fa-folder-open text-[10px]"></i>
            <span>الأرشيف</span>
        </a>
        @if($canViewComplianceTab)
            <a href="{{ route('archive.compliance') }}"
               class="px-2.5 py-1.5 sm:py-0.5 rounded text-xs font-bold transition flex items-center gap-1.5 {{ $activeArchiveTab === 'compliance' ? 'bg-primary text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                <i class="fa-solid fa-list-check text-[10px]"></i>
                <span>اكتمال الأرشيف</span>
            </a>
        @endif
    </div>

    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-1.5 text-xs shrink-0 pt-1 sm:pt-0 border-t border-slate-100 sm:border-t-0">
        @if($activeArchiveTab === 'index')
            <span class="bg-slate-50 text-slate-700 font-bold px-2.5 py-1 sm:py-0.5 rounded border border-slate-200 font-mono text-[11px]">
                وثائق: <strong class="text-slate-900">{{ $totalDocsCount ?? 0 }}</strong>
                <span class="text-slate-300 mx-1">|</span>
                إصدارات: <strong class="text-slate-900">{{ $totalVersionsCount ?? 0 }}</strong>
            </span>
            @if($canManageArchiveTab)
                <button type="button" onclick="document.getElementById('directUploadModal').classList.remove('hidden')" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1 sm:py-0.5 rounded text-xs transition flex items-center gap-1.5 shadow-2xs cursor-pointer">
                    <i class="fa-solid fa-cloud-arrow-up text-[10px]"></i> أرشفة وثيقة
                </button>
            @endif
        @elseif($activeArchiveTab === 'compliance')
            <div class="inline-flex items-center rounded overflow-hidden shadow-2xs border border-emerald-800">
                <a href="{{ route('archive.compliance', array_merge(request()->query(), ['export' => 'xlsx'])) }}"
                   class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-2.5 py-1 sm:py-0.5 text-xs transition flex items-center gap-1 cursor-pointer">
                    <i class="fa-solid fa-file-excel text-emerald-200 text-[10px]"></i> Excel (.xlsx)
                </a>
                <a href="{{ route('archive.compliance', array_merge(request()->query(), ['export' => 'csv'])) }}"
                   class="bg-emerald-800 hover:bg-emerald-900 text-emerald-100 font-bold px-2 py-1 sm:py-0.5 text-[11px] border-r border-emerald-600 transition cursor-pointer" title="CSV UTF-8">
                    CSV
                </a>
            </div>
        @endif
    </div>
</div>
