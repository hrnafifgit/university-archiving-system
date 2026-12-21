{{-- أيقونة معلومات صغيرة تعرض الشرح كتلميح بدل فقرة نصية طويلة --}}
@props(['text', 'icon' => 'fa-solid fa-circle-info'])
<span {{ $attributes->merge(['class' => 'uas-hint']) }} tabindex="0" role="note" title="{{ $text }}" aria-label="{{ $text }}"><i class="{{ $icon }} text-[0.8em]" aria-hidden="true"></i></span>
