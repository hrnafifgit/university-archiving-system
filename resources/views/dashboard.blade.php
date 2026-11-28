@extends('layouts.app')

@section('title', 'جامعة إب — ' . (($isSelf ?? false) ? 'بوابة الكادر الذاتية' : 'لوحة التحكم والمؤشرات'))

@section('content')
    @if($isSelf ?? false)
        @include('dashboard._self')
    @else
        @include('dashboard._admin')
    @endif
@endsection
