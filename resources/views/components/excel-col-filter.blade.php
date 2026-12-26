@props([
    'label',
    'name',
    'form',
    'options' => [],
    'selected' => '',
    'allLabel' => 'الكل',
    'align' => 'start',
    'alwaysVisible' => false,
    'removable' => false,
    'columnKey' => '',
])

@php
    $selectedStr = (string) ($selected ?? '');
    $isFiltered = $selectedStr !== '' && $selectedStr !== 'all';
    $normalizedOptions = [];
    foreach ($options as $optVal => $optLabel) {
        $normalizedOptions[(string) $optVal] = (string) $optLabel;
    }
    $showSearch = count($normalizedOptions) > 7;
    $justifyClass = match ($align) {
        'center' => 'justify-center',
        'end' => 'justify-end',
        default => 'justify-start',
    };
    $showBtn = $isFiltered || $alwaysVisible;
@endphp

<div class="inline-flex items-center gap-1 max-w-full {{ $justifyClass }}"
     data-excel-filter
     data-filter-active="{{ $isFiltered ? '1' : '0' }}"
     data-always-open="{{ $alwaysVisible ? '1' : '0' }}"
     data-filter-name="{{ $name }}"
     data-filter-form="{{ $form }}">
    <input type="hidden"
           name="{{ $name }}"
           form="{{ $form }}"
           value="{{ $selectedStr }}"
           data-excel-filter-input>
    <span class="truncate">{{ $label }}</span>
    <button type="button"
            data-excel-filter-btn
            aria-haspopup="listbox"
            aria-expanded="false"
            title="{{ $isFiltered ? ('تصفية نشطة: '.($normalizedOptions[$selectedStr] ?? $selectedStr)) : ('تصفية '.$label) }}"
            class="{{ $showBtn ? 'inline-flex' : 'hidden' }} print:hidden items-center justify-center w-4.5 h-4.5 rounded border transition shrink-0 cursor-pointer {{ $isFiltered ? 'bg-primary text-white border-primary shadow-2xs' : ($alwaysVisible ? 'bg-transparent hover:bg-slate-200/80 text-slate-400 hover:text-slate-700 border-transparent hover:border-slate-300' : 'bg-slate-100/90 hover:bg-slate-200 text-slate-600 hover:text-slate-900 border-slate-300') }}">
        <i class="fa-solid {{ $isFiltered ? 'fa-filter text-[9px]' : 'fa-caret-down text-[11px]' }}" aria-hidden="true"></i>
    </button>

    <div data-excel-filter-menu
         role="listbox"
         class="hidden fixed z-[9985] w-56 max-w-[calc(100vw-1rem)] bg-white border border-slate-300 rounded-lg shadow-xl overflow-hidden text-right font-normal text-xs text-slate-800">
        <div class="px-2.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
            <span class="font-bold text-slate-700 truncate">تصفية: {{ $label }}</span>
            @if($isFiltered)
                <button type="button"
                        data-excel-filter-option
                        data-value=""
                        class="text-2xs font-bold text-rose-600 hover:underline shrink-0 cursor-pointer">
                    مسح
                </button>
            @endif
        </div>

        @if($showSearch)
            <div class="p-1.5 border-b border-slate-100 bg-white">
                <input type="text"
                       data-excel-filter-search
                       placeholder="ابحث ضمن الخيارات..."
                       autocomplete="off"
                       class="w-full h-7 px-2 bg-slate-50 border border-slate-200 rounded text-xs focus:bg-white focus:border-primary focus:outline-none">
            </div>
        @endif

        <div class="max-h-56 overflow-y-auto p-1 space-y-0.5">
            <button type="button"
                    role="option"
                    aria-selected="{{ ! $isFiltered ? 'true' : 'false' }}"
                    data-excel-filter-option
                    data-value=""
                    class="w-full text-right px-2 py-1.5 rounded flex items-center justify-between gap-2 transition cursor-pointer {{ ! $isFiltered ? 'bg-primary/10 text-primary font-bold' : 'hover:bg-slate-100 text-slate-700' }}">
                <span class="truncate">({{ $allLabel }})</span>
                @if(! $isFiltered)
                    <i class="fa-solid fa-check text-[10px] shrink-0"></i>
                @endif
            </button>

            @foreach($normalizedOptions as $optVal => $optLabel)
                @php $isOptSelected = $selectedStr === $optVal; @endphp
                <button type="button"
                        role="option"
                        aria-selected="{{ $isOptSelected ? 'true' : 'false' }}"
                        data-excel-filter-option
                        data-value="{{ $optVal }}"
                        data-search-text="{{ mb_strtolower($optLabel) }}"
                        class="w-full text-right px-2 py-1.5 rounded flex items-center justify-between gap-2 transition cursor-pointer {{ $isOptSelected ? 'bg-primary/10 text-primary font-bold' : 'hover:bg-slate-100 text-slate-700' }}">
                    <span class="truncate" title="{{ $optLabel }}">{{ $optLabel }}</span>
                    @if($isOptSelected)
                        <i class="fa-solid fa-check text-[10px] shrink-0"></i>
                    @endif
                </button>
            @endforeach
        </div>

        @if($removable && $columnKey !== '')
            <div class="p-1 border-t border-slate-200 bg-slate-50/80">
                <button type="button"
                        data-excel-remove-col="{{ $columnKey }}"
                        class="w-full text-right px-2 py-1.5 rounded flex items-center gap-2 text-2xs font-bold text-amber-700 hover:bg-amber-50 transition cursor-pointer">
                    <i class="fa-solid fa-eye-slash text-[10px] shrink-0"></i>
                    <span>تمويه / إظهار العمود</span>
                </button>
            </div>
        @endif
    </div>
</div>
