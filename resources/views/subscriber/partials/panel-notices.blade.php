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
