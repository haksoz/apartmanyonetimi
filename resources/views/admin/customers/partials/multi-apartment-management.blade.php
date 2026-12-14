@php
    $displayOrder = $multiApartmentCurrent ?? $multiApartmentNext ?? $multiApartmentPending ?? $multiApartmentLastPaid;
    $status = match (true) {
        $multiApartmentCurrent !== null => 'Aktif',
        $multiApartmentNext !== null => 'Başlangıç bekleniyor',
        $multiApartmentPending !== null => 'Ödeme bekleniyor',
        default => 'Sona erdi',
    };
@endphp

@if ($displayOrder)
    <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="customer-multi-apartment-title">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="customer-multi-apartment-title" class="text-lg font-semibold text-slate-950">Çoklu Apartman Yönetimi</h2>
                <p class="mt-1 text-sm font-medium {{ $multiApartmentCurrent ? 'text-emerald-800' : 'text-slate-600' }}">{{ $status }}</p>
            </div>
            <a href="{{ route('admin.orders.show', $displayOrder) }}" class="text-sm font-semibold text-emerald-700 underline">
                Sipariş detayı{{ $displayOrder->order_number ? ' · '.$displayOrder->order_number : '' }}
            </a>
        </div>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-slate-500">Aktif apartman kullanımı</dt>
                <dd class="font-semibold text-slate-900">{{ $activeApartmentCount }}{{ $apartmentLimit !== null ? ' / '.$apartmentLimit : '' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Abonelik hakkı</dt>
                <dd class="font-semibold text-slate-900">{{ $multiApartmentCurrent ? \App\Support\MultiApartmentManagement::LIMIT.' apartman' : '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">El ile tanımlanan limit</dt>
                <dd class="font-semibold text-slate-900">{{ $customer->quotaOverride?->max_apartments ?? '—' }}</dd>
            </div>
            @if (! $displayOrder->isPending())
                <div>
                    <dt class="text-slate-500">{{ $multiApartmentCurrent ? 'Geçerli dönem' : 'Abonelik dönemi' }}</dt>
                    <dd class="font-semibold text-slate-900">{{ $displayOrder->started_at?->format('d.m.Y') ?? '—' }} – {{ $displayOrder->expires_at?->format('d.m.Y') ?? '—' }}</dd>
                </div>
            @endif
        </dl>
        @if ($multiApartmentNext && $multiApartmentNext !== $displayOrder)
            <p class="mt-4 text-sm text-slate-700">
                <strong>Sonraki dönem</strong> · {{ $multiApartmentNext->started_at->format('d.m.Y') }} – {{ $multiApartmentNext->expires_at?->format('d.m.Y') ?? '—' }}
                <a href="{{ route('admin.orders.show', $multiApartmentNext) }}" class="ml-2 font-semibold text-emerald-700 underline">Yenileme siparişi</a>
            </p>
        @endif
        @if ($multiApartmentPending && $multiApartmentPending !== $displayOrder)
            <p class="mt-3 text-sm text-amber-800">
                Ödeme bekleyen sipariş var.
                <a href="{{ route('admin.orders.show', $multiApartmentPending) }}" class="ml-2 font-semibold underline">Sipariş detayı</a>
            </p>
        @endif
    </section>
@endif
