@extends('layouts.app')

@section('title', 'جامعة إب — الحساب والأمان')

@section('content')
<div id="account-security-workspace" data-live-url="{{ route('account.show') }}" class="flex-1 flex flex-col gap-3 lg:min-h-0 lg:overflow-hidden pb-12 lg:pb-2">
    @include('account.partials._security_workspace')
</div>
@endsection
