@extends('layouts.app')

@section('title', $apartment->name)

@section('content')
    @php
        $active = $apartment->commercial_active;
        $expired = $apartment->commercial_expired;
        $pendingOrder = ($apartment->commercial_pending ?? $apartment->commercial_card_pending)?->subscription;
        $ownPending = $pendingOrder && (int) $pendingOrder->user_id === (int) auth()->id();
        $managementAllowed = app(\App\Support\ManagementCapacity::class)->allows(auth()->user(), $apartment);
        $canManage = ($apartment->can_purchase || auth()->user()->isAdmin()) && $managementAllowed;
        $nextStep = $canManage ? $apartment->nextSetupStep() : null;
        $paidUntil = $apartment->commercial_coverage_end ?? $active?->expires_at;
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
            'Kullanım hakkı' => $active?->usageLabel() ?? ($managementAllowed ? 'Süresiz ücretsiz kullanım' : 'Plus kullanım süresi sona erdi'),
            'Dönem başlangıcı' => $active?->started_at?->format('d.m.Y'),
            'Mevcut dönem bitişi' => $active ? ($active->expires_at?->format('d.m.Y') ?? 'Süresiz') : null,
            'Sonraki ödenmiş dönem başlangıcı' => $apartment->commercial_next?->started_at?->format('d.m.Y'),
            'Toplam kullanım bitişi' => $active && $paidUntil?->gt($active->expires_at) ? $paidUntil->format('d.m.Y') : null,
            'Son kullanım bitişi' => $active ? null : $expired?->expires_at?->format('d.m.Y'),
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
                    'bg-emerald-50 text-emerald-800' => (bool) $active,
                    'bg-slate-100 text-slate-700' => ! $active,
                ])>{{ $active || ! $managementAllowed ? \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_APARTMENT] : \App\Models\UserSubscription::BASIC_LABEL }}</span>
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
                        <p>Plus kullanım süresi sona erdi.</p>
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

            @if (! $managementAllowed)
                <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm leading-relaxed text-amber-950">Bu apartmanın yönetim erişimi kısıtlıdır. Apartman ve mali kayıtlarınız ile malik ve kiracı erişimleri korunur.</p>
            @endif

            @if ($apartment->commercial_permanent)
                <a href="{{ route('subscriber.subscriptions.detail', $apartment->commercial_permanent) }}" class="mt-5 inline-flex text-sm font-semibold text-emerald-700 underline underline-offset-2">Abonelik ayrıntıları ve dönem geçmişi</a>
            @endif
        </section>
    </div>
@endsection
