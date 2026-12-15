@extends('layouts.app')

@section('title', 'Fiyat ve özellikler')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-slate-900">Fiyat ve özellikler</h1>
        <p class="mt-1 text-sm text-slate-500">Apartman ve çoklu yönetim fiyatları, kampanya ve özellik erişimi. 1–100 daire için apartman başına, 101+ için daire başına aylık ve yıllık net fiyat girilir.</p>
    </div>

    <div class="space-y-6">
        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-slate-900">Vergi ayarı</h2>
            <p class="mt-1 text-sm text-slate-500">Fiyat bantları ve özel teklif fiyatları KDV hariç net tutardır. Kampanya indirimi net tutara uygulanır, ardından KDV eklenir.</p>
            <form id="commercial-tax" data-commercial-save method="POST" action="{{ route('admin.commercial.tax.update') }}" class="mt-4 flex max-w-md items-end gap-3">
                @csrf
                @method('PATCH')
                <label class="flex-1 text-sm font-medium text-slate-700">
                    Abonelik KDV oranı (%)
                    <input type="number" step="0.01" min="0" max="100" name="subscription_tax_rate" value="{{ old('subscription_tax_rate', $settings->subscription_tax_rate) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" required>
                </label>
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Kaydet</button>
                @include('admin.commercial.partials.save-feedback', ['formId' => 'commercial-tax'])
            </form>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6" aria-labelledby="management-prices-title">
            <h2 id="management-prices-title" class="text-lg font-semibold text-slate-900">Yönetim ürünleri</h2>
            <p class="mt-1 text-sm text-slate-500">Bu bölümdeki fiyatlar KDV hariç net tutardır. Müşteriye gösterilen toplam tutara tanımlı abonelik KDV oranı eklenir. Fiyat değişiklikleri yeni siparişlere uygulanır; mevcut sipariş ve dönem tutarları korunur.</p>
            <form id="commercial-management-sales" data-commercial-save method="POST" action="{{ route('admin.commercial.management-sales.update') }}" class="mt-4 rounded-lg border border-slate-200 p-4">
                @csrf
                @method('PATCH')
                <input type="hidden" name="multi_management_sales_enabled" value="0">
                <div class="flex flex-wrap items-center gap-3">
                    <label class="flex items-center gap-2 text-sm font-semibold text-slate-900">
                        <input type="checkbox" name="multi_management_sales_enabled" value="1" @checked(old('multi_management_sales_enabled', $settings->multi_management_sales_enabled)) class="rounded border-slate-300 text-emerald-600">
                        AidatCep Çoklu Yönetim satışı aktif
                    </label>
                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Kaydet</button>
                    @include('admin.commercial.partials.save-feedback', ['formId' => 'commercial-management-sales'])
                </div>
                <p class="mt-2 text-xs text-slate-500">Pasifken yeni satın alma, süre uzatma ve yeniden başlatma kapatılır. Mevcut abonelik hakları ve önceden oluşturulmuş siparişlerin ödeme ve onay işlemleri devam eder.</p>
            </form>
            <form id="commercial-management-prices" data-commercial-save method="POST" action="{{ route('admin.commercial.management-prices.update') }}" class="mt-5 space-y-5">
                @csrf
                @method('PATCH')
                @foreach ([
                    'multi_management' => ['AidatCep Çoklu Yönetim', 'Üye hesabı başına toplam 5 apartman yönetim hakkı.'],
                    'additional_apartment' => ['+1 apartman yönetim hakkı', 'Bir ilave apartman hakkının birim fiyatı. Şimdilik yalnızca fiyat tanımıdır; müşteriye satış veya ilave kapasite açılmaz.'],
                ] as $prefix => [$title, $description])
                    <fieldset class="rounded-lg border border-slate-200 p-4">
                        <legend class="px-1 text-sm font-semibold text-slate-900">{{ $title }}</legend>
                        <p class="text-sm text-slate-500">{{ $description }}</p>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            @foreach (['monthly' => 'Aylık', 'yearly' => 'Yıllık'] as $period => $label)
                                @php($field = $prefix.'_'.$period.'_price')
                                <label for="{{ $field }}" class="text-sm font-medium text-slate-700">
                                    {{ $label }} net fiyat (TL, KDV hariç)
                                    <input id="{{ $field }}" name="{{ $field }}" type="number" step="0.01" min="0" max="99999999.99" value="{{ old($field, $settings->{$field}) }}" @required($prefix === 'multi_management') placeholder="{{ $prefix === 'additional_apartment' ? 'Henüz belirlenmedi' : '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                    @error($field)<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
                <div class="flex flex-wrap items-center gap-3">
                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Fiyatları kaydet</button>
                    @include('admin.commercial.partials.save-feedback', ['formId' => 'commercial-management-prices'])
                </div>
            </form>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-slate-900">Fiyat bantları</h2>
            <p class="mt-1 text-xs text-slate-500">Alt ve üst sınır bilgileri, ilgili dönemin fiyatından hesaplanan daire başı tutardır. KDV ve kampanya indirimi dahil değildir. Kaydetmeden önce yaptığınız değişiklikler de hesaplamaya yansır.</p>
            <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">Daire bandı</th>
                            <th scope="col" class="px-4 py-3">Aylık net (KDV hariç)</th>
                            <th scope="col" class="px-4 py-3">Yıllık net (KDV hariç)</th>
                            <th scope="col" class="px-4 py-3 text-center">Aktif</th>
                            <th scope="col" class="px-4 py-3 text-right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($bands as $band)
                            <tr>
                                <th scope="row" class="px-4 py-3 text-left font-normal">
                                    <div class="font-semibold text-slate-900">{{ $band->label }}</div>
                                    <div class="text-xs text-emerald-700">{{ $band->per_unit ? 'Daire başına' : 'Apartman başına' }}</div>
                                    <div class="text-xs text-slate-500">{{ $band->min_units }}–{{ $band->max_units ?? '∞' }} daire</div>
                                </th>
                                @if ($band->is_quote)
                                    <td colspan="2" class="px-4 py-3 text-slate-500">Teklif bandı. Fiyat, apartman kaydına yazılır.</td>
                                @else
                                    <td class="px-4 py-3">
                                        <input form="price-band-{{ $band->id }}" aria-label="{{ $band->label }} aylık net (KDV hariç)" type="number" step="0.01" min="0" name="monthly_price" value="{{ $band->monthly_price }}" class="w-full min-w-32 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                        @include('admin.commercial.partials.unit-price-info', ['price' => $band->monthly_price])
                                    </td>
                                    <td class="px-4 py-3">
                                        <input form="price-band-{{ $band->id }}" aria-label="{{ $band->label }} yıllık net (KDV hariç)" type="number" step="0.01" min="0" name="yearly_price" value="{{ $band->yearly_price }}" class="w-full min-w-32 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                        @include('admin.commercial.partials.unit-price-info', ['price' => $band->yearly_price])
                                    </td>
                                @endif
                                <td class="px-4 py-3 text-center">
                                    <input form="price-band-{{ $band->id }}" aria-label="{{ $band->label }} aktif" type="checkbox" name="is_active" value="1" {{ $band->is_active ? 'checked' : '' }}>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <form data-commercial-save id="price-band-{{ $band->id }}" method="POST" action="{{ route('admin.commercial.bands.update', $band) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white">Kaydet</button>
                                        @include('admin.commercial.partials.save-feedback', ['formId' => 'price-band-'.$band->id])
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <script>
            document.querySelectorAll('[data-unit-price-info]').forEach(function (info) {
                const input = info.parentElement.querySelector('input[type="number"]');
                const formatter = new Intl.NumberFormat('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const update = function () {
                    ['min', 'max'].forEach(function (boundary) {
                        const output = info.querySelector('[data-unit-price-' + boundary + ']');
                        if (!output) return;
                        const units = Number(info.dataset[boundary]);
                        const price = input.valueAsNumber;
                        output.textContent = !Number.isFinite(price) || price < 0 || units < 1
                            ? '—'
                            : formatter.format(price / (info.dataset.perUnit === '1' ? 1 : units)) + ' ₺ / daire';
                    });
                };
                input.addEventListener('input', update);
            });
        </script>

        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-slate-900">Kampanya</h2>
            <form id="commercial-campaign" data-commercial-save method="POST" action="{{ route('admin.commercial.campaigns.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="text-sm font-medium text-slate-700">
                    Ad
                    <input name="name" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" required>
                </label>
                <label class="text-sm font-medium text-slate-700">
                    Bant
                    <select name="price_band_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Tüm bantlar</option>
                        @foreach ($bands as $band)
                            <option value="{{ $band->id }}">{{ $band->label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium text-slate-700">
                    Yüzde indirim
                    <input type="number" step="0.01" min="0" max="100" name="percent_off" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label class="text-sm font-medium text-slate-700">
                    Net tutar indirimi
                    <input type="number" step="0.01" min="0" name="amount_off" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label class="text-sm font-medium text-slate-700">
                    Başlangıç
                    <input type="date" name="starts_at" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label class="text-sm font-medium text-slate-700">
                    Bitiş
                    <input type="date" name="ends_at" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <div class="sm:col-span-2">
                    <button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">Kampanya ekle</button>
                    @include('admin.commercial.partials.save-feedback', ['formId' => 'commercial-campaign'])
                </div>
            </form>
                <ul data-commercial-campaigns class="mt-4 divide-y divide-slate-100 text-sm">
                    @foreach ($campaigns as $campaign)
                        <li class="py-2">{{ $campaign->name }} · {{ $campaign->band?->label ?? 'Tüm bantlar' }} · {{ $campaign->is_active ? 'Aktif' : 'Pasif' }}</li>
                    @endforeach
                </ul>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-slate-900">Özellik erişimi</h2>
            <p class="mt-2 text-sm text-slate-600">Bu ayarlar apartmana bağlıdır. AidatCep Apartman Plus bütün bu özelliklere erişir; aşağıdan AidatCep Temel kapsamını belirleyebilirsiniz.</p>
            <p class="mt-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Değişiklik mevcut apartmanlara da hemen uygulanır. Yalnız Apartman Plus seçimi Temel apartmanlarda ilgili işlemi kapatır. Geçmiş borç, tahsilat ve gider kayıtları silinmez.</p>
            <div class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-700">AidatCep Çoklu Yönetim yalnızca toplam 5 apartman yönetim kapasitesi sağlar. Apartman Plus özelliklerini açmaz. +1 apartman hakkı da yalnızca kapasite içindir; henüz satışta değildir.</div>
            @foreach ($featureGroups as $group => $rows)
                <h3 class="mt-6 border-b border-slate-200 pb-2 font-semibold text-slate-900">{{ $group }}</h3>
                <div class="divide-y divide-slate-100">
                    @foreach ($rows as $row)
                        @php($feature = $row['feature'])
                        <form id="commercial-feature-{{ $feature->id }}" data-commercial-save data-feature-access="{{ $feature->access }}" method="POST" action="{{ route('admin.commercial.features.update', $feature) }}" class="flex flex-wrap items-center justify-between gap-3 py-4">
                            @csrf
                            @method('PATCH')
                            <div class="min-w-0 flex-1 basis-64">
                                <div class="text-sm font-semibold text-slate-900">{{ $row['title'] }}</div>
                                <p class="mt-1 text-xs text-slate-500">{{ $row['description'] }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <select name="access" aria-label="{{ $row['title'] }} erişimi" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                    <option value="free" @selected($feature->access === 'free')>Temel ve Apartman Plus</option>
                                    <option value="paid" @selected($feature->access === 'paid')>Yalnız Apartman Plus</option>
                                </select>
                                <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Kaydet</button>
                                @include('admin.commercial.partials.save-feedback', ['formId' => 'commercial-feature-'.$feature->id])
                            </div>
                        </form>
                    @endforeach
                </div>
            @endforeach
            @if ($unmanagedFeatures->isNotEmpty())
                <details class="mt-6 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <summary class="cursor-pointer font-semibold text-slate-700">Ayrıca değerlendirilecek özellikler ({{ $unmanagedFeatures->count() }})</summary>
                    <p class="mt-2 text-sm text-slate-500">Bu kayıtlar henüz bu sayfadaki ürün erişim ayarlarına bağlı değildir. Buradan ücretsiz veya Plus kapsamına alınamaz; mevcut işleyişleri korunur.</p>
                    <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-slate-700">
                        @foreach ($unmanagedFeatures as $feature)<li>{{ $feature->name }}</li>@endforeach
                    </ul>
                </details>
            @endif
        </section>
    </div>
    <script>
        document.querySelectorAll('form[data-commercial-save]').forEach(function (form) {
            const feedback = form.querySelector('[data-save-feedback]');
            let saving = false;
            const show = function (message, error = false) {
                feedback.textContent = message;
                feedback.classList.toggle('text-red-700', error);
                feedback.classList.toggle('text-emerald-700', !error);
            };
            Array.from(form.elements).forEach(function (input) {
                input.addEventListener('input', function () {
                    if (!saving) show('Kaydedilmedi');
                });
                input.addEventListener('change', function () {
                    if (!saving) show('Kaydedilmedi');
                });
            });
            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (saving) return;
                if (form.dataset.featureAccess !== undefined && form.elements.access.value !== form.dataset.featureAccess) {
                    const warning = form.elements.access.value === 'paid'
                        ? 'Bu özellik mevcut AidatCep Temel apartmanlarda da hemen kapanacak. Geçmiş mali kayıtlar silinmez. Değişiklik kaydedilsin mi?'
                        : 'Bu özellik mevcut AidatCep Temel apartmanlara da hemen açılacak. Değişiklik kaydedilsin mi?';
                    if (!window.confirm(warning)) return;
                }
                const data = new FormData(form);
                // form.elements also includes price inputs located in other table cells.
                const controls = Array.from(form.elements).map(input => [input, input.disabled]);
                saving = true;
                controls.forEach(([input]) => { input.disabled = true; });
                show('Kaydediliyor…');
                try {
                    const response = await fetch(form.action, {
                        method: 'POST', body: data, credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        const errors = Object.values(result.errors || {}).flat();
                        show(errors.join(' ') || 'Kaydedilemedi. Sayfayı yenileyip tekrar deneyin.', true);
                        return;
                    }
                    if (result.campaign) {
                        const item = document.createElement('li');
                        item.className = 'py-2';
                        item.textContent = result.campaign;
                        document.querySelector('[data-commercial-campaigns]').prepend(item);
                        form.reset();
                    }
                    if (form.dataset.featureAccess !== undefined) form.dataset.featureAccess = data.get('access');
                    show('✓ Kaydedildi');
                } catch (error) {
                    show('Kayıt sonucu doğrulanamadı. Bağlantınızı kontrol edip tekrar deneyin.', true);
                } finally {
                    controls.forEach(([input, disabled]) => { input.disabled = disabled; });
                    saving = false;
                }
            });
        });
    </script>
@endsection
