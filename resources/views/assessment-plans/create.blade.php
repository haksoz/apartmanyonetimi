@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @include('assessment-plans._header')
    <form method="POST" action="{{ route('assessment-plans.store') }}" class="space-y-4">
        @csrf
        @include('assessment-plans._form')
    </form>
    @include('components.period-picker', [
        'periodPickerId' => 'assessment-start',
        'periodPickerTitle' => 'Başlangıç Ayını Seç',
        'periodPickerMinimum' => $minimumStartPeriod,
        'periodPickerAllowClear' => false,
        'periodPickerReplaceMonthInput' => true,
    ])
@endsection
