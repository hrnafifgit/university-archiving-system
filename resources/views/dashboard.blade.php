@extends('layouts.app')

@section('title', 'جامعة إب — ' . (($isSelf ?? false) ? 'بوابة الكادر الذاتية' : 'لوحة التحكم والمؤشرات'))

@section('content')
    <div id="dashboard-live-root"
         data-live-url="{{ route('dashboard.live_data') }}"
         data-live-audit-url="{{ route('dashboard.live_audit_stats') }}"
         class="flex-1 flex flex-col min-h-0">
        @if($isSelf ?? false)
            @include('dashboard._self')
        @else
            @include('dashboard._admin')
        @endif
    </div>
@endsection
