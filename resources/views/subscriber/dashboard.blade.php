@extends('layouts.app')

@section('title', 'Abone Paneli')
@section('content_width', 'max-w-[100rem]')

@section('content')
    @php
        $apartmentCreateUrl = route(auth()->user()->isSubscriber() ? 'subscriber.apartments.create' : 'apartments.create');
        $portalWelcome = $apartments->isEmpty() && $residenceAccounts->isNotEmpty();
    @endphp
    <header class="mb-5">
        <h1 class="text-2xl font-bold text-slate-950">Abone Paneli</h1>
        <p class="mt-1 text-sm text-slate-600">Hoş geldin {{ auth()->user()->name }}</p>
    </header>
    @include('subscriber.partials.panel-notices')


    @if ($portalWelcome)
    @elseif ($apartments->isEmpty())
        @include('subscriber.partials.first-apartment-welcome')
    @else
        <section class="mb-6" aria-labelledby="managed-apartments-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 id="managed-apartments-title" class="text-lg font-bold text-slate-950">Yönettiğin Apartmanlar</h2>
                @if ($canCreateApartment && ! $hasPendingLegalConsent)
                    @if ($apartmentCount === 1 && ! auth()->user()->isAdminPanelUser() && ! $apartments->first()->commercial_active)
                        <button type="button" id="open-multi-apartment-intro" aria-haspopup="dialog" aria-controls="multi-apartment-intro" class="min-h-11 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">+ Apartman Ekle</button>
                        @include('subscriber.partials.multi-apartment-intro', ['existingApartment' => $apartments->first()])
                    @else
                    <a href="{{ $apartmentCreateUrl }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">+ Apartman Ekle</a>
                    @endif
                @endif
            </div>
            @unless ($canCreateApartment)
                <p class="mb-3 text-sm text-amber-900" role="status">{{ \App\Support\UserApartmentQuota::LIMIT_MESSAGE }}</p>
            @endunless
            @if (session('error'))<p class="mb-3 text-sm text-red-700" role="alert">{{ session('error') }}</p>@endif
            @include('subscriber.partials.apartment-cards', ['showDetails' => true])
        </section>
    @endif

    @include('subscriber.partials.residences')
@endsection
