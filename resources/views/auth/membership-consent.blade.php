@extends('layouts.guest')
@section('title', 'Üyelik Belgeleri')
@section('content')
<div class="w-full max-w-md rounded-2xl bg-white p-4 shadow-sm sm:p-6">
    <h1 class="text-xl font-bold text-slate-950">Üyelik belgeleriniz</h1>
    <p class="mt-1 text-sm text-slate-500">Devam etmek için eksik belge işlemlerini tamamlayın.</p>
    <form method="POST" action="{{ route('legal.membership.accept.store') }}" class="mt-4 space-y-3">
        @csrf
        @include('auth._consents')
        <button type="submit" class="w-full rounded-lg bg-slate-950 px-4 py-2 text-sm font-semibold text-white">Tamamla ve devam et</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-3">
        @csrf
        <button type="submit" class="w-full rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Çıkış yap</button>
    </form>
</div>
@endsection
