@extends('layouts.app')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-950">Kategori Düzenle</h1>
            <p class="mt-1 text-sm text-slate-500">Kategori adını, tipini ve aktiflik durumunu düzenleyin.</p>
        </div>
        <a href="{{ route('categories.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 py-2 sm:min-h-0 text-sm font-semibold text-slate-700 hover:bg-slate-50">Kategorilere Dön</a>
    </div>

    @include('categories.form', [
        'action' => route('categories.update', $category),
        'method' => 'PUT',
        'category' => $category,
        'buttonText' => 'Kategori Güncelle',
    ])
@endsection
