@props([
    'url',
    'hasMore' => false,
    'capReached' => false,
    'actualTotal' => 0,
    'browseCap' => \App\Services\BrowseLimitService::MAX_BROWSE_RECORDS,
    'searchInputSelector' => 'input[name="search"]',
    'formId',
    'scrollId',
    'tbodyId',
    'mobileListId',
    'spinnerId',
    'countId' => '',
    'indicatorId' => null,
    'extraParams' => null,
    'scrollClass' => 'hidden md:block flex-1 overflow-x-auto overflow-y-auto no-scrollbar min-h-0 relative',
    'tableClass' => 'w-full table-fixed text-right text-xs border-collapse',
    'theadClass' => 'bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs',
    'tbodyClass' => 'divide-y divide-slate-100 font-semibold text-slate-800 text-xs',
])

<div {{ $attributes->merge(['class' => 'flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg md:overflow-hidden relative']) }}>
    @if(isset($filters) && trim((string) $filters) !== '')
        <div class="sticky top-0 z-20 bg-white rounded-t-lg shadow-xs md:static md:z-auto md:bg-transparent md:rounded-none md:shadow-none max-h-[55dvh] overflow-y-auto md:max-h-none md:overflow-visible overscroll-contain shrink-0 print:hidden">
            {{ $filters }}
        </div>
    @endif

    <div id="{{ $mobileListId }}" class="md:hidden divide-y divide-slate-200">
        {{ $mobile ?? '' }}
    </div>

    <div id="{{ $scrollId }}"
         data-infinite-scroll
         data-url="{{ $url }}"
         data-has-more="{{ $hasMore ? '1' : '0' }}"
         data-form-id="{{ $formId }}"
         data-tbody-id="{{ $tbodyId }}"
         data-mobile-list-id="{{ $mobileListId }}"
         data-spinner-id="{{ $spinnerId }}"
         data-count-id="{{ $countId }}"
         data-cap-banner-id="{{ $scrollId }}-cap-banner"
         @if($indicatorId) data-indicator-id="{{ $indicatorId }}" @endif
         @if($extraParams) data-extra-params="{{ $extraParams }}" @endif
         class="{{ $scrollClass }}">
        <table class="{{ $tableClass }}">
            <thead class="{{ $theadClass }}">
                {{ $head }}
            </thead>
            <tbody id="{{ $tbodyId }}" class="{{ $tbodyClass }}">
                {{ $slot }}
            </tbody>
        </table>
    </div>

    <div id="{{ $spinnerId }}" class="hidden absolute bottom-2.5 left-1/2 -translate-x-1/2 z-30 pointer-events-none print:hidden">
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/95 border border-primary/25 shadow-sm text-2xs font-extrabold text-primary">
            <span class="w-3 h-3 rounded-full border-2 border-primary/25 border-t-primary animate-spin"></span>
            <span class="tracking-wide">UAS</span>
        </span>
    </div>

    <x-browse-cap-banner
        :bannerId="$scrollId.'-cap-banner'"
        :capReached="$capReached"
        :actualTotal="$actualTotal"
        :cap="$browseCap"
        :searchTarget="$searchInputSelector" />

    @if($indicatorId)
        <x-button type="button"
                id="{{ $indicatorId }}"
                variant="secondary"
                size="none"
                class="hidden absolute bottom-3 left-1/2 -translate-x-1/2 z-30 duration-200 bg-white/95 hover:bg-white hover:text-primary border-slate-200/90 rounded-full w-8 h-8 shadow-sm"
                title="توجد سجلات إضافية (انقر أو مرر للتمرير لأسفل)">
            <i class="fa-solid fa-chevron-down text-primary text-compact animate-subtle-bounce"></i>
        </x-button>
    @endif
</div>
