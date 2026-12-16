@extends('layouts.app')

@section('title', 'جامعة إب - النسخ الاحتياطي وسلامة الأرشيف')

@section('subnav_actions')
    <x-subnav-toolbar :crud="false">
        <x-slot:actions>
            <span class="sr-only">النسخ الاحتياطي وسلامة الأرشيف</span>
            @if(\App\Models\AppUser::canCurrent('audit_logs.create'))
                <form method="POST" action="{{ route('maintenance.archive.verify') }}" data-live-form="maintenance" class="inline m-0 shrink-0">
                    @csrf
                    <x-subnav-action type="submit" icon="fa-solid fa-fingerprint text-primary" label="فحص" title="فحص السلامة" />
                </form>

                <form method="POST" action="{{ route('maintenance.backups.store') }}" data-live-form="maintenance" class="m-0 inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-lg pr-2 pl-0.5 py-0.5 max-w-full">
                    @csrf
                    <label class="inline-flex items-center gap-1 font-bold text-slate-700 cursor-pointer whitespace-nowrap text-compact">
                        <input type="checkbox" name="include_archives" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary">
                        <span>الأرشيف</span>
                    </label>
                    <x-subnav-action type="submit" variant="primary" icon="fa-solid fa-cloud-arrow-down" label="نسخ" title="نسخ احتياطي" />
                </form>
            @endif
        </x-slot:actions>
    </x-subnav-toolbar>
@endsection

@section('content')
<div id="maintenance-backups-workspace" data-live-url="{{ route('maintenance.backups.index') }}" class="flex-1 flex flex-col gap-2 min-h-0 overflow-y-auto no-scrollbar pb-2 lg:pb-4">
    @include('maintenance.partials._backups_workspace')
</div>
@endsection
