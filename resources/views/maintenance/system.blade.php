@extends('layouts.app')

@section('title', 'جامعة إب - مراقبة صحة النظام')

@section('subnav_actions')
    <x-subnav-toolbar :crud="false">
        <x-slot:actions>
            <span class="sr-only">مراقب صحة النظام</span>
            @if(\App\Models\AppUser::canCurrent('audit_logs.create'))
                <form method="POST" action="{{ route('maintenance.system.run') }}" data-live-form="maintenance" class="inline m-0">
                    @csrf
                    <input type="hidden" name="task" value="verify_archive">
                    <x-subnav-action type="submit" icon="fa-solid fa-fingerprint text-primary" label="الأرشيف" title="فحص الأرشيف" />
                </form>

                <form method="POST" action="{{ route('maintenance.system.run') }}" data-live-form="maintenance" class="inline m-0">
                    @csrf
                    <input type="hidden" name="task" value="clear_cache">
                    <x-subnav-action type="submit" icon="fa-solid fa-broom" label="الكاش" title="تحديث الكاش" />
                </form>

                <form method="POST" action="{{ route('maintenance.system.run') }}" data-live-form="maintenance" class="inline m-0">
                    @csrf
                    <input type="hidden" name="task" value="alerts_scan">
                    <x-subnav-action type="submit" variant="primary" icon="fa-solid fa-bell" label="التنبيهات" title="فحص التنبيهات" />
                </form>
            @endif
        </x-slot:actions>
    </x-subnav-toolbar>
@endsection

@section('content')
<div id="maintenance-system-workspace" data-live-url="{{ route('maintenance.system.index') }}" class="flex-1 flex flex-col gap-2.5 min-h-0 overflow-y-auto no-scrollbar pb-2 lg:pb-4">
    @include('maintenance.partials._system_workspace')
</div>
@endsection
