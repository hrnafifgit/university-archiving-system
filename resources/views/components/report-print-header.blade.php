@props([
    'title',
    'subtitle' => 'نيابة الشؤون الأكاديمية',
    'wrapperClass' => 'hidden print:flex border-b-2 border-slate-700 pb-2 mb-3 items-center justify-between flex-wrap gap-2 select-none print:pb-1.5 print:mb-2',
])

<div {{ $attributes->merge(['class' => $wrapperClass]) }}>
    <div class="flex items-center gap-2.5">
        <x-university-logo class="w-12 h-12 print:w-11 print:h-11" />
        <div class="text-right">
            <div class="text-2xs font-bold text-slate-700 leading-tight">الجمهورية اليمنية</div>
            <div class="text-xs font-black text-primary leading-tight">جامعة إب</div>
            <div class="text-micro-plus font-bold text-slate-500 leading-tight">{{ $subtitle }}</div>
        </div>
    </div>

    <div class="text-center w-full md:w-auto md:flex-1 print:flex-1">
        <h2 class="text-sm sm:text-base font-black text-slate-900 leading-tight print:text-sm">{{ $title }}</h2>
        @isset($meta)
            {{ $meta }}
        @endisset
    </div>

    @isset($right)
        {{ $right }}
    @endisset
</div>
