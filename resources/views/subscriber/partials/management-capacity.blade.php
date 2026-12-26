<section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5">
    <h2 class="font-bold text-slate-950">Apartman portföyünüz · {{ $apartmentCount }} apartman</h2>
    <p class="mt-2 text-sm text-slate-600">{{ $apartmentCount <= 1 ? 'Tek apartmanınızı AidatCep Temel ile süresiz ücretsiz yönetin. İsterseniz bir aylık Plus denemesini başlatın veya doğrudan Plus satın alın.' : 'Portföyünüzdeki her apartmanın geçerli Plus deneme, geçiş veya ücretli kullanım hakkı bulunmalıdır. Ayrı kapasite ücreti ve 5 apartman sınırı yoktur.' }}</p>
    @unless ($canCreateApartment)<p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ \App\Support\UserApartmentQuota::LIMIT_MESSAGE }} Diğer apartmanlarınızın geçerli kullanım hakları korunur.</p>@endunless
    @if (session('error'))<p class="mt-3 text-sm text-red-700">{{ session('error') }}</p>@endif
</section>
