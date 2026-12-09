@props([
    'capReached' => false,
    'actualTotal' => 0,
    'cap' => \App\Services\BrowseLimitService::MAX_BROWSE_RECORDS,
    'searchTarget' => null,
    'bannerId' => null,
])

<div @if($bannerId) id="{{ $bannerId }}" @endif
     data-browse-cap-banner
     data-cap-reached="{{ $capReached ? '1' : '0' }}"
     data-search-target="{{ $searchTarget ?? '' }}"
     data-focus-search="{{ $searchTarget ?? '' }}"
     role="button"
     tabindex="0"
     title="الانتقال إلى صندوق البحث"
     class="{{ $capReached ? '' : 'hidden ' }}px-2.5 py-1 bg-rose-50/75 hover:bg-rose-50 border-t border-rose-200 text-rose-700 text-[11px] leading-tight flex items-center justify-center gap-1.5 cursor-pointer transition shrink-0 select-none">
    <i class="fa-solid fa-magnifying-glass text-rose-600 text-[10px] shrink-0"></i>
    <span data-browse-cap-text class="font-semibold">
        {{ \App\Services\BrowseLimitService::capNoticeMessage((int) $actualTotal, (int) $cap) }}
    </span>
</div>
