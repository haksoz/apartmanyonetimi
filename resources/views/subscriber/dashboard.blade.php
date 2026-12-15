@extends('layouts.app')

@section('title', 'Abone Paneli')
@section('content_width', 'max-w-[100rem]')

@section('content')
    @php($apartmentCreateUrl = route(auth()->user()->isSubscriber() ? 'subscriber.apartments.create' : 'apartments.create'))
    <header class="mb-5">
        <h1 class="text-2xl font-bold text-slate-950">Abone Paneli</h1>
        <p class="mt-1 text-sm text-slate-600">Apartmanlarınızı ve aboneliklerinizi yönetin.</p>
    </header>
    @include('subscriber.partials.panel-notices')
    @include('subscriber.partials.free-management-choice')

    <div class="mb-6 grid items-stretch gap-4 lg:grid-cols-2">
        @include('subscriber.partials.management-capacity')
        @include('subscriber.partials.multi-apartment-subscription')
    </div>

    <section class="mb-6" aria-labelledby="managed-apartments-title">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <h2 id="managed-apartments-title" class="text-lg font-bold text-slate-950">Yönettiğim Apartmanlar</h2>
            @if ($canCreateApartment && ! $hasPendingLegalConsent)
                <a href="{{ $apartmentCreateUrl }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">+ Apartman Ekle</a>
            @endif
        </div>
        @if ($apartments->isNotEmpty())
            @include('subscriber.partials.apartment-cards', ['showDetails' => true])
        @else
            <div @if (! $hasPendingLegalConsent && $canCreateApartment && $residenceAccounts->isEmpty()) id="first-apartment-setup" @endif class="rounded-2xl border border-dashed border-slate-300 bg-white p-5 sm:p-6">
                <h3 class="font-semibold text-slate-950">Henüz bir apartmanınız bulunmuyor.</h3>
                @if ($canCreateApartment)
                    <p class="mt-1 text-sm text-slate-600">İlk apartmanınızı oluşturarak AidatCep'i kullanmaya başlayabilirsiniz.</p>
                    @if (! $hasPendingLegalConsent)
                        <a href="{{ $apartmentCreateUrl }}" class="mt-3 inline-flex rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Apartman Ekle</a>
                    @endif
                @else
                    <p class="mt-1 text-sm text-slate-600">Apartman oluşturmak için hesabınıza yönetim hakkı tanımlanması gerekiyor.</p>
                    <a href="{{ route('profile.edit') }}#apartment-management" class="mt-3 inline-flex text-sm font-semibold text-emerald-800 underline">Apartman yönetimi için destek alın</a>
                @endif
            </div>
        @endif
    </section>

    @include('subscriber.partials.residences')
@endsection
