@props([
    'crud' => true,
    'extraAlign' => 'end',
])

@php
    $hasExtra = isset($extra) && trim((string) $extra) !== '';
    $hasSearch = isset($search) && trim((string) $search) !== '';
    $hasFilter = isset($filter) && trim((string) $filter) !== '';
    $hasActions = isset($actions) && trim((string) $actions) !== '';
    $hasPreview = isset($preview) && trim((string) $preview) !== '';
    $hasDelete = isset($delete) && trim((string) $delete) !== '';
    $hasEdit = isset($edit) && trim((string) $edit) !== '';
    $hasAdd = isset($add) && trim((string) $add) !== '';
    $showSearchSlot = $hasSearch || $crud;
    $showFilterSlot = $hasFilter || $crud;
@endphp
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-end gap-1.5 flex-auto min-w-0 max-w-full text-xs select-none']) }}>
    @if($hasExtra)
        <div class="inline-flex flex-wrap items-center gap-1 min-w-0 order-3 md:order-none {{ $extraAlign === 'start' ? 'md:me-auto' : '' }}">
            {{ $extra }}
        </div>
    @endif

    @if($showSearchSlot)
        <div class="hidden md:inline-flex items-center gap-1 min-w-0">
            @if($hasSearch)
                {{ $search }}
            @else
                <div class="relative w-40 sm:w-52 opacity-40 pointer-events-none select-none">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="search" disabled tabindex="-1" placeholder="بحث..."
                           class="w-full h-8 bg-slate-50 border border-slate-200 rounded-md pr-8 pl-2 text-xs text-slate-400 placeholder-slate-400">
                </div>
            @endif
        </div>
    @endif

    @if($showFilterSlot)
        @if($showSearchSlot || $hasExtra)
            <div class="h-5 w-px bg-slate-200 shrink-0 hidden md:block mx-0.5"></div>
        @endif
        <div class="inline-flex flex-wrap items-center gap-1 shrink-0 order-2 md:order-none {{ $hasFilter ? '' : 'hidden md:inline-flex' }}">
            @if($hasFilter)
                {{ $filter }}
            @else
                <x-subnav-action icon="fa-solid fa-sliders" label="تصفية" :disabled="true" :hide-on-mobile-when-disabled="true" title="غير متاح في هذه الواجهة" />
            @endif
        </div>
    @endif

    @if($crud || $hasActions)
        @if($showFilterSlot || $showSearchSlot || $hasExtra)
            <div class="h-5 w-px bg-slate-200 shrink-0 hidden md:block mx-0.5"></div>
        @endif
        <div id="subnav-core-actions" class="inline-flex flex-wrap items-center gap-1 shrink-0 order-2 md:order-none">
            @if($crud)
                @if($hasPreview)
                    {{ $preview }}
                @else
                    <x-subnav-action icon="fa-regular fa-eye" label="معاينة" :disabled="true" :hide-on-mobile-when-disabled="true" title="غير متاح في هذه الواجهة" />
                @endif

                @if($hasDelete)
                    {{ $delete }}
                @else
                    <x-subnav-action variant="danger" icon="fa-solid fa-trash-can" label="حذف" :disabled="true" :hide-on-mobile-when-disabled="true" title="غير متاح في هذه الواجهة" />
                @endif

                @if($hasEdit)
                    {{ $edit }}
                @else
                    <x-subnav-action icon="fa-solid fa-pen-to-square" label="تعديل" :disabled="true" :hide-on-mobile-when-disabled="true" title="غير متاح في هذه الواجهة" />
                @endif

                @if($hasAdd)
                    {{ $add }}
                @else
                    <x-subnav-action variant="primary" icon="fa-solid fa-plus" label="إضافة" :disabled="true" :hide-on-mobile-when-disabled="true" title="غير متاح في هذه الواجهة" />
                @endif
            @else
                {{ $actions }}
            @endif
        </div>
    @endif
</div>
