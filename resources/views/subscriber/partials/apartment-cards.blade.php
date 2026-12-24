@php
    $paidFeatureKeys = \App\Support\FeatureCatalog::paidFeatures()->pluck('key');
    $shortBenefits = collect([
        'auto_dues' => 'Otomatik aidat oluşturma', 'expense_distribution' => 'Gider dağıtımı',
        'report_pdf' => 'PDF çıktıları', 'report_excel' => 'Excel çıktıları',
        'expense_plans' => 'Gider planlama', 'assessment_plans' => 'Taksitli borç planlama',
        'distribution_advanced' => 'Metrekare ve pay dağıtımı', 'documents' => 'Gider belgesi yükleme',
    ])->filter(fn ($label, $key) => $paidFeatureKeys->contains($key))->take(4);
@endphp
<div class="grid items-start gap-4 lg:grid-cols-2">
@foreach ($apartments->sortBy(fn ($apartment) => $apartment->isSetupCompleted()) as $apartment)
    @php
        $active = $apartment->commercial_active;
        $next = $apartment->commercial_next;
        $pending = ($apartment->commercial_pending ?? $apartment->commercial_card_pending)?->subscription;
        $ownPending = $pending && (int) $pending->user_id === (int) auth()->id();
        $record = $apartment->commercial_permanent;
        $allowed = app(\App\Support\ManagementCapacity::class)->allows(auth()->user(), $apartment);
        $trialAvailable = $apartment->can_purchase && ! app(\App\Support\ApartmentPlus::class)->hasUsed($apartment) && ! $active;
        $promoteTrial = $trialAvailable && $allowed;
        $canBuy = $apartment->can_purchase && ! $pending;
        $end = $apartment->commercial_coverage_end ?? $active?->expires_at;
        $step = $apartment->nextSetupStep();
        $isTrial = $active?->plan === \App\Models\SubscriptionItem::PLAN_TRIAL;
        $trialDays = $isTrial ? \App\Support\ApartmentPlus::daysUntilExpiry($active->expires_at) : null;
        $trialEndingSoon = $trialDays !== null && $trialDays <= \App\Support\ApartmentPlus::EXPIRY_WARNING_DAYS;
    @endphp
    <article data-apartment-card="{{ $apartment->id }}" @class([
        'min-w-0 overflow-hidden rounded-2xl border bg-white p-4 shadow-sm sm:p-5',
        'border-red-400' => ! $allowed,
        'border-orange-300' => $allowed && $trialEndingSoon,
        'border-slate-200' => $allowed && ! $trialEndingSoon,
    ])>
        <header class="flex items-center gap-3 border-b border-slate-200 pb-4">
            <div @class([
                'flex h-12 w-12 shrink-0 items-center justify-center rounded-xl',
                'bg-orange-50 text-orange-700' => $trialEndingSoon,
                'bg-red-100 text-red-700' => ! $allowed,
                'bg-emerald-50 text-emerald-700' => $allowed && ! $trialEndingSoon,
            ])>
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V4h9v17m0-10h5v10M8 8h3m-3 4h3m-3 4h3"/></svg>
            </div>
            <div class="min-w-0 flex-1"><h3 class="break-words text-base font-bold text-slate-950 sm:text-lg">{{ $apartment->name }}</h3><p class="mt-1 text-xs text-slate-500">{{ $apartment->unit_count }} daire · Apartman kodu: <span class="font-mono">{{ $apartment->code }}</span></p></div>
            <span @class([
                'shrink-0 rounded-full px-2 py-1 text-xs font-semibold',
                'bg-red-100 text-red-800' => ! $allowed,
                'bg-orange-100 text-orange-900' => $allowed && $trialEndingSoon,
                'bg-emerald-100 text-emerald-800' => $allowed && ! $trialEndingSoon,
            ])>{{ ! $allowed ? 'Kısıtlı' : ($step ? 'Kurulum' : 'Aktif') }}</span>
        </header>

        <div class="flex flex-wrap items-start justify-between gap-3 py-4">
            <div class="min-w-0">
                <p class="text-xs text-slate-500">Mevcut abonelik</p>
                <p class="mt-1 text-sm font-bold text-slate-950">{{ $active || ! $allowed ? 'AidatCep Apartman Plus' : 'AidatCep Temel' }}</p>
                @if ($isTrial)
                    <p @class([
                        'mt-2 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-bold ring-1 ring-inset',
                        'bg-orange-100 text-orange-900 ring-orange-200' => $trialEndingSoon,
                        'bg-emerald-100 text-emerald-900 ring-emerald-200' => ! $trialEndingSoon,
                    ])>
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3Z"/></svg>
                        {{ $trialEndingSoon ? ($trialDays === 0 ? 'Plus deneme bugün bitiyor' : 'Plus denemenin bitmesine '.$trialDays.' gün kaldı') : $active->usageLabel() }}
                    </p>
                @elseif (! $allowed)
                    <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-red-100 px-3 py-1 text-sm font-bold text-red-900 ring-1 ring-inset ring-red-200">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg>
                        Yönetim erişimi kısıtlı
                    </p>
                @else
                    <p class="mt-1 text-xs {{ $active ? 'font-semibold text-emerald-800' : 'text-slate-500' }}">{{ $active?->usageLabel() ?? 'Süresiz ücretsiz kullanım' }}</p>
                @endif
            </div>
            @if ($record)
                <p class="font-mono text-xs text-slate-500">{{ $record->subscription_no }}</p>
            @endif
        </div>
        @if ($active)
            <dl class="mb-4 grid gap-2 text-xs text-slate-600 sm:grid-cols-2">
                <div><dt>Mevcut dönem</dt><dd class="mt-1 font-medium text-slate-800">{{ $active->started_at?->format('d.m.Y') }} – {{ $active->expires_at?->format('d.m.Y') ?? 'Süresiz' }}</dd></div>
                <div>
                    <dt>{{ $isTrial ? 'Deneme bitişi' : 'Plus kullanım bitişi' }}</dt>
                    <dd class="mt-1 font-semibold text-slate-800">{{ ($isTrial ? $active->expires_at : $end)?->format('d.m.Y') ?? 'Süresiz' }}</dd>
                </div>
            </dl>
            @if ($isTrial && ! $next)
                <p class="mb-4 rounded-lg p-3 text-sm leading-relaxed {{ $trialEndingSoon ? 'bg-orange-50 text-orange-950' : 'bg-emerald-50 text-emerald-950' }}">
                    @if ($apartmentCount === 1)
                        Abonelik başlatmazsanız deneme bittiğinde apartmanınız ücretsiz Temel kullanıma geçer. Apartmanınızı yönetmeye devam edebilirsiniz.
                    @else
                        Deneme bittiğinde apartmanınızı yönetmeye devam etmek için Plus aboneliği başlatmalısınız.
                    @endif
                    Otomatik ücretlendirme yapılmaz.
                </p>
            @endif
            @if ($next)<p class="mb-4 text-xs text-slate-500">Sonraki ödenmiş dönem: {{ $next->started_at?->format('d.m.Y') }} – {{ $next->expires_at?->format('d.m.Y') }}. Satın alma mevcut kullanımın sonuna eklenir.</p>@endif
        @elseif (! $allowed)
            <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-red-950">
                <p class="text-sm font-bold">Plus kullanım süresi sona erdi</p>
                @if ($canBuy)
                    <p class="mt-1 text-sm">Apartmanınızı yeniden yönetmek için aylık veya yıllık Plus aboneliği başlatmalısınız. Yönetim erişimi ödeme onaylandığında yeniden açılır.</p>
                @elseif ($pending)
                    <p class="mt-1 text-sm">Yönetim erişimi, bekleyen abonelik siparişinin ödemesi onaylandığında yeniden açılır.</p>
                @endif
            </div>
            <p class="mb-4 mt-2 text-xs leading-relaxed text-slate-600">Apartman ve mali kayıtlarınız korunur. Yönetim devri, Plus yeniden etkinleştiğinde yapılabilir.</p>
        @elseif ($apartmentCount === 1 && $apartment->commercial_expired)
            <div class="mb-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-700">
                <p class="font-bold text-slate-950">Ücretsiz Temel kullanıma geçtiniz</p>
                <p class="mt-1">Plus kullanım süresi sona erdi. Apartmanınızı ücretsiz yönetmeye devam edebilirsiniz. Plus özelliklerini yeniden kullanmak isterseniz abonelik başlatabilirsiniz.</p>
            </div>
        @endif
        <div class="flex flex-wrap gap-2">
            @if ($allowed)
                <form method="POST" action="{{ route('subscriber.apartment.update') }}" class="min-w-0 flex-1 basis-40">
                    @csrf<input type="hidden" name="apartment_id" value="{{ $apartment->id }}">
                    <button class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-zinc-700 px-4 py-3 text-sm font-bold text-white hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                        {{ $step ? 'Kuruluma Devam Et' : 'Apartmanı Yönet' }}
                    </button>
                </form>
            @endif
            <a href="{{ route('subscriber.apartments.show', $apartment) }}" class="inline-flex min-h-12 items-center justify-center rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-800 hover:bg-slate-50">Apartman detayları</a>
        </div>
        @if ($pending)
            <div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
                <p>{{ $pending->hasPaymentProof() ? 'Onay bekleniyor' : 'Ödeme işlemi bekleniyor' }}</p>
                @if ($ownPending)<a class="mt-1 inline-block font-semibold underline" href="{{ route($pending->payment_method === 'kredi_kartı' ? 'subscriber.subscriptions.card-result' : 'subscriber.subscriptions.receipt', $pending) }}">Sipariş ve ödeme durumu</a>@endif
            </div>
        @endif

        @if ($promoteTrial)
            <section class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50/80 p-4" aria-labelledby="plus-promotion-{{ $apartment->id }}">
                <h4 id="plus-promotion-{{ $apartment->id }}" class="flex items-center gap-2 text-base font-bold text-emerald-800">
                    @include('partials.apartment-plus-icon')
                    AidatCep Apartman Plus
                </h4>
                <p class="mt-2 text-sm leading-relaxed text-emerald-950">Apartman yönetiminizi gelişmiş özelliklerle kolaylaştırın.</p>
                <ul class="mt-4 grid gap-x-4 gap-y-2 text-xs text-emerald-950 sm:grid-cols-2">
                    @foreach ($shortBenefits as $benefit)<li class="flex items-start gap-2"><span class="font-bold text-emerald-700" aria-hidden="true">✓</span>{{ $benefit }}</li>@endforeach
                </ul>
                @include('subscriber.partials.apartment-plus-prices', ['priceClass' => 'mt-5 border-t border-emerald-200 pt-4'])
                <button type="button" data-trial-open="plus-trial-{{ $apartment->id }}" aria-haspopup="dialog" aria-controls="plus-trial-{{ $apartment->id }}" class="mt-4 min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">1 Ay Ücretsiz Dene</button>
                @if ($canBuy)<a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]) }}" class="mt-2 block rounded-lg px-3 py-2 text-center text-sm font-semibold text-emerald-800 hover:bg-emerald-100">Doğrudan Plus Satın Al</a>@endif
                <p class="mt-2 text-center text-xs leading-relaxed text-slate-500">Ödeme yapmadan deneyin. Satın alma zorunluluğu yoktur.</p>
            </section>
            @include('subscriber.partials.plus-trial-dialog')
        @elseif ($canBuy)
            @include('subscriber.partials.apartment-plus-prices', ['priceClass' => 'mt-4 border-t border-slate-100 pt-4'])
            <a href="{{ route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]) }}" class="mt-4 inline-flex rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">{{ $active ? 'Aboneliği Uzat' : ($apartment->commercial_expired ? 'Aboneliği Yeniden Başlat' : 'Plus Satın Al') }}</a>
        @endif
    </article>
@endforeach
</div>
