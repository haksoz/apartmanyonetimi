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
        $isTrial = $active?->plan === \App\Models\SubscriptionItem::PLAN_TRIAL;
        $trialDays = $isTrial ? \App\Support\ApartmentPlus::daysUntilExpiry($active->expires_at) : null;
        $trialEndingSoon = $trialDays !== null && $trialDays <= \App\Support\ApartmentPlus::EXPIRY_WARNING_DAYS;
        $canBuy = $apartment->can_purchase && ! $pendingOrder;
        $place = collect([$apartment->district, $apartment->province])->filter()->implode(' / ');
        $fullAddress = collect([$apartment->address, $place])->filter(fn ($part) => filled($part))->implode(', ');
        $rows = [
            'Daire sayısı' => $apartment->unit_count,
            'Apartman kodu' => $apartment->code,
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
            ($isTrial ? 'Deneme bitişi' : 'Plus kullanım bitişi') => $active ? ($active->expires_at?->format('d.m.Y') ?? 'Süresiz') : null,
            'Sonraki ödenmiş dönem başlangıcı' => $apartment->commercial_next?->started_at?->format('d.m.Y'),
            'Toplam kullanım bitişi' => $active && $paidUntil?->gt($active->expires_at) ? $paidUntil->format('d.m.Y') : null,
            'Son kullanım bitişi' => $active ? null : $expired?->expires_at?->format('d.m.Y'),
        ];
    @endphp

    <header class="mb-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0">
                <h1 class="break-words text-xl font-bold text-slate-950 sm:text-2xl">{{ $apartment->name }}</h1>
            </div>
            <div class="flex w-full gap-2 sm:w-auto">
                <a href="{{ route('subscriber.dashboard') }}" class="inline-flex min-h-11 min-w-0 flex-1 items-center justify-center rounded-xl border border-slate-300 px-2 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50 sm:flex-none sm:px-4">Abone Paneli</a>
                @if ($canManage)
                    <form method="POST" action="{{ route('subscriber.apartment.update') }}" class="flex min-w-0 flex-1 sm:flex-none">
                        @csrf
                        <input type="hidden" name="apartment_id" value="{{ $apartment->id }}">
                        <button type="submit" class="min-h-11 w-full rounded-xl bg-zinc-700 px-2 py-2 text-sm font-semibold text-white hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700 sm:px-4">{{ $nextStep ? 'Kuruluma Devam Et' : 'Apartmanı Yönet' }}</button>
                    </form>
                @endif
            </div>
        </div>
        @if ($nextStep)
            @include('subscriber.partials.apartment-setup-status')
        @endif
    </header>

    <div class="grid gap-5 xl:grid-cols-2">
        <section class="flex min-w-0 flex-col overflow-hidden rounded-2xl bg-white shadow-sm" aria-labelledby="apartment-usage-title">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-slate-100 px-4 py-4 md:px-6">
                <h2 id="apartment-usage-title" class="text-lg font-bold text-slate-950">Abonelik ve kullanım</h2>
                <span @class([
                    'rounded-full px-2.5 py-1 text-xs font-semibold',
                    'bg-emerald-50 text-emerald-800' => (bool) $active,
                    'bg-slate-100 text-slate-700' => ! $active,
                ])>{{ $active || ! $managementAllowed ? \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_APARTMENT] : \App\Models\UserSubscription::BASIC_LABEL }}</span>
            </div>

            <div class="flow-root px-4 md:px-6">
                @if ($isTrial)
                    <div class="mt-4 rounded-lg p-3 text-sm {{ $trialEndingSoon ? 'bg-orange-50 text-orange-950' : 'bg-emerald-50 text-emerald-950' }}">
                        <p class="font-bold">{{ $trialEndingSoon ? ($trialDays === 0 ? 'Plus deneme bugün bitiyor' : 'Plus denemenin bitmesine '.$trialDays.' gün kaldı') : 'Ücretsiz Plus denemesi aktif' }}</p>
                        @if ($apartment->commercial_next)
                            <p class="mt-1">Satın aldığınız dönem, deneme bitince başlar.</p>
                        @elseif ($canBuy)
                            <p class="mt-1">Plus kullanımınızı aylık veya yıllık abonelikle uzatabilirsiniz. Yeni dönem deneme süreniz bitince başlar.</p>
                        @endif
                    </div>
                @endif

                @if ($pendingOrder)
                    <div class="mt-4 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-950">
                        @if ($pendingOrder && ! $ownPending)
                            <p class="font-semibold">Bu apartman için bir abonelik işlemi bekliyor.</p>
                        @else
                            <p class="font-semibold">{{ $pendingOrder->hasPaymentProof() ? 'Ödeme onayı bekleniyor' : 'Ödeme bekleniyor' }}</p>
                            <p class="mt-1">
                                {{ $pendingOrder->order_number ?: 'Sipariş' }}
                                · {{ $pendingOrder->period === 'yearly' ? 'Yıllık' : 'Aylık' }}
                                · {{ number_format((float) $pendingOrder->price, 2, ',', '.') }} ₺
                            </p>
                            <a href="{{ route($pendingOrder->payment_method === 'kredi_kartı' ? 'subscriber.subscriptions.card-result' : 'subscriber.subscriptions.receipt', $pendingOrder) }}" class="mt-1 inline-block font-semibold underline">Sipariş ve ödeme durumu</a>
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
                    <div class="mt-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-950">
                        <p class="font-bold">Plus kullanım süresi sona erdi</p>
                        <p class="mt-1">Plus aboneliğinin ödemesi onaylandığında yönetim erişimi yeniden açılır.</p>
                    </div>
                    <p class="mb-4 mt-2 text-xs leading-relaxed text-slate-600">Apartman ve mali kayıtlarınız ile malik ve kiracı erişimleri korunur.</p>
                @elseif (! $active && $expired)
                    <p class="mb-4 mt-2 rounded-lg bg-slate-50 p-3 text-sm text-slate-700">Plus kullanım süresi sona erdi. Apartmanınızı ücretsiz Temel kapsamında yönetmeye devam edebilirsiniz.</p>
                @endif
            </div>
            @if ($canBuy)
                <div class="border-t border-slate-100 px-4 py-4 md:px-6">
                    @include('subscriber.partials.apartment-plus-prices', ['priceClass' => ''])
                    <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]) }}" class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-700 sm:w-auto px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">
                        {{ $active ? 'Aboneliği uzat' : ($expired ? 'Aboneliği yeniden başlat' : 'Plus satın al') }}
                    </a>
                </div>
            @endif
            @if ($apartment->can_purchase)
                <div class="border-t border-slate-100 px-4 py-4 md:px-6">
                    <h3 class="text-sm font-bold text-slate-950">Apartman Plus özellikleri</h3>
                    @include('partials.paid-usage-benefits', ['benefitsClass' => 'mt-2 list-disc space-y-1 pl-4 text-sm text-slate-700'])
                </div>
            @endif
        </section>
        <section class="min-w-0 overflow-hidden xl:order-first rounded-2xl bg-white shadow-sm" aria-labelledby="apartment-details-title">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-4 md:px-6">
                <h2 id="apartment-details-title" class="text-lg font-bold text-slate-950">Apartman bilgileri</h2>
                @if ($canManage)
                    <button type="button" aria-haspopup="dialog" aria-controls="edit-apartment-dialog" onclick="document.getElementById('edit-apartment-dialog').showModal()" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 sm:w-auto">Bilgileri Düzenle</button>
                @endif
            </div>
            <dl class="divide-y divide-slate-100 px-4 text-sm md:px-6">
                @if ($fullAddress !== '')
                    <div class="grid gap-1 py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] sm:gap-4">
                        <dt class="text-slate-500">Adres</dt>
                        <dd class="break-words font-semibold text-slate-900 sm:text-right">{{ $fullAddress }}</dd>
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

    </div>

    @if ($canManage)
        @include('subscriber.apartments._edit-dialog')
    @endif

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
