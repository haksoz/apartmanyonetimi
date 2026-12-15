@extends('layouts.app')
@section('title', 'Siparişlerim')
@section('content_width', 'max-w-none')
@section('content')
    <header class="mb-5">
        <h1 class="text-2xl font-bold text-slate-900">Siparişlerim</h1>
        <p class="mt-1 text-sm text-slate-500">Satın alma ve abonelik uzatma siparişleriniz.</p>
    </header>
    @if (session('status'))
        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif
    <form method="GET" action="{{ route('subscriber.subscriptions.index') }}" class="mb-5 flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <select name="product" aria-label="Ürün" class="w-full rounded-lg border-slate-300 text-sm sm:w-auto">
            <option value="">Tüm ürünler</option>
            @foreach (\App\Models\UserSubscription::PRODUCT_LABELS as $code => $label)
                <option value="{{ $code }}" @selected($productFilter === $code)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="status" aria-label="Sipariş durumu" class="w-full rounded-lg border-slate-300 text-sm sm:w-auto">
            <option value="">Tüm sipariş durumları</option>
            <option value="pending" @selected($statusFilter === 'pending')>Ödeme / onay bekleyen</option>
            <option value="active" @selected($statusFilter === 'active')>Onaylanan</option>
            <option value="cancelled" @selected($statusFilter === 'cancelled')>İptal edilen</option>
        </select>
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Filtrele</button>
        @if ($productFilter !== '' || $statusFilter !== '')
            <a href="{{ route('subscriber.subscriptions.index') }}" class="text-sm font-semibold text-slate-600">Temizle</a>
        @endif
    </form>
    <p class="mb-3 text-xs text-slate-500">{{ $subscriptions->total() }} sipariş · En yeni siparişler önce gösterilir.</p>
    <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white lg:block">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-slate-700"><tr>
                <th class="px-4 py-3 font-semibold">Tarih</th>
                <th class="px-4 py-3 font-semibold">Sipariş</th>
                <th class="px-4 py-3 font-semibold">Hizmet kapsamı</th>
                <th class="px-4 py-3 font-semibold">Tutar</th>
                <th class="px-4 py-3 font-semibold">Durum</th>
                <th class="px-4 py-3 text-right font-semibold">İşlem</th>
            </tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($subscriptions as $subscription)
                    <tr class="align-top hover:bg-slate-50">
                        <td class="whitespace-nowrap px-4 py-4 text-slate-600">{{ $subscription->created_at->format('d.m.Y') }}<p class="mt-1 text-xs text-slate-500">{{ $subscription->created_at->format('H:i') }}</p></td>
                        <td class="px-4 py-4">@include('subscriber.subscriptions.partials.order-identity')</td>
                        <td class="px-4 py-4">@include('subscriber.subscriptions.partials.order-scope')</td>
                        <td class="whitespace-nowrap px-4 py-4">
                            <p class="font-semibold tabular-nums text-slate-900">{{ number_format((float) $subscription->price, 2, ',', '.') }} ₺</p>
                            <p class="mt-1 text-xs text-slate-500">KDV dahil</p>
                            <p class="mt-1 text-xs text-slate-600">{{ match ($subscription->payment_method) { 'kredi_kartı' => 'Kredi kartı', 'havale' => 'Havale / EFT', 'nakit' => 'Nakit', default => '—' } }}</p>
                        </td>
                        <td class="px-4 py-4">@include('subscriber.subscriptions.partials.order-status')</td>
                        <td class="px-4 py-4"><div class="flex flex-wrap justify-end gap-3">@include('subscriber.subscriptions.partials.order-actions')</div></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">{{ $productFilter || $statusFilter ? 'Seçtiğiniz filtrelere uygun sipariş bulunamadı.' : 'Henüz bir siparişiniz bulunmuyor.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="space-y-3 lg:hidden">
        @forelse ($subscriptions as $subscription)
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="mb-2 text-xs text-slate-500">{{ $subscription->created_at->format('d.m.Y H:i') }}</p>
                @include('subscriber.subscriptions.partials.order-identity')
                <div class="mt-3 border-t border-slate-100 pt-3">@include('subscriber.subscriptions.partials.order-scope')</div>
                <p class="mt-3 font-semibold tabular-nums text-slate-900">{{ number_format((float) $subscription->price, 2, ',', '.') }} ₺ <span class="text-xs font-normal text-slate-500">KDV dahil</span></p>
                <p class="mt-1 text-xs text-slate-600">{{ match ($subscription->payment_method) { 'kredi_kartı' => 'Kredi kartı', 'havale' => 'Havale / EFT', 'nakit' => 'Nakit', default => '—' } }}</p>
                <div class="mt-3">@include('subscriber.subscriptions.partials.order-status')</div>
                <div class="mt-4 flex flex-wrap gap-4">@include('subscriber.subscriptions.partials.order-actions')</div>
            </article>
        @empty
            <p class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-500">{{ $productFilter || $statusFilter ? 'Seçtiğiniz filtrelere uygun sipariş bulunamadı.' : 'Henüz bir siparişiniz bulunmuyor.' }}</p>
        @endforelse
    </div>
    <div class="mt-5">{{ $subscriptions->links() }}</div>
        @php
            $paymentErrors = $errors->has('reference_code') || $errors->has('receipt') || $errors->has('payment_info');
            $openPaymentModal = (int) session('payment_modal');
        @endphp
        @foreach ($subscriptions as $subscription)
            @if ($subscription->status === App\Models\UserSubscription::STATUS_PENDING && ! $subscription->hasPaymentProof() && $subscription->payment_method !== 'kredi_kartı')
                @include('subscriber.subscriptions.partials.payment-info-modal', [
                    'subscription' => $subscription,
                    'open' => $paymentErrors && $openPaymentModal === $subscription->id,
                ])
            @endif
        @endforeach
@endsection
