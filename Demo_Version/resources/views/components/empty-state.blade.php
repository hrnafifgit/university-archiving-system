@props([
    'icon' => 'fa-solid fa-folder-open',
    'title' => 'لا توجد بيانات متاحة حالياً',
    'description' => null,
    'colspan' => null,
])

@if($colspan)
    <tr>
        <td colspan="{{ $colspan }}" class="px-6 py-10 text-center text-slate-500">
            <div class="flex flex-col items-center justify-center gap-2">
                <i class="{{ $icon }} text-2xl text-slate-300"></i>
                <p class="font-bold text-sm text-slate-600">{{ $title }}</p>
                @if($description)
                    <p class="text-xs text-slate-400">{{ $description }}</p>
                @endif
                {{ $slot }}
            </div>
        </td>
    </tr>
@else
    <div {{ $attributes->merge(['class' => 'px-6 py-10 text-center text-slate-500 flex flex-col items-center justify-center gap-2']) }}>
        <i class="{{ $icon }} text-2xl text-slate-300"></i>
        <p class="font-bold text-sm text-slate-600">{{ $title }}</p>
        @if($description)
            <p class="text-xs text-slate-400">{{ $description }}</p>
        @endif
        {{ $slot }}
    </div>
@endif
