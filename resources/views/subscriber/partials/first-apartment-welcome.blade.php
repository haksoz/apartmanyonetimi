<div class="mb-6 space-y-4">
    <section @if (! $hasPendingLegalConsent && $canCreateApartment && $residenceAccounts->isEmpty()) id="first-apartment-setup" @endif aria-labelledby="first-apartment-welcome-title" class="overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7 lg:p-8">
        <div class="grid items-center gap-6 sm:grid-cols-[minmax(0,1fr)_12rem] lg:grid-cols-[minmax(0,1fr)_15rem]">
            <div class="min-w-0">
                <h2 id="first-apartment-welcome-title" class="text-sm font-semibold text-emerald-700">AidatCep'e Hoş Geldiniz</h2>
                <h3 class="mt-3 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">İlk apartmanınızı oluşturun</h3>
                <p class="mt-3 max-w-xl text-sm leading-relaxed text-slate-600 sm:text-base">Aidat, tahsilat, gider ve borç takibini tek bir yerden kolayca yönetin. Apartman bilgilerinizi ekleyerek ilk adımı atın.</p>
                <ul class="mt-5 space-y-3 text-sm text-slate-700">
                    @foreach (['Tek apartman için süresiz ücretsiz kullanım', 'Başlamak için kredi kartı gerekmez', 'Dilediğiniz zaman Apartman Plus’a geçiş'] as $benefit)
                        <li class="flex items-start gap-2.5">
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-emerald-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="m8 12 3 3 5-6"/></svg>
                            <span>{{ $benefit }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($canCreateApartment && ! $hasPendingLegalConsent)
                    <a href="{{ $apartmentCreateUrl }}" class="mt-6 inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-3 text-sm font-bold text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 sm:w-auto">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                        İlk Apartmanımı Oluştur
                    </a>
                @elseif ($hasPendingLegalConsent)
                    <p class="mt-6 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Başlamak için üyelik belgelerinizi tamamlayın. Ardından ilk apartmanınızı oluşturabilirsiniz.</p>
                @else
                    <p class="mt-6 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Apartman oluşturma uygunluğunuzu hesabınızdan kontrol edebilirsiniz.</p>
                @endif
            </div>
            <svg class="hidden h-auto w-full text-emerald-700 sm:block" viewBox="0 0 260 260" fill="none" aria-hidden="true" focusable="false">
                <circle cx="130" cy="130" r="116" fill="#ecfdf5"/>
                <path d="M29 104 92 65l63 39" fill="#059669" fill-opacity=".72"/>
                <rect x="42" y="104" width="101" height="137" rx="5" fill="#a7f3d0" stroke="currentColor" stroke-width="2.5"/>
                <rect x="143" y="145" width="66" height="96" rx="5" fill="#d1fae5" stroke="currentColor" stroke-width="2.5"/>
                <g fill="white"><rect x="59" y="119" width="23" height="25" rx="3"/><rect x="103" y="119" width="23" height="25" rx="3"/><rect x="59" y="159" width="23" height="25" rx="3"/><rect x="103" y="159" width="23" height="25" rx="3"/><rect x="59" y="199" width="23" height="25" rx="3"/><rect x="103" y="199" width="23" height="25" rx="3"/><rect x="161" y="162" width="30" height="23" rx="3"/><rect x="161" y="200" width="30" height="23" rx="3"/></g>
                <path d="M21 242h207" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                <circle cx="210" cy="89" r="29" fill="currentColor"/>
                <path d="M210 74v30m-15-15h30" stroke="white" stroke-width="5" stroke-linecap="round"/>
            </svg>
        </div>
    </section>

    <ol class="grid gap-3 sm:grid-cols-3" aria-label="Başlangıç adımları">
        @foreach ([
            ['Apartmanınızı tanımlayın', 'Apartman bilgilerini ve daire sayısını girin, apartmanla ilişkinizi belirtin.', 'M3 21h18M5 21V5h9v16m0-11h5v11M8 9h3m-3 4h3m-3 4h3'],
            ['Kurulumunuzu tamamlayın', 'Kasanızı oluşturun; daire, kat maliki, kiracı ve kategori bilgilerini düzenleyin.', 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8m-2-5h4l.5 3 2 1.2 2.8-1 2 3.5-2.3 2v2.6l2.3 2-2 3.5-2.8-1-2 1.2-.5 3h-4l-.5-3-2-1.2-2.8 1-2-3.5 2.3-2v-2.6l-2.3-2 2-3.5 2.8 1 2-1.2.5-3Z'],
            ['Yönetmeye başlayın', 'Aidat ve tahsilatları kaydedin, giderlerinizi ve hesap durumlarını takip edin.', 'M4 3v17h17M8 15v-4m5 4V7m5 8v-6'],
        ] as $index => [$title, $description, $path])
            <li class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
                <svg class="h-6 w-6 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                <h3 class="mt-3 text-sm font-semibold text-slate-950">{{ $index + 1 }}. {{ $title }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-slate-500">{{ $description }}</p>
            </li>
        @endforeach
    </ol>

    <aside class="flex items-start gap-3 rounded-2xl border border-emerald-100 bg-white p-4 sm:p-5" aria-labelledby="first-apartment-plus-title">
        <svg class="mt-0.5 h-6 w-6 shrink-0 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3Zm8-1v4m-2-2h4"/></svg>
        <div>
            <h3 id="first-apartment-plus-title" class="text-sm font-semibold text-slate-950">AidatCep Apartman Plus’ı bir ay ücretsiz deneyin</h3>
            <p class="mt-1 text-sm leading-relaxed text-slate-500">İlk apartmanınızı oluşturduktan sonra, isterseniz bir aylık ücretsiz Plus denemenizi kendiniz başlatabilirsiniz. Deneme otomatik başlamaz; tek apartman için Temel kullanımı süresiz ücretsizdir.</p>
        </div>
    </aside>
</div>
