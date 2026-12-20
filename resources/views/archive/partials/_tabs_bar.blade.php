@php
    $canCreateArchiveTab = \App\Models\AppUser::canCurrent('archive.create');
    $canUpdateArchiveTab = \App\Models\AppUser::canCurrent('archive.update');
    $canDeleteArchiveTab = (\App\Models\AppUser::current()?->isSystemOwner() ?? false)
        && \App\Models\AppUser::canCurrent('archive.delete');
@endphp

@if($activeArchiveTab === 'index')
    @section('subnav_actions')
        <x-subnav-toolbar extra-align="start">
            <x-slot:extra>
                <nav id="archive-breadcrumb" class="uas-crumbs hidden lg:inline-flex items-center gap-1 min-w-0 max-w-[34rem] overflow-x-auto no-scrollbar me-1" aria-label="مسار التنقل"></nav>
                <x-subnav-action id="archive-hdr-versions" onclick="versionsSelectedArchiveDoc()" :disabled="true"
                                 icon="fa-solid fa-layer-group" label="إصدارات" title="سجل الإصدارات" />
                @if($canCreateArchiveTab)
                    <x-subnav-action id="archive-hdr-upgrade" onclick="upgradeSelectedArchiveDoc()" :disabled="true"
                                     icon="fa-solid fa-cloud-arrow-up text-primary" label="ترقية" title="ترقية إصدار الوثيقة" />
                @endif
                <x-subnav-action id="archive-hdr-download" href="#" :disabled="true"
                                 icon="fa-solid fa-download" label="تنزيل" title="تنزيل الملف" />
            </x-slot:extra>

            <x-slot:search>
                <label for="archive-tree-search" class="sr-only">بحث في الأرشيف والوحدات</label>
                <div class="relative w-full md:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input id="archive-tree-search" type="search"
                           value="{{ request('search', '') }}"
                           oninput="handleArchiveHeaderSearch(this.value)"
                           placeholder="بحث في الأرشيف..."
                           class="w-full h-8 bg-slate-50 border border-slate-200 rounded-md pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                </div>
            </x-slot:search>

            <x-slot:filter>
                <x-subnav-action id="archive-missing-filter" onclick="toggleArchiveMissingOnly(this)" aria-pressed="false"
                                 icon="fa-solid fa-triangle-exclamation" label="الناقصة" title="عرض الملفات الناقصة فقط" />
            </x-slot:filter>

            @if($canDeleteArchiveTab)
                <x-slot:delete>
                    <form id="archive-hdr-delete-form" method="POST" action="" data-confirm="تأكيد تغيير حالة تفعيل الوثيقة في الأرشيف؟" data-live-form="archive" class="inline-flex shrink-0 m-0">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="return_to" value="{{ route('archive.index', request()->query()) }}">
                        <x-subnav-action type="submit" id="archive-hdr-delete" variant="danger" :disabled="true"
                                         icon="fa-solid fa-ban" label="تعطيل" title="تعطيل أو تفعيل الوثيقة" />
                    </form>
                </x-slot:delete>
            @endif

            @if($canUpdateArchiveTab)
                <x-slot:edit>
                    <x-subnav-action id="archive-hdr-edit" onclick="editSelectedArchiveDoc()" :disabled="true"
                                     icon="fa-solid fa-pen-to-square" label="تعديل" title="تعديل بيانات الوثيقة" />
                </x-slot:edit>
            @endif

            @if($canCreateArchiveTab)
                <x-slot:add>
                    <x-subnav-action id="archive-hdr-add" onclick="openArchiveUploadForSelectedEmp()" variant="primary" :disabled="true"
                                     icon="fa-solid fa-plus" label="إضافة" title="اختر كادراً من الشجرة أولاً لإضافة وثيقة" aria-label="أرشفة وثيقة جديدة" />
                </x-slot:add>
            @endif
        </x-subnav-toolbar>
    @endsection
@endif
