@extends('layouts.app')

@section('title', 'جامعة إب — الحساب والأمان')

@section('content')
<div id="account-security-workspace" data-live-url="{{ route('account.show') }}" class="flex-1 flex flex-col gap-3 min-h-0 overflow-y-auto pb-8 pl-0.5">
    @include('account.partials._security_workspace')
</div>
@endsection
