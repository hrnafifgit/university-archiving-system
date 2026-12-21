@props([
    'closeId' => null,
    'form' => null,
    'submitLabel' => 'حفظ',
    'cancelLabel' => 'إلغاء',
    'submitClass' => 'bg-primary hover:bg-primary-dark text-white',
    'submitIcon' => 'fa-solid fa-check text-xs',
    'cancelOnclick' => null,
])

@php
    $resolvedCancelOnclick = $cancelOnclick ?? ($closeId ? "closeModal('{$closeId}')" : "this.closest('[data-modal-backdrop]')?.classList.add('hidden')");
@endphp

<div {{ $attributes->merge(['class' => 'flex justify-end gap-2 pt-3 border-t border-slate-200']) }}>
    <x-button
        variant="subtle"
        size="md"
        data-modal-close="{{ $closeId }}"
        class="text-xs px-3.5 rounded-md"
        onclick="{{ $resolvedCancelOnclick }}">
        {{ $cancelLabel }}
    </x-button>
    <x-button
        type="submit"
        :form="$form"
        variant="primary"
        size="md"
        class="{{ $submitClass }} text-xs px-4 rounded-md shadow-xs"
        :icon="$submitIcon ?: null">
        {{ $submitLabel }}
    </x-button>
</div>
