@extends('layouts.checkout')

@section('content')
    @php
        $checkoutReturn = old('checkout_return', request('from')) === 'dashboard' ? 'dashboard' : 'subscriber';
        $checkoutCloseUrl = route($checkoutReturn === 'dashboard' ? 'dashboard' : 'subscriber.dashboard');
    @endphp
    @if (isset($checkoutUnavailable))
        <main class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
                <h1 class="text-xl font-bold text-slate-950">Ödeme yöntemi bulunamadı</h1>
                <p role="alert" class="mt-2 text-sm text-slate-700">{{ $checkoutUnavailable }}</p>
                <a href="{{ $checkoutCloseUrl }}" class="mt-4 inline-flex rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Geri Dön</a>
            </div>
        </main>
    @elseif ($checkoutApartment || ($multiApartment ?? false))
        @include('subscriber.partials.checkout-script')
        @php
            $apartment = $checkoutApartment;
            $monthly = $apartment?->monthly_quote ?? \App\Support\MultiApartmentManagement::quote('monthly');
            $yearly = $apartment?->yearly_quote ?? \App\Support\MultiApartmentManagement::quote('yearly');
            $billingMode = old('billing_mode', $billingProfiles->isEmpty() ? 'new' : 'existing');
            $payModalId = 'subscription-checkout';
            $payStep = $errors->hasAny(['period', 'quote_signature', 'apartment_ids']) ? 'plan'
                : ($errors->hasAny(['billing_mode', 'billing_profile_id', 'billing_label', 'billing_party_type', 'billing_legal_name', 'billing_address', 'billing_identity_number', 'billing_tax_office']) ? 'billing'
                : ($errors->any() ? 'payment' : 'plan'));
        @endphp
        @section('title', ($multiApartment ?? false) ? 'Çoklu Apartman Yönetimi' : 'Ücretli Apartman Aboneliği')
        @include('subscriber.partials.checkout-page')
        <script>
            const checkout = document.querySelector('[data-pay-modal]');
            payLegalFill(checkout);
            payTrack(checkout, 'viewed');
            checkout.addEventListener('change', function (event) {
                const field = event.target.matches('[data-billing-choice]')
                    ? (checkout.querySelector('[name="billing_mode"]').value === 'new' ? 'billing_mode' : 'billing_profile_id')
                    : event.target.name;
                if (['period', 'payment_method', 'billing_mode', 'billing_profile_id', 'billing_party_type'].includes(field)) {
                    payTrack(checkout, 'changed', null, field);
                }
            });
            checkout.querySelectorAll('[data-pay-document]').forEach(dialog => {
                dialog.addEventListener('cancel', event => {
                    event.preventDefault();
                    payStep(dialog.querySelector('[data-pay-back]'), 'back');
                });
            });
        </script>
    @else
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 sm:py-8">
            <main aria-labelledby="checkout-picker-title" class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-5">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2"><img src="{{ asset('images/logo.png') }}" alt="" class="h-8 w-auto"><span class="text-xl font-bold"><span style="color:#336633">Aidat</span><span class="text-slate-400">Cep</span></span></div>
                    <a href="{{ $checkoutCloseUrl }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Satın Almayı İptal Et</a>
                </div>
                <h1 id="checkout-picker-title" class="text-lg font-bold">Abonelik ve Ödeme</h1>
                <p class="mt-1 text-sm text-slate-500">İşlem yapmak istediğiniz apartmanı seçin. Her sipariş tek apartman içindir.</p>
                @if (session('status'))<p class="mt-3 text-sm text-emerald-700">{{ session('status') }}</p>@endif
                @if ($errors->any())<ul role="alert" class="mt-3 text-sm text-red-600">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
                <div class="mt-4 space-y-3">
                    @forelse ($apartments as $apartment)
                        <article class="rounded-xl border border-slate-200 p-4">
                            <h2 class="font-semibold">{{ $apartment->name }}</h2>
                            @if ($apartment->offer['action'] === 'pending')
                                <p class="mt-1 text-sm text-amber-800">Ödeme Bekleyen Siparişiniz Var</p>
                                @if ((int) $apartment->offer['order']->user_id === (int) auth()->id())
                                    <a href="{{ route('subscriber.subscriptions.receipt', $apartment->offer['order']) }}" class="mt-2 inline-block font-semibold text-emerald-700 underline">Ödemeye Devam Et</a>
                                @else
                                    <p class="mt-1 text-sm text-slate-500">Bu apartmanın başka bir kullanıcı tarafından açılmış siparişi bulunuyor.</p>
                                @endif
                            @elseif ($apartment->monthly_quote['requires_quote'])
                                <p class="mt-1 text-sm text-slate-500">{{ \App\Support\ApartmentCommercial::QUOTE_MESSAGE }}</p>
                            @elseif ($apartment->offer['record'])
                                <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id, 'from' => $checkoutReturn]) }}" class="mt-2 inline-block rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white">{{ $apartment->offer['action'] === 'upgrade' ? 'Ücretliye Geç' : 'Yenile' }}</a>
                            @else
                                <p class="mt-1 text-sm text-slate-500">Apartmanın abonelik kurulumu tamamlanmalıdır.</p>
                            @endif
                        </article>
                    @empty
                        <p class="text-sm text-slate-500">Ücretli kullanım için önce bir apartman oluşturun.</p>
                    @endforelse
                </div>
            </main>
        </div>
    @endif
@endsection
