@extends('layouts.app')
@section('title', 'Sözleşme sürümü')
@section('content')
<div class="max-w-4xl">
    <a href="{{ route('admin.contracts.edit', $contract) }}" class="text-sm font-semibold text-emerald-700">← Düzenlemeye dön</a>
    <h1 class="mt-3 text-2xl font-bold text-slate-950">{{ $version->title }}</h1>
    <div class="mt-2">@include('legal.version-metadata', ['documentVersion' => $version->version, 'publicationDate' => $version->published_at])</div>
    <article class="mt-6 whitespace-pre-wrap rounded-xl border border-slate-200 bg-white p-6 text-sm leading-relaxed">{!! \App\Support\LegalPlaceholders::html($version->body, null) !!}</article>
    <p class="mt-4 break-all text-xs text-slate-500">İçerik özeti (SHA-256): {{ $version->content_sha256 }}</p>
    <form method="POST" action="{{ route('admin.contracts.update', $contract) }}" class="mt-6">
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ $contract->revision }}">
        <input type="hidden" name="title" value="{{ $version->title }}">
        <textarea name="body" hidden>{{ $version->body }}</textarea>
        <input type="hidden" name="change_note" value="{{ $version->version }} sürümü temel alındı">
        <p class="text-sm text-slate-500">Bu metni taslağa alıp yeni bir sürüm olarak yayınlayabilirsiniz. Mevcut taslak metni değiştirilir.</p>
        <button type="submit" class="mt-3 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Bu sürümü taslağa al</button>
    </form>
</div>
@endsection
