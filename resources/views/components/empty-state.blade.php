@props([
    'icon' => 'fa-solid fa-folder-open',
    'title' => 'لا توجد بيانات متاحة حالياً',
    'description' => null,
    'colspan' => null,
])

@if($colspan)
    <tr>
        <td colspan="{{ $colspan }}" class="px-6 py-12 text-center text-slate-500">
            <div class="flex flex-col items-center justify-center gap-2.5">
                <span class="uas-empty-icon w-16 h-16 rounded-2xl inline-flex items-center justify-center mb-2"><i class="{{ $icon }} text-2xl text-primary/45"></i></span>
                <p class="font-extrabold text-sm text-slate-800">{{ $title }}</p>
                @if($description)
                    <p class="text-xs text-slate-500 max-w-sm leading-relaxed">{{ $description }}</p>
                @endif
                {{ $slot }}
            </div>
        </td>
    </tr>
@else
    <div {{ $attributes->merge(['class' => 'px-6 py-12 text-center text-slate-500 flex flex-col items-center justify-center gap-2.5']) }}>
        <span class="uas-empty-icon w-16 h-16 rounded-2xl inline-flex items-center justify-center mb-2"><i class="{{ $icon }} text-2xl text-primary/45"></i></span>
        <p class="font-extrabold text-sm text-slate-800">{{ $title }}</p>
        @if($description)
            <p class="text-xs text-slate-500 max-w-sm leading-relaxed">{{ $description }}</p>
        @endif
        {{ $slot }}
    </div>
@endif
