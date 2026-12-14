@php
        $legacyRows = $legacyItems->getCollection()->map(function ($item) {
            $owners = $item->apartment?->members ?? collect();
            $planLabel = match ($item->plan) {
                \App\Models\SubscriptionItem::PLAN_PAID => 'Ücretli',
                \App\Models\SubscriptionItem::PLAN_FREE => 'Ücretsiz',
                default => '—',
            };
            $proofSent = filled($item->subscription?->receipt_path) || filled($item->subscription?->receipt_reference);
            $statusLabel = match (true) {
                $item->status === \App\Models\SubscriptionItem::STATUS_PENDING && $proofSent => 'Onay bekliyor',
                $item->status === \App\Models\SubscriptionItem::STATUS_PENDING => 'Ödeme bekliyor',
                $item->status === \App\Models\SubscriptionItem::STATUS_ACTIVE => 'Aktif',
                $item->status === \App\Models\SubscriptionItem::STATUS_CANCELLED => 'İptal',
                default => '—',
            };
            $started = $item->started_at?->format('d.m.Y') ?? '—';
            $expires = $item->expires_at?->format('d.m.Y') ?? '—';
            $period = match (true) {
                $started === '—' && $expires === '—' => '—',
                $expires === '—' => $started,
                $started === '—' => $expires,
                default => $started.' - '.$expires,
            };

            return [
                'apartment_name' => $item->apartment?->name ?? $item->apartment_name,
                'subscription_no' => '—',
                'managers' => $owners->pluck('name')->join(', ') ?: '—',
                'plan' => $planLabel,
                'period' => $period,
                'status' => $statusLabel,
                'pending' => false,
                'order_number' => $item->subscription?->order_number ?? '—',
                'detail_url' => route('admin.subscription-items.show', $item),
            ];
        });
@endphp
    @if ($legacyItems->isNotEmpty())
        <h2 class="mt-10 text-lg font-semibold text-slate-900">Eski kayıtlar</h2>
        <p class="mt-1 text-sm text-slate-500">Kalıcı aboneliğe bağlı olmayan eski dönemler. Yeni abonelik gibi değerlendirilmez.</p>

        <div class="mt-4 space-y-2 md:hidden">
            @foreach ($legacyRows as $row)
                <article class="rounded-xl border border-slate-200 bg-white px-3 py-2">
                    <div class="flex flex-wrap items-baseline gap-2">
                        <p class="font-semibold text-slate-900">{{ $row['apartment_name'] }}</p>
                        <p class="text-sm text-slate-600">{{ $row['subscription_no'] }}</p>
                        <p class="text-sm text-slate-600">{{ $row['managers'] }}</p>
                    </div>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $row['period'] }}
                        <span class="text-slate-300"> · </span>
                        {{ $row['order_number'] }}
                        <span class="text-slate-300"> · </span>
                        <a href="{{ $row['detail_url'] }}" class="font-semibold text-emerald-700 hover:text-emerald-800">Detay</a>
                    </p>
                    <div class="mt-1 flex flex-wrap items-center gap-1">
                        @include('admin.managers.partials.plan-badge', ['plan' => $row['plan']])
                        @include('admin.managers.partials.status-badges', ['status' => $row['status'], 'pending' => false])
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-4 hidden overflow-hidden rounded-xl border border-slate-200 bg-white md:block">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">Apartman / Abonelik No</th>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">Güncel yönetici</th>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">Plan</th>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">Başlangıç / Bitiş</th>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">Durum</th>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">Sipariş no</th>
                        <th class="px-4 py-3 text-right font-semibold text-slate-700">İşlem</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach ($legacyRows as $row)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ $row['apartment_name'] }}</div>
                                <div class="text-xs text-slate-500">{{ $row['subscription_no'] }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ $row['managers'] }}</td>
                            <td class="px-4 py-3">
                                @include('admin.managers.partials.plan-badge', ['plan' => $row['plan']])
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ $row['period'] }}</td>
                            <td class="px-4 py-3">
                                @include('admin.managers.partials.status-badges', ['status' => $row['status'], 'pending' => false])
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ $row['order_number'] }}</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ $row['detail_url'] }}" class="text-sm font-semibold text-emerald-600 hover:text-emerald-700">Detay</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-6">{{ $legacyItems->links() }}</div>
    @endif
