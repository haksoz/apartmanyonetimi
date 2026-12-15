<div class="grid items-start gap-4 lg:grid-cols-2">
    @foreach ($apartments->sortBy(fn ($apartment) => $apartment->isSetupCompleted()) as $apartment)
        @php
            $nextStep = $apartment->nextSetupStep();
            $place = collect([$apartment->district, $apartment->province])->filter()->implode(' / ');
            if ($place === '' && $apartment->address) {
                $place = \Illuminate\Support\Str::limit($apartment->address, 48);
            }
            $active = $apartment->commercial_active;
            $pending = $apartment->commercial_pending;
            $cardPending = $apartment->commercial_card_pending;
            $nextPeriod = $apartment->commercial_next;
            $permanent = ($active ?? $nextPeriod ?? $expired ?? $pending ?? $cardPending)?->apartmentSubscription ?? $apartment->commercial_permanent;
            $expired = $apartment->commercial_expired;
            $paidUntil = $apartment->commercial_coverage_end ?? $active?->expires_at;
            $ownActive = $active && (int) $active->subscription->user_id === (int) auth()->id();
            $ownPending = $pending && (int) $pending->subscription->user_id === (int) auth()->id();
            $daysLeft = $paidUntil ? (int) now()->startOfDay()->diffInDays($paidUntil->copy()->startOfDay()) : null;
            $renewSoon = $ownActive && $daysLeft !== null && $daysLeft <= 7;
            $monthly = $apartment->monthly_quote;
            $yearly = $apartment->yearly_quote;
            $needsQuote = ($monthly['requires_quote'] ?? false) && ! $active;
            $canRenew = $apartment->can_purchase && ! $pending && ! $cardPending;
        @endphp
        <article data-apartment-card="{{ $apartment->id }}" @class([
            'min-w-0 rounded-2xl border bg-white p-4 shadow-sm sm:p-5',
            'border-amber-300' => $nextStep || $renewSoon,
            'border-slate-200' => ! $nextStep && ! $renewSoon,
        ])>
            <header class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <h3 class="break-words text-lg font-bold text-slate-950">{{ $apartment->name }}</h3>
                    <p class="mt-1 text-sm text-slate-600">{{ $apartment->unit_count }} daire{{ $place !== '' ? ' · '.$place : '' }}</p>
                </div>
                @if ($apartment->code)
                    <p class="rounded-md bg-slate-100 px-2.5 py-1 text-xs text-slate-600">Apartman kodu <strong class="ml-1 font-mono text-slate-900">{{ $apartment->code }}</strong></p>
                @endif
            </header>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                @if ($active)
                    <p class="text-sm font-bold text-slate-950">{{ \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_APARTMENT] }}</p>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-600" aria-hidden="true"></span>
                        Aktif
                    </span>
                @else
                    <p class="text-sm font-bold text-slate-950">{{ \App\Models\UserSubscription::BASIC_LABEL }}</p>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                        <span class="h-1.5 w-1.5 rounded-full bg-slate-500" aria-hidden="true"></span>
                        Ücretsiz kullanım · Süre sınırı yok
                    </span>
                @endif
            </div>
            @if ($permanent)
                <a href="{{ route('subscriber.subscriptions.detail', $permanent) }}" class="mt-2 inline-block font-mono text-xs font-semibold text-emerald-700 underline">{{ $permanent->subscription_no }} · Abonelik ayrıntıları</a>
            @elseif ($apartment->subscription_no)
                <p class="mt-2 font-mono text-xs text-slate-500">{{ $apartment->subscription_no }}</p>
            @endif
            @if ($nextStep)
                @include('subscriber.partials.apartment-setup-status')
            @elseif ($active)
                <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 border-t border-slate-100 pt-3 text-sm">
                    <div><dt class="text-xs text-slate-500">Abonelik dönemi</dt><dd class="font-semibold text-slate-900">{{ $active->subscription->period === 'yearly' ? 'Yıllık' : 'Aylık' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Mevcut dönem bitişi</dt><dd class="font-semibold text-slate-900">{{ $active->expires_at?->format('d.m.Y') ?? 'Süresiz' }}</dd></div>
                </dl>
                @if ($nextPeriod)
                    <p class="mt-2 text-xs text-slate-600">Sonraki ödenmiş dönem: {{ $nextPeriod->started_at?->format('d.m.Y') }} – {{ $nextPeriod->expires_at?->format('d.m.Y') }}. Toplam ücretli kullanım bitişi: {{ $paidUntil?->format('d.m.Y') }}.</p>
                @endif
                @if (! $ownActive)
                    <p class="mt-2 text-xs text-slate-500">Bu hizmet {{ $apartment->name }} için {{ $active->subscription->user?->name }} tarafından satın alınmıştır.</p>
                @endif
                @if ($renewSoon && ! $pending)
                    <div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
                        <p class="font-semibold">{{ $daysLeft < 1 ? 'Aboneliğinizin süresi bugün doluyor.' : 'Aboneliğinizin bitmesine '.$daysLeft.' gün kaldı.' }}</p>
                        <p class="mt-1">Ücretli özellikleri kesintisiz kullanmaya devam etmek için abonelik sürenizi uzatabilirsiniz.</p>
                    </div>
                @endif
                @if ($canRenew && $paidUntil)
                    <p class="mt-2 text-xs text-slate-500">Yeni dönem mevcut abonelik bitişiniz olan {{ $paidUntil->format('d.m.Y') }} tarihinden itibaren, ödeme onayıyla başlar.</p>
                @endif
            @elseif ($expired)
                <div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
                    <p class="font-semibold">Ücretli aboneliğiniz sona erdi.</p>
                    <p class="mt-1">AidatCep'i ücretsiz kullanmaya devam edebilirsiniz. Ücretli özelliklerden yeniden yararlanmak için aboneliğinizi başlatabilirsiniz.</p>
                </div>
            @endif
            @if ($cardPending)
                <div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
                    <p class="font-semibold">Kartla ödeme işleminiz var</p>
                    <a href="{{ route('subscriber.subscriptions.card-result', $cardPending->subscription) }}" class="mt-1 inline-block font-semibold underline">Ödeme durumunu görüntüle</a>
                </div>
            @endif
            @if ($pending)
                <div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
                    @if ($ownPending)
                        <p>{{ $pending->subscription->hasPaymentProof() ? 'Ödeme bilgileriniz alındı. Onay bekleniyor.' : 'Ücretli kullanım siparişiniz için ödeme bekleniyor.' }}</p>
                        <a href="{{ route('subscriber.subscriptions.receipt', $pending->subscription) }}" class="mt-1 inline-block font-semibold underline">Sipariş Detayları</a>
                    @else
                        <p>{{ $pending->subscription->user?->name }} tarafından açılan siparişin ödemesi bekleniyor.</p>
                    @endif
                </div>
            @endif
            <div class="mt-3 flex flex-wrap items-center gap-2">
                @if (! app(\App\Support\ManagementCapacity::class)->allows(auth()->user(), $apartment))
                    <p class="text-sm font-semibold text-amber-800">Yönetim erişimi kapasite nedeniyle kısıtlı.</p>
                @else
                <form method="POST" action="{{ route('subscriber.apartment.update') }}">
                    @csrf
                    <input type="hidden" name="apartment_id" value="{{ $apartment->id }}">
                    <button type="submit" class="rounded-lg bg-slate-950 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">{{ $nextStep ? 'Kuruluma Devam Et' : 'Apartmanı Yönet' }}</button>
                </form>
                @if ($showDetails ?? false)
                    <a href="{{ route('subscriber.apartments.show', $apartment) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Ayrıntılar</a>
                @endif
                @endif
                @if (! $nextStep && $active && $canRenew)
                    <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]) }}" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Aboneliği Uzat</a>
                @endif
            </div>
            @if (! $nextStep && ! $active && ! $pending && ! $cardPending && $apartment->can_purchase)
                <section class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3">
                    <h4 class="text-sm font-semibold text-emerald-950">{{ \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_APARTMENT] }}</h4>
                    @include('partials.paid-usage-benefits', ['benefitsClass' => 'mt-2 grid list-disc gap-x-4 gap-y-1 pl-4 text-xs leading-relaxed text-emerald-900 sm:grid-cols-2'])
                    @if ($needsQuote)
                        <a href="mailto:info@aidatcep.com" class="mt-3 inline-flex text-sm font-semibold text-emerald-800 underline">Fiyat bilgisi için iletişime geçin</a>
                    @else
                        <div class="mt-3 grid grid-cols-2 gap-2 text-sm">
                            @foreach (['monthly' => ['Aylık', $monthly], 'yearly' => ['Yıllık', $yearly]] as $period => [$label, $quote])
                                @if (isset($quote['amount']))
                                    <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id, 'period' => $period]) }}" class="min-w-0 rounded-lg border border-emerald-200 bg-white px-3 py-2 hover:border-emerald-700">
                                        <span class="block font-semibold text-slate-950">{{ number_format($quote['amount'], 2, ',', '.') }} ₺</span>
                                        <span class="block text-xs text-emerald-800">{{ $label }} {{ $expired ? 'yenile' : 'satın al' }}</span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                        <p class="mt-2 text-xs text-emerald-900">Fiyatlara KDV dahildir.</p>
                        <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]) }}" class="mt-2 inline-flex text-sm font-semibold text-emerald-800 underline">{{ $expired ? 'Aboneliği Yeniden Başlat' : 'Abonelik seçeneklerini incele' }}</a>
                    @endif
                </section>
            @endif
        </article>
    @endforeach
</div>
