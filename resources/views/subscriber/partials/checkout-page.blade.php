@php
    $multiApartment = $multiApartment ?? false;
    $serviceName = $multiApartment ? \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT] : $apartment->name;
    $legalProductFields = \App\Support\LegalPlaceholders::preview([
        'product_code' => $multiApartment ? \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT : \App\Models\UserSubscription::PRODUCT_APARTMENT,
        'apartment_name' => $serviceName, 'unit_count' => $apartment?->unit_count,
    ]);
    $paymentMethods = $multiApartment ? \App\Support\MultiApartmentManagement::paymentMethods(auth()->user())
        : app(\App\Support\CheckoutPaymentMethods::class)->forUser(auth()->user());
    $cardEnabled = in_array('kredi_kartı', $paymentMethods, true);
    $selectedMethod = in_array(old('payment_method'), $paymentMethods, true) ? old('payment_method') : ($paymentMethods[0] ?? null);
    $contactFieldsToComplete = \App\Support\Paytr\PayerContact::fieldsToComplete(auth()->user());
    $productName = \App\Models\UserSubscription::PRODUCT_LABELS[$multiApartment
        ? \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT
        : \App\Models\UserSubscription::PRODUCT_APARTMENT];
    $purchaseAction = $multiApartment ? $multiApartmentAction : $apartment->offer['action'];
    $selectedPeriod = old('period', request()->query('period')) === 'yearly' && isset($yearly['amount']) ? 'yearly' : 'monthly';
    $serviceStart = $coverageEnd
        ? $coverageEnd->format('d.m.Y').' tarihinden itibaren, ödeme onayıyla'
        : 'Ödeme onayından itibaren';
    $localStart = ($coverageEnd?->copy() ?? now())->timezone('Europe/Istanbul');
    $displayStart = $localStart->copy();
    if ($coverageEnd && $localStart->format('H:i:s') === '23:59:59') {
        $displayStart->addSecond();
    }
    $periodRanges = [
        'monthly' => $displayStart->format('d.m.Y').' – '.($multiApartment ? $localStart->copy()->addMonthNoOverflow() : $localStart->copy()->addMonth())->format('d.m.Y'),
        'yearly' => $displayStart->format('d.m.Y').' – '.($multiApartment ? $localStart->copy()->addYearNoOverflow() : $localStart->copy()->addYear())->format('d.m.Y'),
    ];
    $isTrial = $apartment?->offer['period']?->plan === \App\Models\SubscriptionItem::PLAN_TRIAL;
@endphp
<form novalidate method="POST" action="{{ route('subscriber.subscriptions.store') }}" onsubmit="return payStep(this.querySelector('[data-pay-modal]'), 'submit')">
    @csrf
    <input type="hidden" name="checkout_journey" value="{{ $checkoutJourney->uuid }}" data-journey-url="{{ route('subscriber.checkout-journeys.events', $checkoutJourney->uuid) }}">
    <input type="hidden" name="checkout_return" value="{{ $checkoutReturn }}">
    <input type="hidden" name="checkout_token" value="{{ old('checkout_token', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="quote_signature" value="{{ $quoteSignature }}">
    @if ($multiApartment)
        <input type="hidden" name="product_code" value="{{ \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT }}">
    @else
        <input type="hidden" name="apartment_ids[]" value="{{ $apartment->id }}">
    @endif

    <main id="{{ $payModalId }}" data-pay-modal data-timeout-seconds="{{ \App\Models\CheckoutJourney::FORM_TIMEOUT_SECONDS }}"
        data-timeout-deadline="{{ $checkoutJourney->last_seen_at->copy()->addSeconds(\App\Models\CheckoutJourney::FORM_TIMEOUT_SECONDS)->toIso8601String() }}"
        data-pay-step="{{ $payStep }}" data-checkout-close-url="{{ $checkoutCloseUrl }}"
        data-apartment-name="{{ $serviceName }}" data-unit-count="{{ $apartment?->unit_count }}"
        data-product-name="{{ $legalProductFields['product_name'] }}" data-service-scope="{{ $legalProductFields['service_scope'] }}" data-service-details="{{ $legalProductFields['service_details'] }}"
        data-price-monthly="{{ $monthly['amount'] ?? '' }}" data-price-yearly="{{ $yearly['amount'] ?? '' }}"
        data-period-range-monthly="{{ $periodRanges['monthly'] }}" data-period-range-yearly="{{ $periodRanges['yearly'] }}"
        class="mx-auto max-w-6xl px-4 py-6 sm:px-6 sm:py-8">
        <div data-pay-content>
            <header class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                        <img src="{{ asset('images/logo.png') }}" alt="" class="h-7 w-auto"> AidatCep
                    </div>
                    <h1 class="text-2xl font-bold text-slate-950 sm:text-3xl">{{ $productName }}</h1>
                </div>
                <button type="button" data-checkout-cancel onclick="return payStep(this, 'close')" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Satın Almayı İptal Et</button>
            </header>
            <p data-checkout-cancel-error role="alert" class="mb-4 text-sm text-red-700" hidden></p>
            <div class="grid items-start gap-4 lg:grid-cols-3 lg:gap-6">
                <div class="min-w-0 rounded-2xl border border-slate-200 bg-white lg:col-span-2">
                    @if ($errors->any())
                        <ul data-checkout-errors role="alert" class="shrink-0 list-inside list-disc px-5 py-2 text-sm text-red-600">@foreach ($errors->messages() as $field => $messages)@foreach ($messages as $message)<li data-checkout-error-field="{{ $field }}">{{ $message }}</li>@endforeach @endforeach</ul>
                    @endif
                    <div data-pay-panel="plan" @class([
                        'flex-col',
                        'flex' => $payStep === 'plan',
                        'hidden' => $payStep !== 'plan',
                    ]) @if ($payStep !== 'plan') hidden @endif>
                        <div class="p-4 sm:p-6">
                            @include('subscriber.partials.pay-steps', ['active' => 1])
                            <h2 class="text-lg font-bold text-slate-950">Abonelik Süresi</h2>
                            <p class="mt-1 text-sm font-semibold text-slate-800">{{ $multiApartment ? 'Tek hesapla toplam 5 apartmana kadar yönetim' : $apartment->name }}</p>
                            <p class="mt-2 text-sm text-slate-600">{{ match ($purchaseAction) {
                                'renew' => $isTrial ? 'Denemenizden sonra Plus kullanmaya devam etmek için aylık veya yıllık abonelik seçin.' : 'Aboneliğinizi uzatmak için aylık veya yıllık abonelik seçin.',
                                'restart' => 'Aboneliğinizi yeniden başlatmak için aylık veya yıllık abonelik seçin.',
                                default => 'Aboneliğinizi başlatmak için aylık veya yıllık abonelik seçin.',
                            } }}</p>
                            @if ($apartment?->offer['record'])
                                <p class="mt-2 font-mono text-xs text-slate-500">{{ $apartment->offer['record']->subscription_no }}</p>
                            @endif
                            @if ($apartment?->offer['period'])
                                <p class="mt-1 text-xs text-slate-500">{{ $isTrial ? 'Deneme dönemi' : 'Mevcut dönem' }}: {{ $apartment->offer['period']->started_at?->format('d.m.Y') }} – {{ $apartment->offer['period']->expires_at?->format('d.m.Y') ?? 'Süresiz' }}</p>
                            @elseif ($multiApartment && $coverageEnd)
                                <p class="mt-1 text-xs text-slate-500">Mevcut abonelik bitişi: {{ $coverageEnd->format('d.m.Y') }}</p>
                            @endif
                            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 text-sm text-slate-800 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                                    <input type="radio" name="period" value="monthly" class="mt-1" @checked($selectedPeriod === 'monthly')>
                                    <span>
                                        <span class="block font-semibold">Aylık abonelik</span>
                                        <span class="text-xs text-slate-600">1 ay kullanım</span>
                                        @if (isset($monthly['amount']))
                                            <span class="mt-0.5 block text-slate-500">{{ number_format($monthly['amount'], 2, ',', '.') }} ₺ (KDV dahil)</span>
                                        @endif
                                    </span>
                                </label>
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 text-sm text-slate-800 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                                    <input type="radio" name="period" value="yearly" class="mt-1" @checked($selectedPeriod === 'yearly') @disabled(! isset($yearly['amount']))>
                                    <span>
                                        <span class="block font-semibold">Yıllık abonelik</span>
                                        <span class="text-xs text-slate-600">12 ay kullanım</span>
                                        @if (isset($yearly['amount']))
                                            <span class="mt-0.5 block text-slate-500">{{ number_format($yearly['amount'], 2, ',', '.') }} ₺ (KDV dahil)</span>
                                        @else
                                            <span class="mt-0.5 block text-slate-500">Yıllık fiyat henüz tanımlanmadı.</span>
                                        @endif
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="flex shrink-0 justify-end gap-3 border-t border-slate-200 px-6 py-4">
                            <button type="button" data-pay-next="billing" onclick="return payStep(this, 'next')" class="rounded-xl bg-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700 px-4 py-2 text-sm font-semibold text-white hover:bg-zinc-800">Fatura Bilgilerine Geç</button>
                        </div>
                    </div>

                    <div data-pay-panel="billing" @class([
                        'flex-col',
                        'flex' => $payStep === 'billing',
                        'hidden' => $payStep !== 'billing',
                    ]) @if ($payStep !== 'billing') hidden @endif>
                        <div class="p-4 sm:p-6">
                            @include('subscriber.partials.pay-steps', ['active' => 2])
                            <h2 class="text-lg font-bold text-slate-950">Fatura Bilgileri</h2>
                            <p class="mt-1 text-sm text-slate-600">Faturanızın düzenleneceği kişi veya kuruma ait bilgileri seçin.</p>
                            @include('subscriber.partials.billing-profile-picker', [
                                'profiles' => $billingProfiles,
                                'selectedId' => $billingMode === 'new' ? null : $selectedBillingProfileId,
                                'mode' => $billingMode,
                                'embedded' => true,
                            ])
                            <p class="mt-3 text-xs text-slate-500">Eklediğiniz fatura bilgileri sonraki satın alma işlemlerinizde de kullanılabilir.</p>
                            <p data-pay-billing-error class="mt-2 hidden text-sm text-red-600" hidden>Devam etmek için fatura alanlarını doldurun.</p>
                        </div>
                        <div class="flex shrink-0 justify-end gap-3 border-t border-slate-200 px-6 py-4">
                            <div class="flex gap-3">
                                <button type="button" data-pay-prev="plan" onclick="return payStep(this, 'back')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Geri</button>
                                <button type="button" data-pay-next="payment" onclick="return payStep(this, 'next')" class="rounded-xl bg-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700 px-4 py-2 text-sm font-semibold text-white hover:bg-zinc-800">Ödeme Adımına Geç</button>
                            </div>
                        </div>
                    </div>

                    <div data-pay-panel="payment" @class([
                        'flex-col',
                        'flex' => $payStep === 'payment',
                        'hidden' => $payStep !== 'payment',
                    ]) @if ($payStep !== 'payment') hidden @endif>
                        <div class="p-4 sm:p-6">
                            @include('subscriber.partials.pay-steps', ['active' => 3])
                            <h2 class="text-lg font-bold text-slate-950">Ödeme</h2>
                            @if (count($paymentMethods) > 1)
                            <fieldset class="mt-4 space-y-2">
                                <legend class="text-sm font-medium text-slate-700">Ödeme yöntemi</legend>
                                <label class="mt-2 flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm text-slate-800">
                                    <input type="radio" name="payment_method" value="havale" class="mt-1" @checked($selectedMethod === 'havale')>
                                    <span>
                                        <span class="font-semibold">Havale / EFT</span>
                                        <span class="mt-0.5 block text-slate-500">Banka bilgileri bir sonraki adımda gösterilir.</span>
                                    </span>
                                </label>
                                @if ($cardEnabled)
                                <label @class(['flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm', 'bg-slate-50 text-slate-400' => ! $cardEnabled, 'text-slate-800' => $cardEnabled])>
                                    <input type="radio" name="payment_method" value="kredi_kartı" class="mt-1" @checked($selectedMethod === 'kredi_kartı')>
                                    <span>
                                        <span class="font-semibold">Kredi kartı</span>
                                        <span class="mt-1 block">@include('subscriber.partials.paytr-mark')</span>
                                    </span>
                                </label>
                                @endif
                            </fieldset>
                            @elseif ($selectedMethod)
                                <input type="hidden" name="payment_method" value="{{ $selectedMethod }}">
                                @if ($selectedMethod === 'kredi_kartı')
                                    <div class="mt-4">@include('subscriber.partials.paytr-mark')</div>
                                @else
                                    <p class="mt-4 text-sm text-slate-600">Ödeme yöntemi: Havale / EFT</p>
                                @endif
                            @else
                                <p role="status" class="mt-4 text-sm text-slate-600">Kartla ödeme şu anda kullanılamıyor. Lütfen daha sonra tekrar deneyin.</p>
                            @endif
                            @if ($cardEnabled)
                                <fieldset data-card-payer @class(['mt-4 space-y-2', 'hidden' => $selectedMethod !== 'kredi_kartı']) @if ($selectedMethod !== 'kredi_kartı') hidden disabled @endif>
                                    <legend class="text-sm font-semibold">Ödeme İletişim Bilgileri</legend>
                                    <p class="text-xs text-slate-500">Bu bilgiler PayTR ödemesi için hesap profilinizden alınır. Faturanız, Fatura adımında seçtiğiniz profile göre düzenlenir.</p>
                                    <dl class="flex flex-col gap-1 text-sm text-slate-700">
                                    @foreach (['payer_name' => ['Ad soyad', auth()->user()->name], 'payer_email' => ['E-posta', auth()->user()->email], 'payer_phone' => ['Telefon', auth()->user()->phone], 'payer_address' => ['İletişim adresi', auth()->user()->address]] as $field => [$label, $value])
                                        <div class="min-w-0 break-words">
                                            <dt @class(['sr-only' => $field === 'payer_name', 'inline text-slate-500' => $field !== 'payer_name'])>{{ $label }}:</dt>
                                            <dd class="inline">
                                                <span data-contact-value="{{ $field }}" @class(['font-semibold' => $field === 'payer_name', 'text-slate-500' => $field === 'payer_address'])>{{ filled($value) ? $value : $label.' eksik' }}</span>
                                            @if (in_array(str_replace('payer_', '', $field), $contactFieldsToComplete, true))
                                                <p data-contact-missing="{{ $field }}" class="mt-1 text-xs text-amber-700">Bu bilgiyi aşağıdaki butondan tamamlayabilirsiniz.</p>
                                            @elseif (blank($value))
                                                <p class="mt-1 text-xs text-amber-700">Bu bilgiyi <a href="{{ route('profile.edit') }}" class="underline">Hesabım</a> sayfasından tamamlayın.</p>
                                            @endif
                                            @error($field)<p data-contact-error="{{ $field }}" class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                            </dd>
                                        </div>
                                    @endforeach
                                    </dl>
                                    @if ($contactFieldsToComplete !== [])
                                        @include('subscriber.partials.checkout-contact-editor')
                                    @endif
                                </fieldset>
                            @endif
                            <div class="mt-4 space-y-2 text-sm text-slate-600">
                                <input type="checkbox" name="accept_sales" value="1" class="hidden" tabindex="-1" @checked(! $errors->has('quote_signature') && old('accept_sales'))>
                                <div class="flex items-start gap-2">
                                    <input type="checkbox" data-pay-box="distance" class="pointer-events-none mt-0.5" tabindex="-1" @checked(! $errors->has('quote_signature') && old('accept_sales'))>
                                    <button type="button" data-pay-open="distance" onclick="payStep(this, 'read')" class="text-left"><strong class="font-bold text-slate-950">Mesafeli satış sözleşmesini</strong> okudum, kabul ediyorum.</button>
                                </div>
                                <div class="flex items-start gap-2">
                                    <input type="checkbox" data-pay-box="pre" class="pointer-events-none mt-0.5" tabindex="-1" @checked(! $errors->has('quote_signature') && old('accept_sales'))>
                                    <button type="button" data-pay-open="pre" onclick="payStep(this, 'read')" class="text-left"><strong class="font-bold text-slate-950">Ön bilgilendirme formunu</strong> okudum, kabul ediyorum.</button>
                                </div>
                            </div>
                            <p data-pay-error class="mt-1 hidden text-sm text-red-600" hidden>Ücretli abonelik için mesafeli satış sözleşmesini ve ön bilgilendirme formunu kabul edin.</p>
                            @error('accept_sales')
                                <div class="mt-1 text-sm text-red-600">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="flex shrink-0 justify-end gap-3 border-t border-slate-200 px-6 py-4">
                            <div class="flex gap-3">
                                <button type="button" data-pay-prev="billing" onclick="return payStep(this, 'back')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Geri</button>
                                <button type="submit" data-checkout-submit @if (!$selectedMethod) data-payment-unavailable disabled @endif class="rounded-xl bg-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700 px-4 py-2 text-sm font-semibold text-white hover:bg-zinc-800">{{ $selectedMethod === 'kredi_kartı' ? 'Güvenli Ödemeye Geç' : ($selectedMethod === 'havale' ? 'Siparişi Oluştur' : 'Ödemeye Geç') }}</button>
                            </div>
                        </div>
                    </div>

                </div>
                <aside aria-labelledby="checkout-summary-title" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 lg:sticky lg:top-6">
                    <h2 id="checkout-summary-title" class="text-lg font-bold text-slate-950">Sipariş Özeti</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div><dt class="text-slate-500">Hizmet</dt><dd class="font-semibold text-slate-950">{{ $productName }}</dd></div>
                        @if ($multiApartment)
                            <div><dt class="text-slate-500">Yönetim kapasitesi</dt><dd>Toplam 5 aktif apartman</dd></div>
                        @else
                            <div><dt class="text-slate-500">Apartman</dt><dd>{{ $apartment->name }}</dd></div>
                        @endif
                        <div><dt class="text-slate-500">Abonelik süresi</dt><dd data-checkout-period>{{ $selectedPeriod === 'yearly' ? 'Yıllık (12 ay)' : 'Aylık' }}</dd></div>
                        <div>
                            <dt class="text-slate-500">Yeni abonelik dönemi</dt>
                            <dd>
                                <span data-checkout-period-range class="font-semibold text-slate-950">{{ $periodRanges[$selectedPeriod] }}</span>
                                <p class="mt-1 text-xs text-slate-500">{{ $coverageEnd
                                    ? 'Ödeme onaylandığında yeni dönem mevcut kullanım sürenizin bitimine eklenir.'
                                    : 'Bu tarihler ödemenizin bugün onaylanması durumunda geçerlidir.' }}</p>
                            </dd>
                        </div>
                        <div data-checkout-billing-summary hidden><dt class="text-slate-500">Fatura bilgisi</dt><dd class="break-words" data-checkout-billing-name></dd></div>
                        <div class="border-t border-slate-200 pt-3"><dt class="text-slate-600">Ödenecek toplam (KDV dahil)</dt>
                            <dd class="mt-1 text-xl font-bold text-slate-950" data-checkout-total>{{ number_format($selectedPeriod === 'yearly' ? $yearly['amount'] : $monthly['amount'], 2, ',', '.') }} ₺</dd>
                        </div>
                    </dl>
                </aside>
            </div>
        </div>

        @php
            $previewPeriod = $selectedPeriod;
            $previewProfile = $billingMode !== 'new' && $selectedBillingProfileId
                ? $billingProfiles->firstWhere('id', (int) $selectedBillingProfileId)
                : null;
            $legalPlaceholderTokens = true;
            $legalPlaceholderValues = \App\Support\LegalPlaceholders::preview([
                'product_code' => $multiApartment ? \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT : \App\Models\UserSubscription::PRODUCT_APARTMENT,
                'apartment_name' => $serviceName,
                'unit_count' => $apartment?->unit_count,
                'period' => $previewPeriod,
                'price' => $previewPeriod === 'yearly' ? ($yearly['amount'] ?? null) : ($monthly['amount'] ?? null),
                'payment_method' => $selectedMethod,
                'service_start' => $serviceStart,
                'service_end' => 'Belirtilen abonelik başlangıcından itibaren seçilen hizmet dönemi',
                'billing_legal_name' => $billingMode === 'new' ? old('billing_legal_name') : $previewProfile?->legal_name,
                'billing_identity_number' => $billingMode === 'new' ? old('billing_identity_number') : $previewProfile?->identity_number,
                'billing_tax_office' => $billingMode === 'new' ? old('billing_tax_office') : $previewProfile?->tax_office,
                'billing_email' => $billingMode === 'new' ? old('billing_email') : $previewProfile?->email,
                'billing_phone' => $billingMode === 'new' ? old('billing_phone') : $previewProfile?->phone,
                'billing_address' => $billingMode === 'new' ? old('billing_address') : $previewProfile?->address,
                'billing_district' => $billingMode === 'new' ? old('billing_district') : $previewProfile?->district,
                'billing_province' => $billingMode === 'new' ? old('billing_province') : $previewProfile?->province,
                'billing_postal_code' => $billingMode === 'new' ? old('billing_postal_code') : $previewProfile?->postal_code,
                'billing_country' => $billingMode === 'new' ? old('billing_country') : $previewProfile?->country,
            ]);
        @endphp
        <dialog data-pay-document="distance" class="m-auto w-[calc(100%_-_2rem)] max-w-2xl rounded-2xl p-0 shadow-xl backdrop:bg-black/40" aria-labelledby="{{ $payModalId }}-distance-title">
            <div class="flex max-h-[90dvh] flex-col p-5 sm:p-6">
                <h3 id="{{ $payModalId }}-distance-title" class="text-lg font-bold text-slate-900">Mesafeli Satış Sözleşmesi</h3>
                <div class="mt-3 min-h-0 flex-1 overflow-y-auto text-sm leading-relaxed text-slate-600">
                    @include('legal.content.distance-sales')
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" data-pay-back="payment" onclick="return payStep(this, 'back')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Geri</button>
                    <button type="button" data-pay-accept="distance" onclick="return payStep(this, 'accept')" class="rounded-xl bg-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700 px-4 py-2 text-sm font-semibold text-white hover:bg-zinc-800">Okudum, kabul ediyorum</button>
                </div>
            </div>
        </dialog>

        <dialog data-pay-document="pre" class="m-auto w-[calc(100%_-_2rem)] max-w-2xl rounded-2xl p-0 shadow-xl backdrop:bg-black/40" aria-labelledby="{{ $payModalId }}-pre-title">
            <div class="flex max-h-[90dvh] flex-col p-5 sm:p-6">
                <h3 id="{{ $payModalId }}-pre-title" class="text-lg font-bold text-slate-900">Ön Bilgilendirme Formu</h3>
                <div class="mt-3 min-h-0 flex-1 overflow-y-auto text-sm leading-relaxed text-slate-600">
                    @include('legal.content.pre-information')
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" data-pay-back="payment" onclick="return payStep(this, 'back')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Geri</button>
                    <button type="button" data-pay-accept="pre" onclick="return payStep(this, 'accept')" class="rounded-xl bg-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700 px-4 py-2 text-sm font-semibold text-white hover:bg-zinc-800">Okudum, kabul ediyorum</button>
                </div>
            </div>
        </dialog>
        <style>[data-checkout-timeout]::backdrop { background: rgb(15 23 42 / .35); backdrop-filter: blur(2px); }</style>
        <dialog data-checkout-timeout data-response-seconds="{{ \App\Models\CheckoutJourney::RENEWAL_RESPONSE_SECONDS }}" aria-labelledby="{{ $payModalId }}-timeout-title" aria-describedby="{{ $payModalId }}-timeout-description" class="rounded-2xl bg-white p-5 shadow-xl" style="position: fixed; inset: 0; margin: auto; width: min(24rem, calc(100vw - 2rem)); height: fit-content; max-height: calc(100dvh - 2rem); overflow-y: auto; border: 0;">
            <h2 id="{{ $payModalId }}-timeout-title" class="text-lg font-semibold text-slate-900">Devam etmek ister misiniz?</h2>
            <p id="{{ $payModalId }}-timeout-description" class="mt-2 text-sm text-slate-600">Bu aşamanın süresi doldu. Bilgilerinizi kaybetmeden devam etmek için süreyi uzatın. Yanıt vermezseniz işlem kapanacak.</p>
            <p class="mt-3 text-sm text-slate-700">Kalan yanıt süresi: <strong data-timeout-countdown>{{ \App\Models\CheckoutJourney::RENEWAL_RESPONSE_SECONDS }}</strong> saniye</p>
            <p data-timeout-error role="alert" class="mt-2 text-sm text-red-600" hidden></p>
            <div class="mt-5 flex flex-wrap justify-end gap-3">
                <button type="button" data-timeout-close class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">İşlemi kapat</button>
                <button type="button" data-timeout-renew autofocus class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">2 dakika daha devam et</button>
            </div>
        </dialog>
    </main>
</form>
