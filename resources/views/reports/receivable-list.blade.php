@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @if(!isset($pdfMode))
    <div class="report-header mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="report-header-copy">
            <div class="flex items-center gap-2 text-sm text-slate-400 mb-1">
                <a href="{{ route('reports.index') }}" class="hover:text-slate-600">Raporlar</a>
                <span>/</span>
                <span class="text-slate-600">Alacak Listesi</span>
            </div>
            <h1 class="text-2xl font-bold text-slate-950">Alacak Listesi</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $apartment->name }} — Yönetimden alacağı olan hesaplar; tedarikçi alacakları ve malik/kiracı fazla ödemeleri.</p>
        </div>
        <div class="report-header-actions flex flex-wrap justify-end gap-2">
            @include('reports._export-buttons', [
                'excelUrl' => route('reports.receivable-list.export', array_merge(['type'=>'excel'], request()->query())),
                'pdfUrl' => route('reports.receivable-list.export', array_merge(['type'=>'pdf'], request()->query())),
            ])
            @include('reports._back-button')
        </div>
    </div>

    {{-- Filtreler --}}
    <form method="GET" action="{{ route('reports.receivable-list') }}" class="report-filter mb-5 bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs text-slate-500 mb-1">Hesap Türü</label>
            <select name="account_type" class="rounded-xl border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-300">
                <option value="all" @selected($filterAccountType === 'all')>Tümü</option>
                <option value="supplier" @selected($filterAccountType === 'supplier')>Tedarikçi</option>
                <option value="owner"    @selected($filterAccountType === 'owner')>Kat Maliki</option>
                <option value="tenant"   @selected($filterAccountType === 'tenant')>Kiracı</option>
            </select>
        </div>
        <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Görüntüle</button>
    </form>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Daire</th>
                        <th class="px-4 py-3 text-left font-semibold">Hesap Adı</th>
                        <th class="px-4 py-3 text-left font-semibold">Tür</th>
                        <th class="px-4 py-3 text-right font-semibold">Alacak</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($accounts as $account)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 text-slate-600">{{ $account->unit?->unit_no ?? '-' }}</td>
                            <td class="px-4 py-3 font-medium text-slate-800">{{ $account->name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $account->type_label }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-blue-600">{{ number_format($account->total_receivable, 2, ',', '.') }} ₺</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">Alacak kaydı bulunamadı.</td></tr>
                    @endforelse
                </tbody>
                @if($accounts->count())
                <tfoot class="bg-slate-50 border-t-2 border-slate-200">
                    <tr>
                        <td colspan="3" class="px-4 py-3 font-bold text-slate-700">TOPLAM ALACAK</td>
                        <td class="px-4 py-3 text-right font-bold text-blue-600">{{ number_format($accounts->sum('total_receivable'), 2, ',', '.') }} ₺</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
