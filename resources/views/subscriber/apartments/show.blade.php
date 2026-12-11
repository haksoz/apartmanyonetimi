@extends('layouts.app')

@section('title', $apartment->name)

@section('content')
    @php
        $active = $apartment->commercial_active;
        $expired = $apartment->commercial_expired;
        $pendingOrder = $apartment->commercial_pending?->subscription;
        $ownPending = $pendingOrder && (int) $pendingOrder->user_id === (int) auth()->id();
        $monthly = $apartment->monthly_quote;
        $yearly = $apartment->yearly_quote;
        $needsQuote = ($monthly['requires_quote'] ?? false) && ! $active;
        $canPurchase = $apartment->can_purchase && ! $pendingOrder && ! $needsQuote;
        $canManage = $apartment->can_purchase || auth()->user()->isAdmin();
        $nextStep = $canManage ? $apartment->nextSetupStep() : null;
        $paidUntil = $apartment->commercial_coverage_end ?? $active?->expires_at;
        $periodLabel = $active?->subscription?->notes === 'Tanımlı süre'
            ? 'Tanımlı süre'
            : ($active?->subscription?->period === 'yearly' ? 'Yıllık' : 'Aylık');
        $place = collect([$apartment->district, $apartment->province])->filter()->implode(' / ');
        $rows = [
            'Yönetici' => $apartment->user?->name,
            'Yönetici dairesi' => $apartment->managerUnit?->unit_no,
            'Hesap açılış tarihi' => $apartment->account_opening_date?->format('d.m.Y'),
            'Kayıt tarihi' => $apartment->created_at?->format('d.m.Y'),
            'Kurulum tarihi' => $apartment->setup_completed_at?->format('d.m.Y'),
        ];
        $usageRows = [
            'Abonelik numarası' => $apartment->subscription_no,
            'Paket' => $active ? $periodLabel : null,
            'Dönem başlangıcı' => $active?->started_at?->format('d.m.Y'),
            'Dönem bitişi' => $active ? ($paidUntil?->format('d.m.Y') ?? 'Süresiz') : null,
            'Son ücretli bitiş' => $active ? null : $expired?->expires_at?->format('d.m.Y'),
        ];
    @endphp

    <a href="{{ route('subscriber.dashboard') }}" class="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-emerald-800 hover:underline">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h14" />
        </svg>
        Abone paneline dön
    </a>

    <header class="mb-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h1 class="break-words text-2xl font-bold text-slate-950">{{ $apartment->name }}</h1>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-slate-600">
                    <span>{{ $apartment->unit_count }} daire{{ $place !== '' ? ' · '.$place : '' }}</span>
                    @if ($apartment->code)
                        <span class="rounded-md bg-slate-100 px-2.5 py-1 text-xs text-slate-600">
                            Apartman kodu <strong class="ml-1 font-mono text-sm text-slate-900">{{ $apartment->code }}</strong>
                        </span>
                    @endif
                </div>
            </div>
            @if ($canManage)
                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('subscriber.apartment.update') }}">
                        @csrf
                        <input type="hidden" name="apartment_id" value="{{ $apartment->id }}">
                        <button type="submit" class="rounded-lg bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">{{ $nextStep ? 'Kuruluma Devam Et' : 'Apartmanı Yönet' }}</button>
                    </form>
                    <a href="{{ route('subscriber.apartments.edit', $apartment) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Bilgileri Düzenle</a>
                </div>
            @endif
        </div>
        @if ($nextStep)
            @include('subscriber.partials.apartment-setup-status')
        @endif
    </header>

    <div class="grid items-start gap-5 xl:grid-cols-5">
        <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 xl:col-span-3" aria-labelledby="apartment-details-title">
            <h2 id="apartment-details-title" class="text-lg font-semibold text-slate-950">Apartman bilgileri</h2>
            <dl class="mt-4 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                @if ($apartment->address)
                    <div class="border-b border-slate-100 pb-4 sm:col-span-2">
                        <dt class="text-slate-500">Adres</dt>
                        <dd class="mt-1 break-words font-medium text-slate-900">{{ $apartment->address }}</dd>
                    </div>
                @endif
                @foreach ($rows as $label => $value)
                    @if (filled($value))
                        <div>
                            <dt class="text-slate-500">{{ $label }}</dt>
                            <dd class="mt-1 break-words font-medium text-slate-900">{{ $value }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </section>

        <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 xl:col-span-2" aria-labelledby="apartment-usage-title">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h2 id="apartment-usage-title" class="text-lg font-semibold text-slate-950">Abonelik ve kullanım</h2>
                <span @class([
                    'rounded-full px-2.5 py-1 text-xs font-semibold',
                    'bg-emerald-50 text-emerald-800' => $active,
                    'bg-slate-100 text-slate-700' => ! $active,
                ])>{{ $active ? 'Ücretli kullanım' : 'Ücretsiz temel kullanım' }}</span>
            </div>

            @if ($pendingOrder || (! $active && $expired))
                <div class="mt-4 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-950">
                    @if ($pendingOrder)
                        <p class="font-semibold">{{ $ownPending && $pendingOrder->hasPaymentProof() ? 'Ödeme onayı bekleniyor' : 'Ödeme bekleniyor' }}</p>
                        <p class="mt-1">
                            {{ $pendingOrder->order_number ?: 'Sipariş' }}
                            · {{ $pendingOrder->period === 'yearly' ? 'Yıllık' : 'Aylık' }}
                            · {{ number_format((float) $pendingOrder->price, 2, ',', '.') }} ₺
                            @unless ($ownPending)
                                · {{ $pendingOrder->user?->name }}
                            @endunless
                        </p>
                        @if ($ownPending)
                            <a href="{{ route('subscriber.subscriptions.receipt', $pendingOrder) }}" class="mt-1 inline-block font-semibold underline">Sipariş Detayları</a>
                        @endif
                    @else
                        <p>Ücretli kullanım süreniz sona erdi.</p>
                    @endif
                </div>
            @endif

            @if (collect($usageRows)->contains(fn ($value) => filled($value)))
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    @foreach ($usageRows as $label => $value)
                        @if (filled($value))
                            <div>
                                <dt class="text-slate-500">{{ $label }}</dt>
                                <dd class="mt-0.5 break-words font-medium text-slate-900">{{ $value }}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
            @endif

            @if ($needsQuote)
                <p class="mt-4 text-sm text-slate-700">{{ $monthly['message'] }}</p>
            @elseif ($active || $canPurchase)
                <details class="mt-4 rounded-lg border border-slate-200 px-3 py-2.5">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-800">Ücretli kullanım özellikleri</summary>
                    @include('partials.paid-usage-benefits', ['benefitsClass' => 'mt-2 list-disc space-y-1 pl-4 text-sm text-slate-700'])
                </details>
                @if ($canPurchase && ! $active && isset($monthly['amount'], $yearly['amount']))
                    <dl class="mt-4 grid grid-cols-2 gap-2 text-sm">
                        @foreach (['Aylık' => $monthly, 'Yıllık' => $yearly] as $period => $quote)
                            <div class="min-w-0 rounded-lg bg-slate-50 px-3 py-2">
                                <dt class="text-xs text-slate-600">{{ $period }}</dt>
                                <dd class="mt-0.5 font-semibold text-slate-950">{{ number_format($quote['amount'], 2, ',', '.') }} ₺</dd>
                                <dd class="mt-0.5 text-xs text-slate-600">{{ number_format($quote['net_amount'], 2, ',', '.') }} ₺ + {{ number_format($quote['tax_amount'], 2, ',', '.') }} ₺ KDV</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            @endif

            @php($canTriggerAidat = $canManage && \App\Support\FeatureGate::allows($apartment, 'auto_dues'))
            @if ($canPurchase || $canTriggerAidat)
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    @if ($canPurchase)
                        <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]) }}" class="inline-flex rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50">{{ ($active || $expired) ? 'Yenile' : 'Ücretliye Geç' }}</a>
                    @endif
                    @if ($canTriggerAidat)
                        <form method="POST" action="{{ route('subscriber.apartments.trigger-aidat', $apartment) }}">
                            @csrf
                            <button type="submit" class="rounded-lg border border-emerald-200 px-4 py-2.5 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Aidat Tetikle</button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    </div>
@endsection
