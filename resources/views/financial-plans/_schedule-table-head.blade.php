<thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
    <tr>
        <th scope="col" class="px-5 py-3">{{ $rowLabel }}</th>
        <th scope="col" class="px-5 py-3">Durum</th>
        <th scope="col" class="px-5 py-3">Planlanan Oluşturma</th>
        @if ($showInstallmentColumns ?? false)
            <th scope="col" class="px-5 py-3">Son Ödeme</th>
        @endif
        <th scope="col" class="px-5 py-3 text-right">Borç / Daire</th>
        @if ($showInstallmentColumns ?? false)
            <th scope="col" class="px-5 py-3 text-right">Taksit Tutarı</th>
        @endif
        <th scope="col" class="px-5 py-3 text-right">İşlem</th>
    </tr>
</thead>
