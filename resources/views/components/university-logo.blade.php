@props([
    'class' => '',
    'imgClass' => 'max-h-full max-w-full object-contain p-0.5',
    'fallbackIcon' => 'fa-solid fa-building-columns',
    'fallbackSize' => 'text-base text-gold',
    'alt' => 'شعار جامعة إب'
])

@php
    static $memoizedLogoPath = false;
    if ($memoizedLogoPath === false) {
        // نخزن المسار النسبي للملف فقط دون نطاق/منفذ حتى لا يتسمم الكاش بعنوان طلب سابق ويُحظر عبر CSP على أجهزة/منافذ أخرى
        $cachedLogoPath = \Illuminate\Support\Facades\Cache::remember('uas_university_logo_path_v2', now()->addHour(), function (): string {
            $logoCandidates = [
                'images/logo.png',
                'images/logo.svg',
                'images/logo.jpg',
                'images/logo.jpeg',
            ];
            foreach ($logoCandidates as $candidate) {
                if (file_exists(public_path($candidate))) {
                    return $candidate;
                }
            }

            return '';
        });
        $memoizedLogoPath = $cachedLogoPath !== '' ? $cachedLogoPath : null;
    }

    $basePath = rtrim((string) request()->getBasePath(), '/');
    $logoVersion = ($memoizedLogoPath !== null && file_exists(public_path($memoizedLogoPath)))
        ? filemtime(public_path($memoizedLogoPath))
        : null;
    $logoUrl = $memoizedLogoPath !== null
        ? ($basePath . '/' . ltrim($memoizedLogoPath, '/') . ($logoVersion ? '?v=' . $logoVersion : ''))
        : null;
@endphp

<div {{ $attributes->merge(['class' => "flex items-center justify-center overflow-hidden shrink-0 " . ($class ?: 'w-10 h-10')]) }}>
    @if($logoUrl)
        <img src="{{ $logoUrl }}" alt="{{ $alt }}" class="{{ $imgClass }}">
    @else
        <i class="{{ $fallbackIcon }} {{ $fallbackSize }}"></i>
    @endif
</div>
