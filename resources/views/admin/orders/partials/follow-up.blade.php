@php
    $needsReview = $order->paymentAttempts->contains('review_required', true) || (bool) $order->has_payment_review;
    $latestAttempt = $order->paymentAttempts->sortByDesc('id')->first();
    [$followUpTitle, $followUpText] = match (true) {
        $order->trashed() => ['Geçmiş kayıt', 'Sipariş pasif silinmiş. Ödeme geçmişini inceleyebilirsiniz.'],
        $needsReview => ['Ödeme incelemesi gerekli', 'Ödeme sonucu kontrol edilmeli. Manuel onay veya tekrar tahsilat yapmayın.'],
        $latestAttempt?->status === 'unknown' => ['Ödeme sonucu belirsiz', 'Sağlayıcı sonucunu kontrol edin; tekrar tahsilat yapmayın.'],
        $order->checkout_abandoned_at !== null => ['Tamamlanmamış işlem', 'Ödeme girişimlerini ve varsa son sağlayıcı sonucunu inceleyin.'],
        $order->status === \App\Models\UserSubscription::STATUS_CANCELLED => ['Sipariş iptal edilmiş', 'Tahsilat varsa iade veya düzeltme ihtiyacını ayrıca kontrol edin.'],
        $order->isPending() && $order->payment_method === 'kredi_kartı' => ['Kart ödemesi bekleniyor', 'Hizmet, doğrulanmış sağlayıcı bildirimiyle etkinleştirilir.'],
        $order->isPending() && (bool) ($order->receipt_path || $order->receipt_reference) => ['Dekont kontrolü gerekli', 'Banka hareketini doğruladıktan sonra sipariş kararı verin.'],
        $order->isPending() => ['Ödeme bekleniyor', 'Tahsilatı doğrulamadan siparişi onaylamayın.'],
        $order->payments->isEmpty() => ['Tahsilat kaydı bulunamadı', 'Onaylı siparişin ödeme geçmişini kontrol edin.'],
        ! $order->invoice => ['Fatura takibi gerekli', 'Tahsilat mevcut. Faturalama uygunluğunu ve fatura bilgilerini kontrol edin.'],
        default => ['Fatura kaydı mevcut', 'Fatura takibinden düzenleme ve gönderim durumunu kontrol edebilirsiniz.'],
    };
@endphp
<p class="text-sm font-semibold {{ $needsReview ? 'text-amber-800' : 'text-slate-800' }}">{{ $followUpTitle }}</p>
<p class="mt-1 text-xs text-slate-500">{{ $followUpText }}</p>
