@php
    $isSuperArchiveTab = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
    $archiveTabPerms = session('logged_permissions', []);
    $canManageArchiveTab = $isSuperArchiveTab || in_array('archive.create', $archiveTabPerms) || in_array('archive.update', $archiveTabPerms);
@endphp

@if($activeArchiveTab === 'compliance')
    @section('subnav_actions')
        <div class="inline-flex items-center rounded overflow-hidden shadow-2xs border border-emerald-800 text-xs">
            <a href="{{ route('archive.compliance', array_merge(request()->query(), ['export' => 'xlsx'])) }}"
               class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-2.5 py-1 text-xs transition flex items-center gap-1 cursor-pointer">
                <i class="fa-solid fa-file-excel text-emerald-200 text-[10px]"></i> Excel (.xlsx)
            </a>
            <a href="{{ route('archive.compliance', array_merge(request()->query(), ['export' => 'csv'])) }}"
               class="bg-emerald-800 hover:bg-emerald-900 text-emerald-100 font-bold px-2 py-1 text-[11px] border-r border-emerald-600 transition cursor-pointer" title="CSV UTF-8">
                CSV
            </a>
        </div>
    @endsection
@elseif($activeArchiveTab === 'index')
    @section('subnav_actions')
        <div class="flex flex-wrap items-center gap-1.5 text-xs">
            <form method="GET" action="{{ route('archive.index') }}" class="flex flex-wrap items-center gap-1.5">
                @if(request()->filled('type_id'))
                    <input type="hidden" name="type_id" value="{{ request('type_id') }}">
                @endif
                <div class="relative w-44 sm:w-52 shrink-0">
                    <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                           placeholder="بحث بالعنوان، القيد، أو الكادر..."
                           class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-7 font-medium rounded-md">
                    <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>

                @if(isset($faculties))
                    <select name="unit_id" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-40">
                        <option value="">كافة الكليات والوحدات</option>
                        @foreach($faculties as $fac)
                            <option value="{{ $fac->organizational_unit_id }}" {{ request('unit_id') == $fac->organizational_unit_id ? 'selected' : '' }}>
                                {{ $fac->unit_name_ar }}
                            </option>
                            @foreach($fac->children as $dept)
                                <option value="{{ $dept->organizational_unit_id }}" {{ request('unit_id') == $dept->organizational_unit_id ? 'selected' : '' }}>
                                    — {{ $dept->unit_name_ar }}
                                </option>
                            @endforeach
                        @endforeach
                    </select>
                @endif

                @if(request()->anyFilled(['search', 'type_id', 'unit_id', 'year', 'has_file', 'linked_to', 'confidential']))
                    <a href="{{ route('archive.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1 px-2 rounded-md text-xs transition border border-slate-300 shrink-0" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left text-[11px]"></i>
                    </a>
                @endif
            </form>

            @if($canManageArchiveTab)
                <button type="button"
                        onclick="document.getElementById('directUploadModal').classList.remove('hidden')"
                        title="أرشفة وثيقة"
                        aria-label="أرشفة وثيقة"
                        class="w-8 h-8 bg-primary hover:bg-primary-dark text-white rounded-lg transition flex items-center justify-center shadow-2xs cursor-pointer shrink-0">
                    <i class="fa-solid fa-cloud-arrow-up text-xs"></i>
                </button>
            @endif
        </div>
    @endsection
@endif
