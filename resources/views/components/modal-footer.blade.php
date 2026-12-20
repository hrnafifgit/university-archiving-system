@props([
    'closeId' => null,
    'submitLabel' => 'حفظ',
    'cancelLabel' => 'إلغاء',
    'submitClass' => 'bg-primary hover:bg-primary-dark text-white',
    'submitIcon' => 'fa-solid fa-check text-xs',
    'cancelOnclick' => null,
])

@php
    $resolvedCancelOnclick = $cancelOnclick ?? ($closeId ? "closeModal('{$closeId}')" : "this.closest('[data-modal-backdrop]')?.classList.add('hidden')");
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-wrap justify-end gap-2 pt-4 mt-1 border-t border-slate-200/80']) }}>
    <x-button
        variant="subtle"
        size="md"
        data-modal-close="{{ $closeId }}"
        class="text-xs px-4 rounded-xl"
        onclick="{{ $resolvedCancelOnclick }}">
        {{ $cancelLabel }}
    </x-button>
    <x-button
        type="submit"
        variant="primary"
        size="md"
        class="{{ $submitClass }} text-xs px-5 rounded-xl"
        :icon="$submitIcon ?: null">
        {{ $submitLabel }}
    </x-button>
</div>
