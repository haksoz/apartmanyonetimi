<p class="font-medium text-slate-900">{{ $row['is_account_subscription'] ? $customer->name : $row['name'] }}</p>
@if ($row['is_account_subscription'])
    <p class="mt-1 text-xs text-slate-500">Üye hesabına bağlı</p>
@endif
