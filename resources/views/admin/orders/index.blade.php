@extends('layouts.app')

@section('title', 'Siparişler')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
        <h1 class="text-2xl font-bold text-slate-900">Siparişler</h1>
        <p class="text-sm text-slate-500">Üye, hizmet kapsamı, ödeme ve fatura takibini tek yerden yönetin.</p>
        </div>
        <a href="{{ route('admin.order-invoices.xml.create') }}" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Satış XML gir</a>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-4">
        <form method="GET" action="{{ route('admin.orders.index') }}" class="flex flex-wrap items-center gap-3">
            <input aria-label="Sipariş ara" type="text" name="search" value="{{ $search }}" placeholder="Sipariş no, apartman, üye veya fatura alıcısı" class="w-full rounded-xl border border-slate-300 px-4 py-2 text-sm sm:w-80">
            <select aria-label="Sipariş durumu" name="status" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm">
                <option value="">Sipariş: Tümü</option>
                <option value="pending" @selected($status === 'pending')>Bekliyor</option>
                <option value="active" @selected($status === 'active')>Onaylandı</option>
                <option value="cancelled" @selected($status === 'cancelled')>İptal</option>
                <option value="abandoned" @selected($status === 'abandoned')>Yarım bırakıldı</option>
                <option value="deleted" @selected($status === 'deleted')>Pasif silinenler</option>
            </select>
            <select aria-label="Ödeme durumu" name="payment" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm">
                <option value="">Ödeme: Tümü</option>
                <option value="collected" @selected($payment === 'collected')>Tahsil edildi</option>
                <option value="pending" @selected($payment === 'pending')>Bekliyor</option>
                <option value="unpaid" @selected($payment === 'unpaid')>Ödenmedi</option>
            </select>
            <select name="product" aria-label="Sipariş ürünü" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm">
                <option value="">Ürün: Tümü</option>
                @foreach (\App\Models\UserSubscription::PRODUCT_LABELS as $code => $label)
                    <option value="{{ $code }}" @selected($product === $code)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Ara</button>
            @if ($search !== '' || $status !== '' || $payment !== '' || $product !== '')
                <a href="{{ route('admin.orders.index') }}" class="text-sm font-semibold text-slate-600 hover:text-slate-800">Temizle</a>
            @endif
        </form>
    </div>

    <p class="mb-3 text-sm text-slate-500">{{ $orders->total() }} sipariş bulundu. En yeni siparişler önce gösterilir.</p>
    <div class="space-y-3 xl:hidden">
        @forelse ($orders as $order)
            <article class="rounded-xl border border-slate-200 bg-white px-3 py-2">
                <div class="flex flex-wrap items-baseline gap-2">
                    <a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-semibold text-emerald-700">{{ $order->order_number ?: '—' }}</a>
                    <p class="text-xs text-slate-500">{{ $order->created_at?->format('d.m.Y') ?? '—' }}</p>
                    <p class="text-sm text-slate-700">{{ number_format((float) $order->price, 2, ',', '.') }} ₺</p>
                </div>
                <div class="mt-3 border-t border-slate-100 pt-3">@include('admin.orders.partials.customer')</div>
                <p class="mt-2 text-sm font-medium text-slate-700">@include('admin.orders.partials.service-summary')</p>
                <p class="mt-1 text-xs text-slate-500">@include('admin.orders.partials.short-scope')</p>
                <p class="mt-2 text-xs text-slate-500">{{ match ($order->payment_method) { 'kredi_kartı' => 'Kredi kartı', 'havale' => 'Havale / EFT', 'nakit' => 'Nakit', default => 'Yöntem belirtilmedi' } }} · Tahsilat: {{ number_format((float) $order->collected_total, 2, ',', '.') }} ₺</p>
                <p class="mt-1 text-sm text-slate-600">
                    @include('admin.orders.partials.invoice-action', ['order' => $order])
                    <a href="{{ route('admin.orders.show', $order) }}" class="font-semibold text-emerald-700 hover:text-emerald-800">Detay</a>


                </p>
                <div class="mt-1 flex flex-wrap gap-2">
                    @include('admin.orders.partials.badges', ['order' => $order])
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500">Sipariş yok.</div>
        @endforelse
    </div>

    <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white xl:block">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold text-slate-700">Tarih</th>
                    <th class="px-4 py-3 text-left font-semibold text-slate-700">Sipariş</th>
                    <th class="px-4 py-3 text-left font-semibold text-slate-700">Üye</th>
                    <th class="px-4 py-3 text-left font-semibold text-slate-700">Tutar / ödeme</th>
                    <th class="px-4 py-3 text-left font-semibold text-slate-700">Durum</th>
                    <th class="px-4 py-3 text-right font-semibold text-slate-700">İşlem</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse ($orders as $order)
                    <tr class="hover:bg-slate-50">
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                            <div>{{ $order->created_at?->format('d.m.Y') ?? '—' }}</div>
                            <div class="mt-1 text-xs text-slate-500">{{ $order->created_at?->format('H:i') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-semibold text-emerald-700">{{ $order->order_number ?: '—' }}</a>
                            <div class="text-xs text-slate-500">@include('admin.orders.partials.service-summary', ['order' => $order])</div>
                            <div class="mt-1 text-xs text-slate-500">@include('admin.orders.partials.short-scope')</div>
                        </td>
                        <td class="px-4 py-3">@include('admin.orders.partials.customer')</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-700">
                            <p class="font-semibold">{{ number_format((float) $order->price, 2, ',', '.') }} ₺</p>
                            <p class="mt-1 text-xs text-slate-500">{{ match ($order->payment_method) { 'kredi_kartı' => 'Kredi kartı', 'havale' => 'Havale / EFT', 'nakit' => 'Nakit', default => 'Yöntem belirtilmedi' } }}</p>
                            <p class="text-xs text-slate-500">Tahsilat: {{ number_format((float) $order->collected_total, 2, ',', '.') }} ₺</p>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @include('admin.orders.partials.badges', ['order' => $order])
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @include('admin.orders.partials.invoice-action', ['order' => $order])
                            <a href="{{ route('admin.orders.show', $order) }}" class="text-sm font-semibold text-emerald-600 hover:text-emerald-700">Detay</a>

                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-slate-500">Sipariş yok.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $orders->links() }}</div>

    @foreach ($orders as $order)
        @if ($order->can_invoice)
            @include('admin.orders.partials.invoice-modal', ['order' => $order, 'modalId' => 'invoice-order-modal-'.$order->id])
        @endif
    @endforeach

@endsection
