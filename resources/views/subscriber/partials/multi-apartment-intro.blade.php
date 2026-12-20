@php($hasExpiredPlus = app(\App\Support\ApartmentPlus::class)->hasUsed($existingApartment))
<dialog id="multi-apartment-intro" aria-labelledby="multi-apartment-intro-title" class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-xl backdrop:bg-slate-950/50 sm:p-5">
    <h2 id="multi-apartment-intro-title" class="text-lg font-bold text-slate-950">Çoklu Apartman Yönetimine Geçiş</h2>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">Birden fazla apartman yönetebilmek için tüm apartmanlarınızın <strong class="font-semibold text-slate-950">AidatCep Apartman Plus</strong> kapsamında olması gerekir.</p>
    <p class="mt-2 text-xs leading-relaxed text-slate-600">İkinci apartman eklendiğinde ücretsiz Temel kullanıma dönüş hakkı geçerli olmaz. Temel kullanım yalnızca tek apartman yöneten hesaplar içindir.</p>
    <section class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3" aria-labelledby="existing-apartment-intro-title">
        <h3 id="existing-apartment-intro-title" class="break-words font-bold text-slate-950">{{ $existingApartment->name }}</h3>
        @include('subscriber.partials.apartment-plus-prices', ['apartment' => $existingApartment, 'priceClass' => 'mt-3'])
        @if ($hasExpiredPlus)
            <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm leading-relaxed text-amber-950">Önceki Plus kullanım süreniz sona ermiş. İkinci apartman oluşturulduğunda mevcut apartmanınız için <strong>3 günlük ücretsiz Plus geçiş süresi</strong> başlar. Süre sonunda yönetim erişiminizin devam etmesi için abonelik satın almanız gerekir.</p>
        @else
            <p class="mt-3 rounded-lg bg-emerald-100 px-3 py-2 text-sm font-semibold text-emerald-900">Bu apartman için 1 aylık ücretsiz Plus deneme hakkınız bulunuyor.</p>
        @endif
    </section>
    @if ($hasExpiredPlus)
    <p class="mt-3 rounded-lg bg-slate-50 p-3 text-xs leading-relaxed text-slate-600">Yeni ekleyeceğiniz apartmanlar da Plus kapsamında, daire sayılarına göre ücretlendirilir. Kullanılmamış 1 aylık deneme hakları apartman oluşturulduğunda otomatik başlar.</p>
        <form method="GET" action="{{ $apartmentCreateUrl }}" id="multi-apartment-intro-form" class="mt-3">
            <label class="flex cursor-pointer items-start gap-2 text-sm leading-relaxed text-slate-800">
                <input type="checkbox" id="multi-apartment-intro-consent" required class="mt-1 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
                <span>Çoklu apartman yönetiminin ücretlendirme koşullarını kabul ediyorum.</span>
            </label>
            <p class="mt-2 text-xs text-slate-500">Bu onay süreyi başlatmaz. 3 günlük süre yalnızca ikinci apartman oluşturulduğunda başlar.</p>
            <div class="mt-3 flex gap-2">
                <button type="button" id="close-multi-apartment-intro" autofocus class="min-h-11 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
                <button type="submit" id="continue-multi-apartment-intro" disabled class="min-h-11 flex-1 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">Devam Et</button>
            </div>
        </form>
    @else
        <p class="mt-3 text-sm font-bold leading-relaxed text-slate-900">İkinci apartmanınızı ekleyebilmek için öncelikle mevcut apartmanınızı Plus kullanımına geçirmeniz gerekmektedir.</p>
        <p class="mt-2 text-xs leading-relaxed text-slate-600">Yeni apartmanlar daire sayılarına göre Plus kapsamında ücretlendirilir; varsa 1 aylık denemeleri oluşturulduklarında otomatik başlar. Mevcut apartmanınızın denemesini veya aboneliğini paneldeki kartından başlatabilirsiniz.</p>
        <button type="button" id="close-multi-apartment-intro" autofocus class="mt-3 min-h-11 w-full rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Abone Paneline Dön</button>
    @endif
</dialog>
<script>
(() => {
    const dialog = document.getElementById('multi-apartment-intro');
    const consent = document.getElementById('multi-apartment-intro-consent');
    const proceed = document.getElementById('continue-multi-apartment-intro');
    document.getElementById('open-multi-apartment-intro').addEventListener('click', () => {
        if (consent) { consent.checked = false; proceed.disabled = true; }
        dialog.showModal();
    });
    document.getElementById('close-multi-apartment-intro').addEventListener('click', () => dialog.close());
    if (consent) {
        consent.addEventListener('change', () => { proceed.disabled = !consent.checked; });
        document.getElementById('multi-apartment-intro-form').addEventListener('submit', event => {
            if (!consent.checked) event.preventDefault();
        });
    }
})();
</script>
