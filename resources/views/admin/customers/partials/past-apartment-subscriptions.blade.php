@if ($pastApartmentSubscriptions->isNotEmpty())
    <details id="customer-past-apartments" class="mt-5 rounded-xl border border-slate-200 bg-white">
        <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900">Geçmiş apartman abonelikleri <span class="ml-1 text-sm font-normal text-slate-500">({{ $pastApartmentSubscriptions->count() }})</span></summary>
        <div class="border-t border-slate-100 px-5 pb-5">
            <p class="my-4 text-sm text-slate-500">Müşterinin yöneticiliği sona eren apartmanlar. Güncel yönetim hakkı sağlamaz; geçmiş sipariş ve belgeler müşterinin kayıtlarında kalır.</p>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-slate-600"><tr><th class="px-4 py-3 font-semibold">Apartman / Abonelik No</th><th class="px-4 py-3 font-semibold">Geçmiş yönetim dönemleri</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($pastApartmentSubscriptions as $row)
                            <tr class="align-top">
                                <td class="px-4 py-4"><p class="font-medium text-slate-900">{{ $row['name'] }}</p><p class="mt-1 font-mono text-xs text-slate-500">{{ $row['subscription']?->subscription_no ?: '—' }}</p></td>
                                <td class="px-4 py-4">@include('admin.customers.partials.management-periods', ['row' => $row])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </details>
@endif
