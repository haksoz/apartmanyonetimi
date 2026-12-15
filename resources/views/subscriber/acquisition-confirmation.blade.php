@extends('layouts.app')
@section('title', 'Apartman edinme koşulları')
@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    <h1 class="text-2xl font-bold text-slate-950">Apartman edinme koşulları</h1>
    <p class="rounded-xl bg-amber-50 p-4 text-sm text-amber-950">Birden fazla apartman yönettiğinizde portföyünüzdeki tüm apartmanlar AidatCep Apartman Plus kapsamında olmalıdır. Ayrı kapasite ücreti veya 5 apartman sınırı yoktur. Bir apartmanın süresi biterse o apartmanın yönetimi kapanır; süresi biten tüm apartmanlar yenilenene kadar yeni apartman oluşturulamaz veya devralınamaz. Ücretsiz apartman seçilemez.</p>
    @if ($changed)<p class="text-sm text-amber-800">Koşullar veya fiyatlar yeniden hesaplandı. Güncel özeti inceleyin.</p>@endif
    @foreach ($preview['rows'] as $row)
        <section class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="font-bold text-slate-950">{{ $row['name'] }} · {{ $row['units'] }} daire {{ $row['incoming'] ? '(Eklenecek apartman)' : '' }}</h2>
            <p class="mt-2 text-sm font-semibold text-emerald-800">{{ $row['label'] }}</p>
            <p class="mt-1 text-sm text-slate-600">Kullanım dönemi: {{ $row['start'] ?? '—' }} – {{ $row['end'] ?? '—' }}. Ödeme gereken tarih: {{ $row['end'] ?? 'Geçerli hak yok; abonelik satın alınmalı' }}.</p>
            @if ($row['grant'])<p class="mt-1 text-xs text-slate-500">Ücretsiz süre, apartman edinme işlemi tamamlandığında başlar. Aşağıdaki tarihler bugün tamamlanacak işlem için hesaplanmıştır.</p>@endif
            @if (! $row['grant'] && ! $row['current_id'])<p class="mt-2 text-sm text-amber-800">Bu apartmanın yönetimi Plus aboneliği satın alınana kadar kısıtlı olacaktır.</p>@endif
            <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                @foreach (['monthly' => 'Aylık', 'yearly' => 'Yıllık'] as $period => $label)
                    <div><dt class="text-slate-500">Sonraki {{ $label }} Plus bedeli</dt><dd class="font-semibold">{{ isset($row[$period]['amount']) ? number_format($row[$period]['amount'], 2, ',', '.').' TL (KDV dahil)' : 'Fiyat tanımlanmalı' }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endforeach
    <form method="POST" action="{{ $action }}" class="space-y-4">
        @csrf
        @foreach ($draft as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <input type="hidden" name="commercial_terms_token" value="{{ $termsToken }}">
        <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-4 text-sm"><input type="checkbox" name="commercial_confirmed" value="1" required class="mt-1">Apartmanlarımın kullanım sürelerini, ödeme tarihlerini ve ücretlerini inceledim. Portföyüme ekleyeceğim tüm apartmanlarda Plus kullanım hakkı gerektiğini kabul ediyorum.</label>
        <div class="flex flex-wrap gap-3">
            <button class="rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white">{{ $offer ? 'Onayla ve yöneticiliği kabul et' : 'Onayla ve apartmanı oluştur' }}</button>
            <a href="{{ route('subscriber.dashboard') }}" class="rounded-xl border border-slate-300 px-4 py-3 font-semibold">Vazgeç</a>
        </div>
    </form>
</div>
@endsection
