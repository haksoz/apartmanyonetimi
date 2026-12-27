@php($hasExpiredPlus = app(\App\Support\ApartmentPlus::class)->hasUsed($existingApartment))
<dialog id="multi-apartment-intro" aria-labelledby="multi-apartment-intro-title" class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-xl backdrop:bg-slate-950/50 sm:p-5">
    <h2 id="multi-apartment-intro-title" tabindex="-1" autofocus class="text-lg font-bold text-slate-950">Çoklu Apartman Yönetimine Geçiş</h2>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">Birden fazla apartman yönetebilmek için tüm apartmanlarınızın <strong class="font-semibold text-slate-950">AidatCep Apartman Plus</strong> kapsamında olması gerekir.</p>
    <p class="mt-2 text-sm leading-relaxed text-slate-600">İkinci apartman eklendiğinde AidatCep ücretsiz Temel kullanıma dönülemez.</p>
    @unless ($hasExpiredPlus)
        <p class="mt-2 text-sm font-bold leading-relaxed text-slate-900">İkinci apartmanınızı ekleyebilmek için öncelikle mevcut apartmanınızı Plus kullanımına geçirmeniz gerekmektedir.</p>
    @endunless
    <p class="mt-2 text-sm leading-relaxed text-slate-600">Yeni apartmanların Plus abonelik ücreti daire sayısına göre belirlenir. Varsa bir aylık ücretsiz denemeleri apartman oluşturulduğunda başlar.</p>
    <section class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3" aria-labelledby="existing-apartment-intro-title">
        <h3 id="existing-apartment-intro-title" class="break-words font-bold text-slate-950">{{ $existingApartment->name }}</h3>
        @include('subscriber.partials.apartment-plus-prices', ['apartment' => $existingApartment, 'priceClass' => 'mt-3'])
        @if ($hasExpiredPlus)
            <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm leading-relaxed text-amber-950">Bu apartman için <strong>3 günlük ücretsiz Plus geçiş süresi</strong> uygulanır.</p>
        @else
            <p class="mt-3 rounded-lg bg-emerald-100 px-3 py-2 text-sm font-semibold text-emerald-900">Bu apartman için 1 aylık ücretsiz Plus deneme hakkınız bulunuyor.</p>
        @endif
    </section>
    @if ($hasExpiredPlus)
        <form method="GET" action="{{ $apartmentCreateUrl }}" id="multi-apartment-intro-form" class="mt-3">
            <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm leading-relaxed text-slate-800">
                <input type="checkbox" id="multi-apartment-intro-consent" required class="mt-0.5 size-5 shrink-0 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
                <span>Birden fazla apartman için Plus koşullarını anladım. İkinci apartmanı oluşturduğumda <strong>{{ $existingApartment->name }}</strong> için 3 günlük ücretsiz Plus geçiş süresinin başlayacağını ve süre sonunda yönetim erişimi için abonelik gerekeceğini kabul ediyorum.</span>
            </label>
            <div class="mt-3 flex flex-col-reverse gap-2 sm:flex-row">
                <button type="button" id="close-multi-apartment-intro" class="min-h-11 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
                <button type="submit" id="continue-multi-apartment-intro" disabled class="min-h-11 flex-1 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">Devam Et</button>
            </div>
        </form>
    @else
        <form method="POST" action="{{ route('subscriber.apartments.plus-trial', $existingApartment) }}" id="multi-apartment-intro-form" class="mt-3">
            @csrf
            <input type="hidden" name="add_apartment" value="1">
            <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm leading-relaxed text-slate-800">
                <input type="checkbox" name="confirm_trial" value="1" id="multi-apartment-intro-consent" required class="mt-0.5 size-5 shrink-0 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
                <span>Birden fazla apartman için Plus koşullarını anladım. <strong>{{ $existingApartment->name }}</strong> için bir aylık ücretsiz Plus denemesini başlatmayı onaylıyorum.</span>
            </label>
            <p class="mt-2 text-xs text-slate-500">Deneme, düğmeye bastığınızda başlar. Bu adımda ücret tahsil edilmez.</p>
            <div class="mt-3 flex flex-col-reverse gap-2 sm:flex-row">
                <button type="button" id="close-multi-apartment-intro" class="min-h-11 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
                <button type="submit" id="continue-multi-apartment-intro" disabled class="min-h-11 flex-1 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">Denemeyi Başlat ve Devam Et</button>
            </div>
        </form>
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
        dialog.scrollTop = 0;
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
