@extends('layouts.app')
@section('title', 'Abonelikler')
@section('content')
    <h1 class="text-2xl font-bold text-slate-900">Abonelikler</h1>
    <p class="mt-1 text-sm text-slate-500">Apartman ve üye hesabına bağlı kalıcı abonelikler.</p>
    <form method="GET" class="my-5 flex flex-wrap gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <input name="search" aria-label="Abonelik ara" value="{{ $search }}" placeholder="ABN numarası, üye veya apartman" class="w-full rounded-lg border-slate-300 sm:w-80">
        <select name="product" aria-label="Ürün" class="rounded-lg border-slate-300">
            <option value="">Tüm ürünler</option>
            @foreach (\App\Models\UserSubscription::PRODUCT_LABELS as $code => $label)
                <option value="{{ $code }}" @selected($product === $code)>{{ $code === \App\Models\UserSubscription::PRODUCT_APARTMENT ? 'Apartman Aboneliği' : $label }}</option>
            @endforeach
        </select>
        <select name="state" aria-label="Abonelik durumu" class="rounded-lg border-slate-300">
            <option value="">Tüm durumlar</option>
            @foreach (\App\Support\PermanentSubscriptionOverview::STATES as $code => $label)
                <option value="{{ $code }}" @selected($state === $code)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Filtrele</button>
        @if ($search || $product || $state)
            <a href="{{ route('admin.managers.index') }}" class="px-2 py-2 text-sm text-slate-600">Temizle</a>
        @endif
    </form>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-slate-600"><tr>
                @foreach (['Abonelik', 'Hizmet kapsamı', 'Müşteri', 'Bitiş tarihi', 'Durum', 'İşlem'] as $heading)
                    <th class="px-4 py-3 font-semibold">{{ $heading }}</th>
                @endforeach
            </tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($subscriptions as $row)
                    @php($record = $row['record'])
                    @php($info = $row['overview'])
                    <tr class="align-top hover:bg-slate-50">
                        <td class="px-4 py-4"><a class="font-mono font-semibold text-emerald-700" href="{{ route('admin.subscriptions.show', $record) }}">{{ $record->subscription_no }}</a><p class="mt-1 text-xs text-slate-600">{{ $record->productLabel() }}</p></td>
                        <td class="px-4 py-4">
                            <p>{{ $record->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT ? '5 apartmana kadar yönetim' : $record->displayApartmentName() }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $info['period']?->started_at?->format('d.m.Y') ?? '—' }} – {{ $info['period']?->expires_at?->format('d.m.Y') ?? '—' }}</p>
                        </td>
                        <td class="px-4 py-4">{{ $info['customer']?->name ?: '—' }}<p class="mt-1 text-xs text-slate-500">{{ $info['customer']?->email }}</p></td>
                        <td class="whitespace-nowrap px-4 py-4">{{ $info['period']?->expires_at?->format('d.m.Y') ?? '—' }}</td>
                        <td class="px-4 py-4"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-700">{{ $info['label'] }}</span>
                            @if ($info['current'] && $info['pending'])<p class="mt-2 text-xs text-amber-700">Yenileme ödemesi bekleniyor</p>@endif
                        </td>
                        <td class="px-4 py-4"><a class="font-semibold text-emerald-700" href="{{ route('admin.subscriptions.show', $record) }}">Detay</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Abonelik bulunamadı.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-5">{{ $subscriptions->links() }}</div>
    @include('admin.subscriptions.legacy')
@endsection
