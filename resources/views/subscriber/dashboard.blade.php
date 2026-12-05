@extends('layouts.app')

@section('title', 'Abone Paneli')

@section('content')
    @if ($pendingQuoteRequests->isNotEmpty())
        <section class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4" aria-labelledby="pending-quotes-title">
            <h2 id="pending-quotes-title" class="font-semibold text-emerald-950">Özel teklif talepleriniz</h2>
            <p class="mt-1 text-sm text-emerald-800">Talepleriniz kaydedildi. Temsilcimiz teklif için sizinle iletişime geçecek.</p>
            <div class="mt-3 space-y-2">
                @foreach ($pendingQuoteRequests as $quoteRequest)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white p-3 text-sm">
                        <span class="font-medium text-slate-900">{{ $quoteRequest->apartment_name }} · {{ $quoteRequest->unit_count }} daire</span>
                        <span class="text-xs font-semibold text-emerald-700">{{ \App\Models\QuoteRequest::STATUS_LABELS[$quoteRequest->status] }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    @foreach ($removedPortalLinks as $event)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">{{ $event->account?->apartment?->name }} apartmanındaki bir hesap bağlantınız, yanlış bağlantı olarak kaldırıldı.</p>
            <p class="mt-1">{{ $event->created_at->format('d.m.Y H:i') }} · Gerekçe: {{ $event->reason }}</p>
            <p class="mt-1">AidatCep hesabınız ve diğer dairelere erişiminiz devam eder.</p>
        </div>
    @endforeach
    @if ($apartments->isNotEmpty())
        @php
            $canRequestQuota = ! $canCreateApartment && (! $latestQuotaRequest || $latestQuotaRequest->resolved_at);
        @endphp
        <section class="mb-8" aria-labelledby="managed-apartments-title">
            <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 id="managed-apartments-title" class="text-2xl font-bold text-slate-950">Yönettiğim apartmanlar</h1>
                    @if ($apartmentLimit !== null && $canCreateApartment)
                        <p class="mt-1 text-sm text-slate-600">{{ $apartmentLimit - $apartmentCount }} apartman daha oluşturabilirsiniz.</p>
                    @elseif ($canRequestQuota)
                        <p class="mt-1 text-sm text-slate-600">
                            Ek apartman oluşturma hakkı için
                            <button type="button" aria-haspopup="dialog" aria-controls="apartment-quota-request-dialog" onclick="document.getElementById('apartment-quota-request-dialog').showModal()" class="font-medium text-emerald-800 underline hover:text-emerald-900">AidatCep ile iletişime geçin</button>.
                        </p>
                    @endif
                </div>
                @if ($canCreateApartment)
                    <a href="{{ route('subscriber.apartments.create') }}" class="inline-flex rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">Yeni Apartman Oluştur</a>
                @endif
            </div>
            @if ($latestQuotaRequest)
                <p class="mb-4 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
                    <strong>Ek apartman hakkı talebiniz</strong> · {{ $latestQuotaRequest->resolved_at ? 'Sonuçlandırıldı' : 'İnceleniyor' }}
                </p>
            @endif
            @if ($canRequestQuota)
                @php
                    $draftApartmentCount = old('additional_apartments', 1);
                    $draftQuotaMessage = old('quota_message');
                @endphp
                <dialog id="apartment-quota-request-dialog" aria-labelledby="apartment-quota-request-title" class="m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/50 sm:p-6">
                    <h2 id="apartment-quota-request-title" class="text-lg font-semibold text-slate-950">Ek apartman hakkı talep edin</h2>
                    <form method="POST" action="{{ route('subscriber.apartment-quota-requests.store') }}" class="mt-4 space-y-3">
                        @csrf
                        <div>
                            <label for="additional-apartments" class="block text-sm font-medium text-slate-700">Ek apartman sayısı</label>
                            <input id="additional-apartments" name="additional_apartments" type="number" min="1" max="1000" value="{{ is_scalar($draftApartmentCount) ? $draftApartmentCount : '' }}" required class="mt-1 w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @error('additional_apartments')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="quota-message" class="block text-sm font-medium text-slate-700">Mesajınız</label>
                            <textarea id="quota-message" name="quota_message" rows="3" maxlength="1000" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ is_string($draftQuotaMessage) ? $draftQuotaMessage : '' }}</textarea>
                            @error('quota_message')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="button" onclick="this.closest('dialog').close()" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
                            <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Talebi gönder</button>
                        </div>
                    </form>
                </dialog>
                @if ($errors->hasAny(['additional_apartments', 'quota_message']))
                    <script>document.getElementById('apartment-quota-request-dialog').showModal();</script>
                @endif
            @endif
            @include('subscriber.partials.apartment-cards', ['showDetails' => true])
        </section>
    @elseif ($residenceAccounts->isEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8" aria-labelledby="empty-panel-title">
            <h1 id="empty-panel-title" class="text-2xl font-bold text-slate-950">Abone Paneli</h1>
            @if (! $hasPendingLegalConsent && $showApartmentCreate && $pendingQuoteRequests->isEmpty())
                <div id="first-apartment-setup" class="mt-5 grid gap-6 rounded-xl border border-emerald-200 bg-emerald-50 p-5 sm:p-6 lg:grid-cols-2">
                    <div>
                        <h2 class="text-lg font-semibold text-emerald-950">İlk apartmanınızı oluşturun</h2>
                        <p class="mt-2 text-sm leading-relaxed text-emerald-900">
                            @if ($apartmentLimit !== null && $apartmentCount < $apartmentLimit)
                                Ücretsiz olarak <strong>{{ $apartmentLimit - $apartmentCount }} apartman</strong> oluşturabilirsiniz.
                            @endif
                            İlk apartmanınızı ekleyerek AidatCep’i kullanmaya başlayın.
                        </p>
                        <a href="{{ route('subscriber.apartments.create') }}" class="mt-4 inline-flex rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">Apartman Oluştur</a>
                    </div>
                    <div class="border-t border-emerald-200 pt-4 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">
                        <h3 class="text-sm font-semibold text-emerald-950">Kurulumda sizi neler bekliyor?</h3>
                        <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm leading-relaxed text-emerald-900">
                            <li>Apartman bilgilerini ve daire sayısını girin.</li>
                            <li>Yönetici bilgilerinizi tamamlayın.</li>
                        </ol>
                    </div>
                </div>
            @else
                <p class="mt-2 text-sm text-slate-600">Henüz yönettiğiniz bir apartman bulunmuyor.</p>
                @if (! $canCreateApartment && ($apartmentCount ?? 0) === 0)
                    <a href="{{ route('profile.edit') }}#apartment-management" class="mt-3 inline-flex text-sm font-semibold text-emerald-800 underline">Apartman yönetimi için destek alın</a>
                @elseif ($pendingQuoteRequests->isNotEmpty() && $showApartmentCreate)
                    <a href="{{ route('subscriber.apartments.create') }}" class="mt-3 inline-flex text-sm font-semibold text-emerald-800 underline">Yeni Apartman Oluştur</a>
                @endif
            @endif
        </section>
    @endif

    @if ($residenceAccounts->isNotEmpty())
        <section>
            <h2 class="text-lg font-bold text-slate-950">Dairelerim</h2>
            <p class="mt-1 text-sm text-slate-500">Güncel ve geçmiş daire hesaplarınız.</p>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                @foreach ($residenceAccounts as $account)
                    <article class="rounded-2xl bg-white p-5 shadow-sm">
                        <p class="text-sm font-semibold text-slate-500">{{ $account->apartment->name }}</p>
                        <h3 class="mt-1 text-lg font-bold text-slate-950">
                            @if ($account->unit)
                                Daire {{ str_pad($account->unit->unit_no, 2, '0', STR_PAD_LEFT) }}
                            @else
                                {{ $account->name }}
                            @endif
                        </h3>
                        <p class="mt-1 text-sm text-slate-500">{{ $account->residence_status_label }}</p>
                        @if ($account->residenceHasEnded())
                            <p class="mt-1 text-xs text-slate-500">{{ $account->residence_started_at?->format('d.m.Y') ?? '—' }} – {{ $account->account_end_date?->format('d.m.Y') ?? '—' }}</p>
                        @endif
                        @if ($account->portalIsSuspended())
                            <p class="mt-2 text-sm font-semibold text-amber-700">Erişim geçici durduruldu · {{ $account->portal_suspended_until->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</p>
                            <p class="mt-1 text-sm text-amber-800">Gerekçe: {{ $account->portal_suspension_reason }}</p>
                        @endif
                        <form method="POST" action="{{ route('current-apartment.update') }}" class="mt-4">
                            @csrf
                            <input type="hidden" name="apartment_id" value="{{ $account->apartment_id }}">
                            <input type="hidden" name="destination" value="dairem">
                            <input type="hidden" name="account_id" value="{{ $account->id }}">
                            <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Daire durumum</button>
                        </form>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
@endsection
