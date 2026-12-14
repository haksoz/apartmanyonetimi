<section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
        <div>
            <h2 class="font-mono text-lg font-bold text-slate-900">{{ $order->order_number ?: 'Sipariş' }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ $order->created_at?->format('d.m.Y H:i') ?? '—' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @include('admin.orders.partials.badges')
            @if ($order->status === \App\Models\UserSubscription::STATUS_CANCELLED)
                @if ($order->cancelled_by === \App\Models\UserSubscription::CANCELLED_BY_CUSTOMER)
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">Müşteri iptal etti</span>
                @elseif ($order->cancelled_by === \App\Models\UserSubscription::CANCELLED_BY_ADMIN)
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">Admin iptal etti</span>
                @endif
            @endif
        </div>
    </header>
    <div class="grid divide-y divide-slate-100 lg:grid-cols-3 lg:divide-x lg:divide-y-0">
        <section class="min-w-0 p-5">
            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Hizmet</h3>
            <p class="font-semibold text-slate-900">{{ $order->productLabel() }}</p>
            <p class="mt-1 text-sm text-slate-600">
                @if ($order->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT)
                    5 apartmana kadar yönetim
                @else
                    @php($cardApartment = $linkedSubscription?->apartment ?? ($order->items->count() === 1 ? $order->items->first()?->apartment : null))
                    @if ($cardApartment)
                        <a href="{{ route('admin.apartments.show', $cardApartment) }}" class="font-medium text-emerald-700">{{ $cardApartment->name }}</a>
                    @else
                        {{ $summaryApartment }}
                    @endif
                @endif
            </p>
            <dl class="mt-4 space-y-3 text-sm">
                <div><dt class="text-xs text-slate-500">Abonelik no</dt><dd class="mt-1 font-mono font-semibold text-emerald-700">
                    @if ($linkedSubscription)
                        <a href="{{ route('admin.subscriptions.show', $linkedSubscription) }}">{{ $linkedSubscription->subscription_no }}</a>
                    @else
                        —
                    @endif
                </dd></div>
                <div><dt class="text-xs text-slate-500">Kullanım dönemi · {{ $cycleLabel ?: '—' }}</dt><dd class="mt-1 text-slate-700">{{ $order->isPending() ? 'Ödeme onayından sonra kesinleşir' : $summaryPeriod }}</dd></div>
            </dl>
        </section>
        <section class="min-w-0 p-5">
            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Müşteri</h3>
            @if ($payer && ! $payer->isAdminPanelUser())
                <a href="{{ route('admin.customers.show', $payer) }}" class="font-semibold text-emerald-700">{{ $payer->name ?: 'Müşteri detayı' }}</a>
            @else
                <p class="font-semibold text-slate-900">{{ $payer?->name ?: '—' }}</p>
            @endif
            @if ($payer?->email)<p class="mt-2 break-all text-sm text-slate-600">{{ $payer->email }}</p>@endif
            @if ($payer?->phone)<p class="mt-1 text-sm text-slate-600">{{ $payer->phone }}</p>@endif
            @if ($order->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT)
                <p class="mt-4 text-xs text-slate-500">Yönetim hakkı bu üyenin hesabına bağlıdır.</p>
            @endif
        </section>
        <section class="min-w-0 p-5">
            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Ödeme</h3>
            <p class="text-2xl font-bold tabular-nums text-slate-900">{{ number_format((float) $order->price, 2, ',', '.') }} ₺</p>
            <p class="mt-1 text-xs text-slate-500">KDV dahil sipariş tutarı</p>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Ödeme yöntemi</dt><dd class="font-medium text-slate-700">{{ $paymentMethodLabel($order->payment_method) }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Tahsil edilen</dt><dd class="font-semibold tabular-nums text-slate-900">{{ number_format((float) $order->payments->sum('amount'), 2, ',', '.') }} ₺</dd></div>
            </dl>
        </section>
    </div>
    <footer class="border-t border-slate-100 bg-slate-50 px-5 py-3">@include('admin.orders.partials.follow-up')</footer>
</section>
