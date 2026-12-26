@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @if(!isset($pdfMode))
    <div class="report-header mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="report-header-copy">
            <div class="flex items-center gap-2 text-sm text-slate-400 mb-1">
                <a href="{{ route('reports.index') }}" class="hover:text-slate-600">Raporlar</a>
                <span>/</span>
                <span class="text-slate-600">Yıllık Gider Dağılımı</span>
            </div>
            <h1 class="text-2xl font-bold text-slate-950">Yıllık Gider Dağılımı</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $apartment->name }} — {{ $year }}</p>
        </div>
        <div class="report-header-actions flex flex-wrap justify-end gap-2">
            @include('reports._export-buttons', [
                'excelUrl' => route('reports.budget.export', ['type'=>'excel', 'year'=>$year]),
                'pdfUrl' => route('reports.budget.export', ['type'=>'pdf', 'year'=>$year]),
            ])
            @include('reports._back-button')
        </div>
    </div>

    {{-- Yıl Seçici --}}
    <form method="GET" action="{{ route('reports.budget') }}" class="report-filter mb-5 bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs text-slate-500 mb-1">Yıl</label>
            <select name="year" class="rounded-xl border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-300">
                @foreach($availableYears as $y)
                    <option value="{{ $y }}" @selected($y == $year)>{{ $y }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Görüntüle</button>
    </form>
    @endif

    {{-- Özet --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <p class="text-xs text-slate-500 mb-1">Toplam Gerçekleşen Gider</p>
            <p class="text-2xl font-bold text-red-500">{{ number_format($totalActual, 2, ',', '.') }} ₺</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <p class="text-xs text-slate-500 mb-1">Kategori Sayısı</p>
            <p class="text-2xl font-bold text-slate-800">{{ $rows->count() }}</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Kategori</th>
                        <th class="px-4 py-3 text-right font-semibold">Gerçekleşen Gider</th>
                        <th class="px-4 py-3 text-right font-semibold">Pay %</th>
                        <th class="px-4 py-3 text-left font-semibold w-48">Dağılım</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($rows as $row)
                        @php $pct = $totalActual > 0 ? ($row['actual'] / $totalActual) * 100 : 0; @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium text-slate-800">{{ $row['category'] }}</td>
                            <td class="px-4 py-3 text-right text-slate-700">{{ number_format($row['actual'], 2, ',', '.') }} ₺</td>
                            <td class="px-4 py-3 text-right text-slate-500">{{ number_format($pct, 1) }}%</td>
                            <td class="px-4 py-3">
                                <div class="w-full bg-slate-100 rounded-full h-2">
                                    <div class="bg-amber-400 h-2 rounded-full" style="width: {{ min($pct, 100) }}%"></div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">Bu yıl için gider kaydı bulunamadı.</td></tr>
                    @endforelse
                </tbody>
                @if($rows->count())
                <tfoot class="bg-slate-50 border-t-2 border-slate-200">
                    <tr>
                        <td class="px-4 py-3 font-bold text-slate-700">TOPLAM</td>
                        <td class="px-4 py-3 text-right font-bold text-red-500">{{ number_format($totalActual, 2, ',', '.') }} ₺</td>
                        <td class="px-4 py-3 text-right font-bold text-slate-600">100%</td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
