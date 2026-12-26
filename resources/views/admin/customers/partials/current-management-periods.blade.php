@include('admin.customers.partials.management-periods', ['managementPeriods' => $row['management_history']->where('is_current', true)])
@if ($row['management_history']->where('is_current', false)->isNotEmpty())
    <details class="mt-2 text-xs text-slate-600">
        <summary class="cursor-pointer font-medium">Önceki yönetim dönemleri</summary>
        <div class="mt-2">@include('admin.customers.partials.management-periods', ['managementPeriods' => $row['management_history']->where('is_current', false)])</div>
    </details>
@endif
