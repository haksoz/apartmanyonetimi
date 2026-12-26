@extends('layouts.app')

@section('content')
    @include('apartments._header')
    @include('apartments._settings-navigation')

    <form method="POST" action="{{ route('apartments.late-compensation.update', $apartment) }}" class="apartment-policy-form mb-8 space-y-3">
        @csrf
        @method('PUT')
        @include('late-compensation._settings')
    </form>
    @if ($lateCompensationEnrollments->isNotEmpty())
        @include('late-compensation._enrollment-history')
    @endif
@endsection
