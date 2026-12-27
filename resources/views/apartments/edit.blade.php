@extends('layouts.app')

@section('title', 'Bilgileri Düzenle')

@section('content')
    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-950 sm:text-2xl">Bilgileri Düzenle</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $apartment->name }}</p>
    </div>

    <form method="POST" action="{{ route('apartments.update', $apartment) }}" class="max-w-2xl overflow-hidden rounded-2xl bg-white shadow-sm">
        @csrf
        @method('PUT')

        <h2 class="border-b border-slate-100 px-4 py-4 text-lg font-bold text-slate-950 md:px-6">Apartman bilgileri</h2>
        @include('apartments._edit-fields')

        <div class="flex flex-wrap justify-end gap-3 border-t border-slate-100 px-4 py-4 md:px-6">
            <a href="{{ route('apartments.show', $apartment) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</a>
            <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Kaydet</button>
        </div>
    </form>
@endsection
