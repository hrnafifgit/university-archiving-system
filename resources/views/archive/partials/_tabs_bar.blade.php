@php
    $isSuperArchiveTab = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
    $archiveTabPerms = session('logged_permissions', []);
    $canViewComplianceTab = $isSuperArchiveTab || in_array('archive.view', $archiveTabPerms) || in_array('reports.view', $archiveTabPerms);
    $canManageArchiveTab = $isSuperArchiveTab || in_array('archive.create', $archiveTabPerms) || in_array('archive.update', $archiveTabPerms);
@endphp

<div class="bg-white border border-slate-200 p-2 px-3 flex flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none print:hidden w-full max-w-full">
    <div class="flex flex-wrap items-center gap-2 flex-1 min-w-0 text-xs">
        <div class="inline-flex items-center bg-slate-100 p-0.5 rounded-md border border-slate-200 shrink-0">
            <a href="{{ route('archive.index') }}"
               class="px-2.5 py-1 rounded text-xs font-bold transition flex items-center gap-1.5 {{ $activeArchiveTab === 'index' ? 'bg-primary text-white shadow-xs' : 'text-slate-700 hover:text-slate-900' }}">
                <i class="fa-solid fa-folder-open text-[10px]"></i>
                <span>الأرشيف</span>
            </a>
            @if($canViewComplianceTab)
                <a href="{{ route('archive.compliance') }}"
                   class="px-2.5 py-1 rounded text-xs font-bold transition flex items-center gap-1.5 {{ $activeArchiveTab === 'compliance' ? 'bg-primary text-white shadow-xs' : 'text-slate-700 hover:text-slate-900' }}">
                    <i class="fa-solid fa-list-check text-[10px]"></i>
                    <span>اكتمال الأرشيف</span>
                </a>
            @endif
        </div>

        @if($activeArchiveTab === 'index' && isset($documentTypes))
            <form method="GET" action="{{ route('archive.index') }}" class="flex flex-wrap items-center gap-1.5 flex-1 min-w-0">
                <div class="relative w-full sm:w-56 md:w-64 shrink-0">
                    <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                           placeholder="بحث بالعنوان، الرقم، أو الكادر..."
                           class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-7 font-medium rounded-md">
                    <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>

                <select name="type_id" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-40">
                    <option value="">كافة التصنيفات</option>
                    @foreach($documentTypes as $dt)
                        <option value="{{ $dt->document_type_id }}" {{ request('type_id') == $dt->document_type_id ? 'selected' : '' }}>
                            {{ $dt->type_name_ar }}
                        </option>
                    @endforeach
                </select>

                @if(request()->anyFilled(['search', 'type_id']))
                    <a href="{{ route('archive.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1 px-2 rounded-md text-xs transition border border-slate-300 shrink-0" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left text-[11px]"></i>
                    </a>
                @endif
            </form>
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
