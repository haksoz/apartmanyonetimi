@extends($summaryMode ? 'layouts.apartment-setup' : 'layouts.app')

@section('setup_title', 'Sipariş özeti')
@section('setup_description', 'Sipariş no: '.($subscription->payment_reference ?: '—'))
@section('setup_width', '46rem')
@section('setup_close_url', route(request('from') === 'dashboard' ? 'dashboard' : 'subscriber.dashboard'))

@section('title', 'Sipariş detayı')
@section('content_width', 'max-w-4xl')

@section('content')
    @php
        $periodLabel = $subscription->period === 'yearly' ? 'Yıllık' : 'Aylık';
        $isPending = $subscription->status === App\Models\UserSubscription::STATUS_PENDING;
        $isCard = $subscription->payment_method === 'kredi_kartı';
        $isHavale = ! $isCard;
        $hasProof = $subscription->hasPaymentProof();
        $canSubmitProof = $isPending && ! $hasProof && ! $isCard;
        $canCancel = $isPending && $isHavale && ! $hasProof;
        $reopenPaymentModal = $canSubmitProof && ($errors->has('reference_code') || $errors->has('receipt') || $errors->has('payment_info'));
        $statusLabel = match (true) {
            $isCard && ($cardPaymentState['state'] ?? null) === 'review' => 'Ödeme kontrol ediliyor',
            $isPending && $hasProof => 'Onay bekliyor',
            $isPending => 'Ödeme bekliyor',
            $subscription->status === App\Models\UserSubscription::STATUS_ACTIVE && $subscription->started_at?->isFuture() => 'Başlangıç bekleniyor',
            $subscription->status === App\Models\UserSubscription::STATUS_ACTIVE && $subscription->expires_at?->lte(now()) => 'Süresi doldu',
            $subscription->status === App\Models\UserSubscription::STATUS_ACTIVE => 'Aktif',
            $subscription->status === App\Models\UserSubscription::STATUS_CANCELLED => 'İptal edildi',
            default => '—',
        };
    @endphp

    @if ($summaryMode)
        <script>
            if (window.top !== window.self) {
                try {
                    const exitForm = window.top.document.getElementById('payment-exit-form');
                    if (exitForm) exitForm.dataset.exitSent = '1';
                    window.top.location.replace(window.location.href);
                } catch (_) {}
            }
        </script>
    @endif

    @if ($subscription->status === App\Models\UserSubscription::STATUS_ACTIVE && (! $isCard || ($cardPaymentState['state'] ?? null) === 'paid'))
        <p role="status" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">Ödemeniz onaylandı. Kullanım döneminizi aşağıda görebilirsiniz.</p>
    @endif

    @unless ($summaryMode)
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            @unless ($summaryMode)
                <h1 class="text-xl font-bold text-slate-950 sm:text-2xl">Sipariş detayı</h1>
            @endunless
            @unless ($summaryMode)
                <p class="mt-1 font-mono text-sm text-slate-500">{{ $subscription->payment_reference ?: '—' }}</p>
            @endunless
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2">
            @unless ($summaryMode)
                <a href="{{ route('subscriber.subscriptions.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Siparişlerime dön</a>
            @endunless
            @if ($canSubmitProof && ! $summaryMode)
                <button type="button" onclick="document.getElementById('payment-info-modal-{{ $subscription->id }}').classList.remove('hidden')" class="rounded-xl bg-amber-500 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-600">Ödeme Gir</button>
            @endif
        </div>
    </div>
    @endunless

    <article @if ($summaryMode) data-receipt-summary @endif class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <dl class="divide-y divide-slate-200 text-sm">
            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                <dt class="text-slate-500">Ürün</dt>
                <dd class="mt-1 font-semibold text-slate-900 sm:col-span-2 sm:mt-0">{{ $subscription->productLabel() }}</dd>
            </div>
            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                <dt class="text-slate-500">Tarih</dt>
                <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $subscription->created_at?->format('d.m.Y H:i') ?? '—' }}</dd>
            </div>
            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                <dt class="text-slate-500">Durum</dt>
                <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $statusLabel }}</dd>
            </div>

            @if ($subscription->items->isNotEmpty())
                @foreach ($subscription->items as $item)
                    @php
                        $address = trim((string) ($item->apartment?->address ?? ''));
                        $district = trim((string) ($item->apartment?->district ?? ''));
                        $province = trim((string) ($item->apartment?->province ?? ''));
                        $place = collect([$district, $province])->filter()->implode(' / ');
                        if ($address !== '' && ($address === $district || $address === $place)) {
                            $address = '';
                        }
                        $addressLine = collect([$address !== '' ? $address : null, $place !== '' ? $place : null])->filter()->implode(' · ');
                    @endphp
                    <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt class="text-slate-500">Hizmet</dt>
                        <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $subscription->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT ? '5 apartmana kadar yönetim' : $item->apartment_name.' · '.$item->unit_count.' daire AidatCep Kullanım' }} / {{ $periodLabel }}</dd>
                    </div>
                    @if (! $summaryMode && $addressLine !== '')
                        <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                            <dt class="text-slate-500">Adres</dt>
                            <dd class="mt-1 text-slate-900 sm:col-span-2 sm:mt-0">{{ $addressLine }}</dd>
                        </div>
                    @endif
                    @if ($item->apartmentSubscription?->subscription_no)
                        <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                            <dt class="text-slate-500">Abonelik no</dt>
                            <dd class="mt-1 font-mono font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $item->apartmentSubscription->subscription_no }}</dd>
                        </div>
                    @endif
                @endforeach
            @else
                <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                    <dt class="text-slate-500">Hizmet</dt>
                    <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $subscription->package?->name ?? 'Eski paket kaydı' }}</dd>
                </div>
                <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                    <dt class="text-slate-500">Dönem</dt>
                    <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $periodLabel }}</dd>
                </div>
            @endif

            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                <dt class="text-slate-500">Kullanım dönemi</dt>
                <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $isPending ? 'Ödeme onayından sonra kesinleşir' : ($subscription->started_at?->format('d.m.Y').' – '.$subscription->expires_at?->format('d.m.Y')) }}</dd>
            </div>

            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                <dt class="text-slate-500">Ödeme yöntemi</dt>
                <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $subscription->payment_method === 'kredi_kartı' ? 'Kredi kartı' : 'Havale / EFT' }}</dd>
            </div>
            @unless ($summaryMode)
            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                <dt class="text-slate-500">Net tutar</dt>
                <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ number_format((float) ($subscription->net_amount ?? $subscription->price), 2, ',', '.') }} ₺</dd>
            </div>
            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                <dt class="text-slate-500">KDV (%{{ number_format((float) $subscription->tax_rate, 2, ',', '.') }})</dt>
                <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ number_format((float) $subscription->tax_amount, 2, ',', '.') }} ₺</dd>
            </div>
            @endunless
            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                <dt class="text-slate-500">Genel toplam</dt>
                <dd class="mt-1 font-semibold text-slate-900 sm:col-span-2 sm:mt-0">{{ number_format((float) $subscription->price, 2, ',', '.') }} ₺</dd>
            </div>
            @if ($subscription->receipt_reference)
                <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                    <dt class="text-slate-500">Dekont / referans</dt>
                    <dd class="mt-1 font-medium text-slate-900 sm:col-span-2 sm:mt-0">{{ $subscription->receipt_reference }}</dd>
                </div>
            @endif
            @if ($subscription->receipt_path)
                <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                    <dt class="text-slate-500">Dekont</dt>
                    <dd class="mt-1 sm:col-span-2 sm:mt-0">
                        <a href="{{ Storage::url($subscription->receipt_path) }}" target="_blank" class="font-semibold text-emerald-700 hover:text-emerald-800">Dekontu görüntüle</a>
                    </dd>
                </div>
            @endif
        </dl>

        @unless ($summaryMode)
            <section class="border-t border-slate-200 px-4 py-4 text-sm sm:px-6">
                <h2 class="font-semibold text-slate-900">Fatura</h2>
                @if ($subscription->invoice?->xml_imported_at && filled($subscription->invoice->invoice_number) && $subscription->invoice->xml_content)
                    <p class="mt-1 text-slate-600">{{ $subscription->invoice->invoice_number }} · {{ $subscription->invoice->invoice_date?->format('d.m.Y') }}</p>
                    @if ($subscription->invoice->xml_details)
                        <details class="mt-2 rounded-lg bg-slate-50 p-3">
                            <summary class="cursor-pointer font-semibold text-slate-700">Fatura bilgilerini görüntüle</summary>
                            <dl class="mt-3 flex flex-wrap gap-4">
                                @foreach (['net_amount' => 'KDV hariç', 'tax_amount' => 'KDV', 'amount' => 'KDV dahil toplam'] as $key => $label)
                                    @if (isset($subscription->invoice->xml_details[$key]))
                                        <div><dt class="text-slate-500">{{ $label }}</dt><dd class="font-semibold">{{ number_format($subscription->invoice->xml_details[$key], 2, ',', '.') }} ₺</dd></div>
                                    @endif
                                @endforeach
                            </dl>
                            <p class="mt-2 text-xs text-slate-500">Düzenlenmiş faturanın özgün belgesine XML dosyasından ulaşabilirsiniz.</p>
                        </details>
                    @endif
                    <a href="{{ route('subscriber.subscriptions.invoice-xml', $subscription) }}" class="mt-2 inline-block font-semibold text-emerald-700 underline">Faturayı indir (XML)</a>
                @else
                    <p class="mt-1 text-slate-600">{{ $subscription->status === 'active' ? 'Faturanız henüz yayımlanmadı.' : 'Yayımlanmış fatura bulunmuyor.' }}</p>
                @endif
            </section>
        @endunless

        @if ($isCard && $isPending && ! $hasProof)
            <div class="border-t border-slate-200 px-4 py-4 text-sm text-slate-600 sm:px-6">
                <p>{{ config('payments.card_enabled') ? $cardPaymentState['message'] : 'Kartla ödeme şu anda kapalı. Mevcut ödeme işleminizin sonucunu buradan takip edebilirsiniz.' }}</p>
                @if ($cardPaymentState['can_start'])
                    <form method="POST" action="{{ route('subscriber.subscriptions.card.start', $subscription) }}" class="mt-3">
                        @csrf
                        <button class="rounded-xl bg-emerald-600 px-4 py-2 font-semibold text-white">Ödemeye Geç</button>
                    </form>
                @else
                    <a href="{{ route('subscriber.subscriptions.card-result', $subscription) }}" class="mt-3 inline-block font-semibold text-emerald-700 underline">Ödeme durumunu görüntüle</a>
                @endif
            </div>
        @endif

        @if ($isPending && $hasProof)
            <p class="border-t border-amber-200 bg-amber-50 px-4 py-4 text-sm font-semibold text-amber-800 sm:px-6">Ödeme bilgileriniz alınmıştır, admin onayı bekleniyor.</p>
        @endif

        @if ($isHavale && $isPending && $accounts->isNotEmpty() && (! $summaryMode || $canSubmitProof))
            <div class="border-t border-slate-200 px-4 py-5 sm:px-6">
                <h2 class="text-base font-semibold text-slate-900">Banka hesap bilgileri</h2>
                <p class="mt-2 text-sm text-slate-600">Havale/EFT açıklama kısmına aşağıdaki sipariş numarasını yazmayı unutmayın.</p>
                <p class="mt-3 flex items-center gap-3 font-mono text-sm font-semibold text-slate-900">
                    <span id="order-number">{{ $subscription->order_number }}</span>
                    <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('order-number').textContent)" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Kopyala</button>
                </p>
                <div class="mt-4 divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm">
                    @foreach ($accounts as $account)
                        <div class="px-4 py-4">
                            <p class="font-semibold text-slate-900">{{ $account->name }}</p>
                            <p class="mt-2 text-slate-700">Banka: {{ $account->bank_name }}</p>
                            @if ($account->branch)
                                <p class="mt-1 text-slate-700">Şube: {{ $account->branch }}</p>
                            @endif
                            <p class="mt-1 text-slate-700">Hesap sahibi: {{ $account->account_holder }}</p>
                            @if ($account->account_number)
                                <p class="mt-1 text-slate-700">Hesap no: {{ $account->account_number }}</p>
                            @endif
                            <p class="mt-2 flex flex-wrap items-center gap-3">
                                <span class="font-mono text-slate-900">{{ $account->iban }}</span>
                                <button type="button" onclick="navigator.clipboard.writeText('{{ $account->iban }}')" class="text-xs font-semibold text-emerald-700 hover:text-emerald-800">IBAN kopyala</button>
                            </p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($canCancel && ! $summaryMode)
            <div class="border-t border-slate-200 px-4 py-4 sm:px-6">
                <form method="POST" action="{{ route('subscriber.subscriptions.cancel', $subscription) }}">
                    @csrf
                    <button class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Siparişi iptal et</button>
                </form>
            </div>
        @endif
    </article>

    @if ($summaryMode)
        <a href="{{ route('subscriber.subscriptions.receipt', $subscription) }}" class="mt-4 inline-flex min-h-10 w-full items-center justify-center rounded-xl border border-emerald-300 bg-white px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Tüm sipariş detayları</a>
    @else
        @include('partials.billing-snapshot', ['subscription' => $subscription])
        @include('partials.order-legal-acceptances', ['subscription' => $subscription])
    @endif

    @if ($canSubmitProof)
        @include('subscriber.subscriptions.partials.payment-info-modal', [
            'subscription' => $subscription,
            'open' => $reopenPaymentModal,
        ])
    @endif
@endsection

@section('setup_actions')
    @if ($summaryMode && $canSubmitProof)
        <button type="button" onclick="document.getElementById('payment-info-modal-{{ $subscription->id }}').classList.remove('hidden')" class="whitespace-nowrap rounded-lg bg-amber-500 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-600">Ödeme Gir</button>
    @endif
@endsection

@if ($summaryMode)
    @push('setup_styles')
        <style>
            #apartment-setup-dialog[open] { display: flex; flex-direction: column; overflow: hidden; }
            #apartment-setup-dialog > header { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: start; flex-shrink: 0; gap: .5rem; padding: .75rem 1rem; }
            #apartment-setup-dialog > header > div:first-child > div { margin-bottom: .25rem; }
            #apartment-setup-dialog > header img { height: 1.5rem; }
            #apartment-setup-dialog > header .text-xl { font-size: 1rem; }
            #apartment-setup-title { font-size: 1rem; }
            #apartment-setup-description { overflow-wrap: anywhere; }
            #apartment-setup-dialog > main { min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: .75rem 1rem; }
            [data-receipt-summary] > dl > div { display: grid; grid-template-columns: minmax(0, .8fr) minmax(0, 1.4fr); gap: .25rem .75rem; padding: .5rem .75rem; }
            [data-receipt-summary] > dl > div > dd { margin-top: 0; grid-column: auto; overflow-wrap: anywhere; }
            @media (max-width: 400px) {
                #apartment-setup-dialog > header, #apartment-setup-dialog > main { padding-left: .75rem; padding-right: .75rem; }
                #apartment-setup-dialog > header button, #apartment-setup-close { padding-left: .5rem; padding-right: .5rem; font-size: .75rem; }
            }
        </style>
    @endpush
@endif
