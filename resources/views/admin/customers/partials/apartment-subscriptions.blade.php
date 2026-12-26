@php
    $accountProduct = \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT;
    $currentApartmentSubscriptions = $apartmentSubscriptions
        ->filter(fn ($row) => $row['role'] === 'owner' || $row['subscription']?->product_code === $accountProduct)
        ->map(function ($row) use ($accountProduct, $multiApartmentCurrent, $multiApartmentNext, $multiApartmentPending, $multiApartmentLastPaid, $planLabel, $periodText, $subscriptionStatus, $customer) {
            $row['is_account_subscription'] = $row['subscription']?->product_code === $accountProduct;
            $displayOrder = $multiApartmentCurrent ?? $multiApartmentNext ?? $multiApartmentPending ?? $multiApartmentLastPaid ?? $row['period']?->subscription;
            $row['display_plan'] = $row['is_account_subscription'] ? 'Geçmiş kapasite ürünü' : (in_array($row['period']?->plan, ['trial', 'transition'], true) ? $row['period']->usageLabel() : match ($planLabel($row['period']?->plan)) {
                'Ücretli' => \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_APARTMENT],
                'Ücretsiz' => \App\Models\UserSubscription::BASIC_LABEL,
                default => $planLabel($row['period']?->plan),
            });
            $row['display_period'] = $row['is_account_subscription']
                ? (! $displayOrder ? '—' : ($displayOrder->isPending() ? 'Ödeme onayından sonra kesinleşir' : ($displayOrder->started_at?->format('d.m.Y').' - '.$displayOrder->expires_at?->format('d.m.Y'))))
                : $periodText($row['period']);
            $row['display_status'] = $row['is_account_subscription'] ? match (true) {
                $multiApartmentCurrent !== null => 'Aktif',
                $multiApartmentNext !== null => 'Başlangıç bekleniyor',
                $multiApartmentPending !== null => $multiApartmentPending->hasPaymentProof() ? 'Onay bekliyor' : 'Ödeme bekliyor',
                $displayOrder?->status === 'cancelled' => 'İptal',
                $multiApartmentLastPaid !== null => 'Sona erdi',
                default => 'Henüz etkinleşmedi',
            } : ($row['subscription'] ? $subscriptionStatus($row['subscription']->status) : '—');
            if (! $row['is_account_subscription'] && $row['apartment'] && $row['role'] === 'owner') {
                if (! app(\App\Support\ManagementCapacity::class)->allows($customer, $row['apartment'])) {
                    $row['display_status'] = 'Yönetim kısıtlı';
                    $row['display_plan'] = 'Plus yenilenmeli';
                } elseif ($row['period']?->isCovering()) {
                    $row['display_status'] = $row['period']->usageLabel();
                }
            }
            if ($row['is_account_subscription']) $row['name'] = 'AidatCep Çoklu Yönetim';
            return $row;
        });
    $pastApartmentSubscriptions = $apartmentSubscriptions->filter(fn ($row) => $row['subscription']?->product_code !== $accountProduct && $row['role'] !== 'owner' && $row['management_history']->isNotEmpty());
@endphp
<section id="customer-apartments" class="mt-6">
    <h2 class="text-lg font-semibold text-slate-900">Abonelikler</h2>
    <div class="mt-3 space-y-3 md:hidden">
        @forelse ($currentApartmentSubscriptions as $row)
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="font-mono font-semibold text-slate-900">{{ $row['subscription']?->subscription_no ?: '—' }}</p>
                <p class="mt-1 text-sm text-slate-600">{{ $row['subscription']?->productLabel() ?? \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_APARTMENT] }}</p>
                <div class="mt-3">@include('admin.customers.partials.subscription-binding', ['row' => $row])</div>
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-xs text-slate-500">Kullanım planı</dt><dd class="mt-1 font-medium text-slate-700">{{ $row['display_plan'] }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Kullanım dönemi</dt><dd class="mt-1 text-slate-700">{{ $row['display_period'] }}</dd></div>
                </dl>
                <div class="mt-3">@include('admin.managers.partials.status-badges', ['status' => $row['display_status'], 'pending' => false])</div>
                @unless ($row['is_account_subscription'])
                    @include('admin.customers.partials.apartment-subscription-notes', ['row' => $row])
                @endunless
                <div class="mt-3 flex flex-wrap gap-3">@include('admin.customers.partials.apartment-subscription-actions', ['row' => $row])</div>
            </article>
        @empty
            <p class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500">Güncel abonelik ilişkisi bulunmuyor.</p>
        @endforelse
    </div>
    <div class="mt-3 hidden overflow-x-auto rounded-xl border border-slate-200 bg-white md:block">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-slate-700"><tr>
                <th class="px-4 py-3 font-semibold">Abonelik</th>
                <th class="px-4 py-3 font-semibold">Bağlı olduğu</th>
                <th class="px-4 py-3 font-semibold">Kullanım planı</th>
                <th class="px-4 py-3 font-semibold">Kullanım dönemi</th>
                <th class="px-4 py-3 font-semibold">Durum</th>
                <th class="px-4 py-3 text-right font-semibold">İşlem</th>
            </tr></thead>
            <tbody class="divide-y divide-slate-200">
                @forelse ($currentApartmentSubscriptions as $row)
                    <tr class="align-top hover:bg-slate-50">
                        <td class="px-4 py-4">
                            <p class="font-mono font-semibold text-slate-900">{{ $row['subscription']?->subscription_no ?: '—' }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $row['subscription']?->productLabel() ?? \App\Models\UserSubscription::PRODUCT_LABELS[\App\Models\UserSubscription::PRODUCT_APARTMENT] }}</p>
                        </td>
                        <td class="px-4 py-4">@include('admin.customers.partials.subscription-binding', ['row' => $row])</td>
                        <td class="px-4 py-4 font-medium text-slate-700">{{ $row['display_plan'] }}</td>
                        <td class="whitespace-nowrap px-4 py-4 text-slate-700">{{ $row['display_period'] }}</td>
                        <td class="px-4 py-4">
                            @include('admin.managers.partials.status-badges', ['status' => $row['display_status'], 'pending' => false])
                            @unless ($row['is_account_subscription'])
                                @include('admin.customers.partials.apartment-subscription-notes', ['row' => $row])
                            @endunless
                        </td>
                        <td class="px-4 py-4"><div class="flex flex-wrap justify-end gap-3">@include('admin.customers.partials.apartment-subscription-actions', ['row' => $row])</div></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">Güncel abonelik ilişkisi bulunmuyor.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@include('admin.customers.partials.past-apartment-subscriptions')
