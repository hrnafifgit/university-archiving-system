@props([
    'src' => null,
    'name' => '',
    'size' => 'w-9 h-9',
    'text' => 'text-xs',
    'square' => false,
])

@php
    // نزع الألقاب (أ. / د. / أ.د. / م.) قبل أخذ الحرفين الأولين
    $cleanName = trim((string) preg_replace(
        '/^(?:(?:أ\.\s*م\.\s*د\.?|أ\.\s*د\.?|أ\.|د\.|م\.|الأستاذ|الدكتور|المهندس|السيد)\s*)+/u',
        '',
        trim((string) $name)
    ));
    $parts = preg_split('/\s+/u', $cleanName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    // فاصل عديم العرض يمنع وصل الحرفين ببعضهما فيظهران كحرفين منفصلين
    $initials = $parts === []
        ? ''
        : mb_substr($parts[0], 0, 1).(isset($parts[1]) ? "\u{200C}".mb_substr($parts[1], 0, 1) : '');
@endphp

<span data-avatar {{ $attributes->class(['avatar', 'avatar-square' => $square, $size, $text]) }} title="{{ $name }}">
    <span data-avatar-fallback class="{{ $src ? 'hidden' : '' }}" aria-hidden="true">
        @if($initials !== '')
            {{ $initials }}
        @else
            <i class="fa-solid fa-user"></i>
        @endif
    </span>
    @if($src)
        <img data-avatar-img src="{{ $src }}" alt="" loading="lazy">
    @endif
</span>
