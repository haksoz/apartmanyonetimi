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
            'Kayıt durumu' => $apartment->is_active ? 'Aktif' : 'Pasif',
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

    <header class="mb-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0">
                <h1 class="break-words text-xl font-bold text-slate-950 sm:text-2xl">{{ $apartment->name }}</h1>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-slate-600">
                    <span>{{ $apartment->unit_count }} daire{{ $place !== '' ? ' · '.$place : '' }}</span>
                    @if ($apartment->code)
                        <span class="rounded-md bg-slate-100 px-2.5 py-1 text-xs text-slate-600">
                            Apartman kodu <strong class="ml-1 font-mono text-sm text-slate-900">{{ $apartment->code }}</strong>
                        </span>
                    @endif
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('subscriber.dashboard') }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7 7-7m-7 7h18"/></svg>
                    Abone paneline dön
                </a>
                @if ($canManage)
                    <form method="POST" action="{{ route('subscriber.apartment.update') }}">
                        @csrf
                        <input type="hidden" name="apartment_id" value="{{ $apartment->id }}">
                        <button type="submit" class="rounded-xl bg-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-zinc-800">{{ $nextStep ? 'Kuruluma Devam Et' : 'Apartmanı Yönet' }}</button>
                    </form>
                    <a href="{{ route('subscriber.apartments.edit', $apartment) }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Bilgileri Düzenle</a>
                @endif
            </div>
        </div>
        @if ($nextStep)
            @include('subscriber.partials.apartment-setup-status')
        @endif
    </header>

    <div class="grid items-start gap-5 xl:grid-cols-5">
        <section class="min-w-0 overflow-hidden rounded-2xl bg-white shadow-sm xl:col-span-3" aria-labelledby="apartment-details-title">
            <h2 id="apartment-details-title" class="border-b border-slate-100 px-4 py-4 text-lg font-bold text-slate-950 md:px-6">Apartman bilgileri</h2>
            <dl class="divide-y divide-slate-100 px-4 text-sm md:px-6">
                @if ($apartment->address)
                    <div class="grid gap-1 py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] sm:gap-4">
                        <dt class="text-slate-500">Adres</dt>
                        <dd class="break-words font-semibold text-slate-900 sm:text-right">{{ $apartment->address }}</dd>
                    </div>
                @endif
                @foreach ($rows as $label => $value)
                    @if (filled($value))
                        <div class="flex items-baseline justify-between gap-4 py-3">
                            <dt class="text-slate-500">{{ $label }}</dt>
                            <dd class="min-w-0 break-words text-right font-semibold text-slate-900">{{ $value }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </section>

        <section class="min-w-0 overflow-hidden rounded-2xl bg-white shadow-sm xl:col-span-2" aria-labelledby="apartment-usage-title">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-slate-100 px-4 py-4 md:px-6">
                <h2 id="apartment-usage-title" class="text-lg font-bold text-slate-950">Abonelik ve kullanım</h2>
                <span @class([
                    'rounded-full px-2.5 py-1 text-xs font-semibold',
                    'bg-emerald-50 text-emerald-800' => (bool) $active,
                    'bg-slate-100 text-slate-700' => ! $active,
                ])>{{ $active || ! $managementAllowed ? \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_APARTMENT] : \App\Models\UserSubscription::BASIC_LABEL }}</span>
            </div>

            <div class="flow-root px-4 md:px-6">
                @if ($pendingOrder || (! $active && $expired))
                    <div class="mt-4 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-950">
                        @if ($pendingOrder && ! $ownPending)
                            <p class="font-semibold">Bu apartman için bir abonelik işlemi bekliyor.</p>
                        @elseif ($pendingOrder)
                            <p class="font-semibold">{{ $ownPending && $pendingOrder->hasPaymentProof() ? 'Ödeme onayı bekleniyor' : 'Ödeme bekleniyor' }}</p>
                            <p class="mt-1">
                                {{ $pendingOrder->order_number ?: 'Sipariş' }}
                                · {{ $pendingOrder->period === 'yearly' ? 'Yıllık' : 'Aylık' }}
                                · {{ number_format((float) $pendingOrder->price, 2, ',', '.') }} ₺
                            </p>
                            <a href="{{ route('subscriber.subscriptions.receipt', $pendingOrder) }}" class="mt-1 inline-block font-semibold underline">Sipariş Detayları</a>
                        @else
                            <p>Plus kullanım süresi sona erdi.</p>
                        @endif
                    </div>
                @endif

                @if (collect($usageRows)->contains(fn ($value) => filled($value)))
                    <dl class="divide-y divide-slate-100 text-sm">
                        @foreach ($usageRows as $label => $value)
                            @if (filled($value))
                                <div class="flex items-baseline justify-between gap-4 py-3">
                                    <dt class="text-slate-500">{{ $label }}</dt>
                                    <dd class="min-w-0 break-words text-right font-semibold text-slate-900">{{ $value }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                @endif

                @if (! $managementAllowed)
                    <p class="mb-4 mt-2 rounded-lg bg-amber-50 p-3 text-sm leading-relaxed text-amber-950">Bu apartmanın yönetim erişimi kısıtlıdır. Apartman ve mali kayıtlarınız ile malik ve kiracı erişimleri korunur.</p>
                @endif

            </div>
        </section>
    </div>

    @if ($apartment->can_purchase || auth()->user()->isAdmin())
        <section class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm" aria-labelledby="apartment-periods-title">
            <h2 id="apartment-periods-title" class="border-b border-slate-100 px-4 py-4 text-lg font-bold text-slate-950 md:px-6">Plus dönem geçmişi</h2>
            <ul class="divide-y divide-slate-100 px-4 text-sm md:px-6">
                @forelse ($apartment->commercial_periods as $period)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3">
                        <div>
                            <p class="font-semibold text-slate-950">{{ $period->usageLabel() }}</p>
                            <p class="mt-1 text-slate-600">{{ $period->started_at?->format('d.m.Y') }} – {{ $period->expires_at?->format('d.m.Y') ?? 'Süresiz' }}</p>
                        </div>
                        @if ($period->started_at?->isFuture())
                            <span class="font-semibold text-slate-600">Yaklaşan dönem</span>
                        @elseif ($period->isCovering())
                            <span class="font-semibold text-emerald-700">Mevcut dönem</span>
                        @else
                            <span class="font-semibold text-slate-500">Sona erdi</span>
                        @endif
                    </li>
                @empty
                    <li class="py-4 text-slate-600">Henüz Plus kullanım dönemi bulunmuyor.</li>
                @endforelse
            </ul>
        </section>
    @endif
@endsection
