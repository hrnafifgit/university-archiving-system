@php
    $isSuperArchiveTab = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
    $archiveTabPerms = session('logged_permissions', []);
    $canManageArchiveTab = $isSuperArchiveTab || in_array('archive.create', $archiveTabPerms) || in_array('archive.update', $archiveTabPerms);
    $canDeleteArchiveTab = $isSuperArchiveTab || in_array('archive.delete', $archiveTabPerms);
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
                @if(request()->filled('unit_id'))
                    <input type="hidden" name="unit_id" value="{{ request('unit_id') }}">
                @endif
                <div class="relative w-44 sm:w-52 shrink-0">
                    <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                           placeholder="بحث بالعنوان، القيد، أو الكادر..."
                           class="h-8 w-full bg-slate-50 border border-slate-300 px-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-7 font-medium rounded-sm">
                    <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>

                @if(isset($documentTypes))
                    <select name="type_id" onchange="this.form.requestSubmit()" class="h-8 bg-slate-50 border border-slate-300 px-2 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-sm w-44">
                        <option value="">كافة التصنيفات ({{ number_format($totalDocsCount ?? 0) }})</option>
                        @foreach($documentTypes as $dt)
                            <option value="{{ $dt->document_type_id }}" {{ (string) request('type_id') === (string) $dt->document_type_id ? 'selected' : '' }}>
                                {{ $dt->type_name_ar }}
                            </option>
                        @endforeach
                    </select>
                @endif

                @if(request()->anyFilled(['search', 'type_id', 'unit_id', 'year', 'has_file', 'linked_to', 'confidential']))
                    <a href="{{ route('archive.index') }}" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold transition border border-slate-300 shrink-0 inline-flex flex-col items-center justify-center gap-0.5 min-w-[46px]" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left text-sm"></i>
                        <span class="text-[11px] leading-tight">مسح</span>
                    </a>
                @endif
            </form>

            @if($canManageArchiveTab)
                <button type="button"
                        onclick="document.getElementById('directUploadModal').classList.remove('hidden')"
                        title="أرشفة وثيقة"
                        aria-label="أرشفة وثيقة"
                        class="px-2.5 py-1.5 rounded-lg bg-primary hover:bg-primary-dark text-white font-bold transition inline-flex flex-col items-center justify-center gap-0.5 shadow-2xs cursor-pointer shrink-0 min-w-[48px]">
                    <i class="fa-solid fa-cloud-arrow-up text-sm"></i>
                    <span class="text-[11px] leading-tight">أرشفة</span>
                </button>
            @endif

            {{-- أزرار إجراءات الوثيقة المحددة (تتوهج وتُفعّل عند تحديد صف) --}}
            <div class="h-8 w-px bg-slate-200 shrink-0 hidden sm:block mx-0.5"></div>
            <div class="inline-flex items-center gap-1.5 shrink-0">
                <a href="#" id="top-arch-preview-btn" data-disabled="1"
                   onclick="if(this.dataset.disabled === '1'){ event.preventDefault(); return false; }"
                   class="px-2 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[44px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                   title="معاينة الوثيقة">
                    <i class="fa-regular fa-eye text-sm"></i>
                    <span class="text-[11px] leading-tight">معاينة</span>
                </a>
                <a href="#" id="top-arch-download-btn" data-disabled="1"
                   onclick="if(this.dataset.disabled === '1'){ event.preventDefault(); return false; }"
                   class="px-2 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[44px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                   title="تنزيل الوثيقة">
                    <i class="fa-solid fa-download text-sm"></i>
                    <span class="text-[11px] leading-tight">تنزيل</span>
                </a>
                @if($canManageArchiveTab)
                    <button type="button" id="top-arch-edit-btn" disabled onclick="triggerSelectedArchiveAction('edit')"
                            class="px-2 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[44px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                            title="تعديل بيانات وربط الوثيقة">
                        <i class="fa-solid fa-pen-to-square text-sm"></i>
                        <span class="text-[11px] leading-tight">تعديل</span>
                    </button>
                    <button type="button" id="top-arch-upgrade-btn" disabled onclick="triggerSelectedArchiveAction('upgrade')"
                            class="px-2 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[44px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                            title="تحديث أو ترقية إصدار الوثيقة">
                        <i class="fa-solid fa-arrow-up-from-bracket text-sm"></i>
                        <span class="text-[11px] leading-tight">ترقية</span>
                    </button>
                @endif
                <button type="button" id="top-arch-versions-btn" disabled onclick="triggerSelectedArchiveAction('versions')"
                        class="px-2 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[48px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                        title="سجل إصدارات الوثيقة">
                    <i class="fa-solid fa-layer-group text-sm"></i>
                    <span class="text-[11px] leading-tight">إصدارات</span>
                </button>
                @if($canDeleteArchiveTab)
                    <button type="button" id="top-arch-delete-btn" disabled onclick="triggerSelectedArchiveAction('delete')"
                            class="px-2 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[42px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                            title="حذف الوثيقة">
                        <i class="fa-solid fa-trash-can text-sm"></i>
                        <span class="text-[11px] leading-tight">حذف</span>
                    </button>
                @endif
            </div>
        </div>
    @endsection
@endif
