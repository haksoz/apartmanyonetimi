@php
    $availableSlots = $apartmentLimit === null ? 0 : max(0, $apartmentLimit - $apartmentCount);
    $capacityPercent = $apartmentLimit > 0 ? min(100, (int) round($apartmentCount / $apartmentLimit * 100)) : 0;
    $canRequestQuota = $apartments->isNotEmpty() && ! $canCreateApartment
        && $apartmentCount >= 5 && (! $latestQuotaRequest || $latestQuotaRequest->resolved_at);
@endphp
<section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="management-capacity-title">
    <h2 id="management-capacity-title" class="text-base font-bold text-slate-950">Apartman Yönetim Hakkınız</h2>
    <p class="mt-3 text-3xl font-bold tabular-nums text-slate-950">{{ $apartmentCount }} / {{ $apartmentLimit ?? '—' }}</p>
    <p class="mt-1 text-xs text-slate-500">Kullanılan / toplam yönetim hakkı</p>
    @if ($apartmentLimit > 0)
        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label="Apartman yönetim kapasitesi" aria-valuenow="{{ min($apartmentCount, $apartmentLimit) }}" aria-valuemin="0" aria-valuemax="{{ $apartmentLimit }}">
            <div class="h-full rounded-full {{ $availableSlots > 0 ? 'bg-emerald-600' : 'bg-amber-500' }}" style="width: {{ $capacityPercent }}%"></div>
        </div>
    @endif
    <p class="mt-3 text-sm text-slate-600">
        @if ($apartmentLimit === null || $apartmentLimit === 0)
            Hesabınız için tanımlı apartman oluşturma hakkı bulunmuyor.
        @elseif ($availableSlots === 0)
            @if ($apartmentLimit === 1 && ! $multiApartmentCoverage)
                Ücretsiz yönetim hakkınız kullanımda.
            @else
                Apartman yönetim kapasiteniz dolu.
            @endif
        @elseif ($apartmentLimit === 1 && ! $multiApartmentCoverage)
            1 apartman ücretsiz yönetim hakkınız bulunuyor.
        @else
            {{ $availableSlots }} apartman daha ekleyebilirsiniz.
        @endif
    </p>
    @if ($apartmentLimit !== null && $apartmentCount > $apartmentLimit)
        <p class="mt-2 text-xs text-amber-800">Mevcut apartmanlarınız listelenmeye devam eder. Kapasite nedeniyle erişimi kısıtlanan apartmanlarda yönetim ve yönetim devri yapılamaz. Bu işlemler için AidatCep Çoklu Yönetim aboneliğinizi yeniden başlatın.</p>
    @endif
    @include('subscriber.partials.quota-request')
</section>
