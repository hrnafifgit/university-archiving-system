@extends('layouts.app')

@section('title', 'جامعة إب — لوحة التحكم والمؤشرات')

@section('content')
    <div id="dashboard-live-root"
         data-live-url="{{ route('dashboard.live_data') }}"
         data-live-audit-url="{{ route('dashboard.live_audit_stats') }}"
         class="flex-1 flex flex-col min-h-0">
        @include('dashboard._admin')
    </div>
@endsection
