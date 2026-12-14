@extends('layouts.app')
@section('title', 'Sözleşme önizleme')
@section('content')
<div class="max-w-4xl">
    <h1 class="text-2xl font-bold text-slate-950">Önizleme: {{ $data['title'] }}</h1>
    <p class="mt-2 text-sm text-slate-500">Sipariş alanları açıklamalarıyla gösterilir. Bu önizleme metni yayınlamaz.</p>
    <p class="mt-2 text-sm text-slate-500">Taslak önizlemesi — sürüm ve yayın tarihi, yayınlama sırasında belirlenir ve metnin üzerinde ayrıca gösterilir.</p>
    <article class="mt-6 whitespace-pre-wrap rounded-xl border border-slate-200 bg-white p-6 text-sm leading-relaxed">{!! $html !!}</article>
    <form method="POST" action="{{ route('admin.contracts.update', $contract) }}" class="mt-5 flex flex-wrap gap-3">
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ $data['revision'] }}">
        <input type="hidden" name="title" value="{{ $data['title'] }}">
        <textarea name="body" hidden>{{ $data['body'] }}</textarea>
        <textarea name="change_note" hidden>{{ $data['change_note'] ?? '' }}</textarea>
        <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">Bu metni taslak olarak kaydet</button>
        <button type="button" onclick="history.back()" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Düzenlemeye dön</button>
    </form>
</div>
@endsection
