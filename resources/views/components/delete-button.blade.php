@props([
    'action',
    'confirm' => 'تأكيد الحذف؟',
    'title' => 'حذف',
    'btnClass' => 'p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer',
    'formClass' => 'inline',
    'label' => null,
    'liveForm' => null,
])

<form method="POST" action="{{ $action }}" class="{{ $formClass }}" data-confirm="{{ $confirm }}" @if($liveForm) data-live-form="{{ $liveForm }}" @endif>
    @csrf
    @method('DELETE')
    {{ $slot }}
    <x-button
        type="submit"
        variant="danger-outline"
        size="icon-xs"
        class="{{ $btnClass }}"
        icon="fa-solid fa-trash-can"
        title="{{ $title }}"
        aria-label="{{ $title }}">
        @if($label)
            <span>{{ $label }}</span>
        @endif
    </x-button>
</form>
