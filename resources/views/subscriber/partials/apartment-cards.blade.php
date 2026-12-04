<div class="grid items-start gap-4 md:grid-cols-2">
    @foreach ($apartments->sortBy(fn ($apartment) => $apartment->isSetupCompleted()) as $apartment)
        @php
            $nextStep = $apartment->nextSetupStep();
            $place = collect([$apartment->district, $apartment->province])->filter()->implode(' / ');

            if ($place === '' && $apartment->address) {
                $place = \Illuminate\Support\Str::limit($apartment->address, 48);
            }

            $active = $apartment->commercial_active;
            $pending = $apartment->commercial_pending;
            $expired = $apartment->commercial_expired;
            $paidUntil = $apartment->commercial_coverage_end ?? $active?->expires_at;
            $ownActive = $active && (int) $active->subscription->user_id === (int) auth()->id();
            $ownPending = $pending && (int) $pending->subscription->user_id === (int) auth()->id();
            $renewSoon = $ownActive && $paidUntil && $paidUntil->copy()->startOfDay()->lessThanOrEqualTo(now()->startOfDay()->addDays(7));
            $daysLeft = $renewSoon ? (int) now()->startOfDay()->diffInDays($paidUntil->copy()->startOfDay()) : null;
            $monthly = $apartment->monthly_quote;
            $yearly = $apartment->yearly_quote;
            $needsQuote = ($monthly['requires_quote'] ?? false) && ! $active;
            $canRenew = $apartment->can_purchase && ! $pending;
        @endphp

        <article @class([
            'min-w-0 rounded-2xl border bg-white p-4 shadow-sm sm:p-5',
            'border-amber-300' => $nextStep,
            'border-slate-200' => ! $nextStep,
        ])>
            <header class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                <div class="min-w-0">
                    <h2 class="break-words text-lg font-bold text-slate-950">{{ $apartment->name }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $apartment->unit_count }} daire{{ $place !== '' ? ' · '.$place : '' }}</p>
                </div>
                @if ($apartment->code)
                    <p class="rounded-md bg-slate-100 px-2.5 py-1 text-xs text-slate-600">
                        Apartman kodu <strong class="ml-1 font-mono text-sm text-slate-900">{{ $apartment->code }}</strong>
                    </p>
                @endif
            </header>

            @if ($nextStep)
                @include('subscriber.partials.apartment-setup-status')
            @else
                <div class="mt-4 border-t border-slate-100 pt-3 text-sm text-slate-600">
                    <p>
                        <span class="font-semibold {{ $active ? 'text-emerald-800' : 'text-slate-700' }}">{{ $active ? 'Ücretli kullanım' : 'Ücretsiz temel kullanım' }}</span>
                        @if ($active && $paidUntil)
                            <span> · {{ $paidUntil->format('d.m.Y') }} tarihine kadar</span>
                        @endif
                    </p>
                    @if ($active && ! $ownActive)
                        <p class="mt-1">Bu hizmet {{ $apartment->name }} için {{ $active->subscription->user?->name }} tarafından satın alınmıştır.</p>
                    @endif
                    @if ($pending || $renewSoon || (! $active && $expired))
                        <div class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-950">
                            @if ($ownPending)
                                <p>{{ $pending->subscription->hasPaymentProof() ? 'Ödeme bilgileriniz alındı. Onay bekleniyor.' : 'Ücretli kullanım siparişiniz için ödeme bekleniyor.' }}</p>
                                <a href="{{ route('subscriber.subscriptions.receipt', $pending->subscription) }}" class="mt-1 inline-block font-semibold underline">Sipariş Detayları</a>
                            @elseif ($pending)
                                <p>{{ $pending->subscription->user?->name }} tarafından açılan siparişin ödemesi bekleniyor.</p>
                            @elseif ($renewSoon)
                                <p>{{ $daysLeft < 1 ? 'Paketinizin süresi bugün doluyor.' : 'Paketinizin bitmesine '.$daysLeft.' gün kaldı.' }}</p>
                            @elseif (! $active && $expired)
                                <p>Ücretli kullanım süreniz sona erdi.</p>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('subscriber.apartment.update') }}">
                    @csrf
                    <input type="hidden" name="apartment_id" value="{{ $apartment->id }}">
                    <button type="submit" class="rounded-lg bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">{{ $nextStep ? 'Kuruluma Devam Et' : 'Apartmanı Yönet' }}</button>
                </form>
                @if ($showDetails ?? false)
                    <a href="{{ route('subscriber.apartments.show', $apartment) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Ayrıntılar</a>
                @endif
                @if (! $nextStep && $canRenew && $renewSoon)
                    <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]) }}" class="rounded-lg border border-amber-300 px-4 py-2.5 text-sm font-semibold text-amber-950 hover:bg-amber-50">Yenile</a>
                @endif
            </div>

            @if (! $nextStep && ! $active && ! $pending && $apartment->can_purchase)
                <section class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 sm:p-4">
                    <h3 class="text-sm font-semibold text-emerald-950">{{ $expired ? 'Ücretli kullanımı yenileyin' : 'Ücretli kullanıma geçin' }}</h3>
                    @include('partials.paid-usage-benefits', ['benefitsClass' => 'mt-2 grid list-disc gap-x-4 gap-y-1 pl-4 text-xs leading-relaxed text-emerald-900 sm:grid-cols-2'])
                    @if ($needsQuote)
                        <a href="mailto:info@aidatcep.com" class="mt-3 inline-flex text-sm font-semibold text-emerald-800 underline">Fiyat bilgisi için iletişime geçin</a>
                    @else
                        <p class="mt-3 text-xs text-emerald-900">Fiyatlara KDV dahildir.</p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach (['monthly' => ['Aylık', $monthly], 'yearly' => ['Yıllık', $yearly]] as $period => [$label, $quote])
                                @if (isset($quote['amount']))
                                    <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id, 'period' => $period]) }}" class="min-w-0 rounded-lg border border-emerald-200 bg-white px-3 py-2.5 hover:border-emerald-700 hover:bg-emerald-100">
                                        <span class="block text-sm font-semibold text-slate-950">{{ number_format($quote['amount'], 2, ',', '.') }} ₺</span>
                                        <span class="mt-0.5 block text-xs font-semibold text-emerald-800">{{ $label }} {{ $expired ? 'yenile' : 'satın al' }}</span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif
        </article>
    @endforeach
</div>
