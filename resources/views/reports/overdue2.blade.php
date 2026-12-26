@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @if(!isset($pdfMode))
    <div class="mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-sm text-slate-400 mb-1">
                <a href="{{ route('reports.index') }}" class="hover:text-slate-600">Raporlar</a>
                <span>/</span>
                <span class="text-slate-600">Genel Borç Listesi</span>
            </div>
            <h1 class="text-2xl font-bold text-slate-950">Genel Borç Listesi</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $apartment->name }} — {{ now()->format('d.m.Y') }}</p>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('reports.debt-list.export', array_merge(['type'=>'excel', 'hide_account_names'=>(int) $hideAccountNames], request()->query())) }}"
               class="flex items-center gap-1.5 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                <svg class="w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Excel
            </a>
            <a href="{{ route('reports.debt-list.export', array_merge(['type'=>'pdf', 'hide_account_names'=>(int) $hideAccountNames], request()->query())) }}"
               class="flex items-center gap-1.5 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                PDF
            </a>
            @include('reports._back-button')
        </div>
    </div>

    <form method="GET" action="{{ route('reports.debt-list') }}" id="debt-list-filter-form" class="mb-5 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4">
        <div class="min-w-0">
            <label for="debt-list-due-type" class="mb-1 block text-xs text-slate-500">Borç Türü</label>
            <select id="debt-list-due-type" name="due_type" class="max-w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-300">
                <option value="all" @selected($filterDueType === 'all')>Tüm Borçlar</option>
                <option value="aidat" @selected($filterDueType === 'aidat')>Aidat ve Kullanım Borçları</option>
                <option value="malik_payi" @selected($filterDueType === 'malik_payi')>Kat Maliki Borçları</option>
            </select>
        </div>
        <div class="min-w-0">
            <label for="debt-list-unit" class="mb-1 block text-xs text-slate-500">Daire</label>
            <select id="debt-list-unit" name="unit_id" class="max-w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-300">
                <option value="">Tüm Daireler</option>
                @foreach($units as $unit)
                    <option value="{{ $unit->id }}" @selected($filterUnit == $unit->id)>{{ $unit->unit_no }}</option>
                @endforeach
            </select>
        </div>
        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-700">
            <input type="hidden" name="show_inactive" value="0">
            <input type="checkbox" name="show_inactive" value="1" @checked($showInactive) class="h-4 w-4 rounded border-slate-300 text-slate-950">
            <span>Eski/Pasif hesapları da göster</span>
        </label>
        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-700">
            <input type="hidden" name="hide_account_names" value="0">
            <input type="checkbox" name="hide_account_names" value="1" @checked($hideAccountNames) class="h-4 w-4 rounded border-slate-300 text-slate-950">
            <span>Hesap adlarını gizle</span>
        </label>
        <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Görüntüle</button>
        @if($filterUnit || $filterDueType !== 'all' || $showInactive || !$hideAccountNames)
            <a href="{{ route('reports.debt-list') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Temizle</a>
        @endif
        <p class="w-full rounded-xl border border-sky-200 bg-sky-50 px-3 py-2.5 text-xs leading-relaxed text-sky-950" role="note">
            Detaylar, borcun kayıt tarihini, kalan tutarını ve açıklamasını gösterir. Listeyi yalnızca yetkili kişilerle paylaşın. Ortak alanlarda ilan etmeyin.
        </p>
    </form>
    @endif

    {{-- Özet Kartlar --}}
    <div class="grid grid-cols-2 gap-4 mb-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <p class="text-xs text-slate-500 mb-1">Borçlu Hesap</p>
            <p class="text-2xl font-bold text-slate-800">{{ $groups->count() }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <p class="text-xs text-slate-500 mb-1">Toplam Borç</p>
            <p class="text-2xl font-bold text-red-600">{{ number_format($totalOverdue, 2, ',', '.') }} ₺</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-3 py-2 border-b border-slate-200 bg-slate-50">
            <h2 class="text-sm font-semibold text-slate-700">{{ $tableTitle }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider">
                    <tr>
                        <th class="px-3 py-2 text-left font-semibold">Daire</th>
                        @unless($hideAccountNames)
                            <th class="min-w-24 px-3 py-2 text-left font-semibold">Hesap Adı</th>
                        @endunless
                        <th class="w-full px-3 py-2 text-left font-semibold">Detaylar</th>
                        <th class="px-3 py-2 text-right font-semibold">Toplam Borç</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($groups as $group)
                        <tr class="hover:bg-slate-50 align-top">
                            <td class="px-3 py-1.5 font-medium text-slate-700 whitespace-nowrap">{{ $group->unit?->unit_no ?? '-' }}</td>
                            @unless($hideAccountNames)
                                <td class="px-3 py-1.5 text-slate-800 break-words">{{ $group->account?->name ?? '-' }}</td>
                            @endunless
                            <td class="px-3 py-1.5 text-slate-600">
                                <div class="space-y-0.5">
                                    @foreach($group->dues as $due)
                                        <div class="leading-snug break-words">
                                            <span class="whitespace-nowrap font-medium">{{ $due->created_at_manual?->format('d.m.Y') ?? $due->created_at?->format('d.m.Y') ?? '-' }}</span>
                                            <span class="mx-1 text-slate-400" aria-hidden="true">·</span>
                                            <span class="whitespace-nowrap font-medium tabular-nums text-slate-800">{{ number_format($due->remaining_amount, 2, ',', '.') }} ₺</span>
                                            <span class="mx-1 text-slate-400" aria-hidden="true">·</span>
                                            {{ $due->description ?? '-' }}
                                            @include('late-compensation._payable', ['summary' => $due->relationLoaded('lateCompensationBalance') ? $due->getRelation('lateCompensationBalance') : null])
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-3 py-1.5 text-right font-semibold tabular-nums text-red-600"><span class="whitespace-nowrap">{{ number_format($group->total_remaining, 2, ',', '.') }} ₺</span>
    @include('late-compensation._payable', ['summary' => [
        'remaining_compensation' => $group->remaining_compensation ?? 0,
        'total' => (int) round($group->total_remaining * 100) + ($group->remaining_compensation ?? 0),
    ]])</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $hideAccountNames ? 3 : 4 }}" class="px-4 py-8 text-center text-slate-400">Borçlu hesap bulunamadı.</td></tr>
                    @endforelse
                </tbody>
                @if($groups->count())
                <tfoot class="bg-slate-50 border-t-2 border-slate-200">
                    <tr>
                        <td colspan="{{ $hideAccountNames ? 2 : 3 }}" class="px-3 py-2 font-bold text-slate-700">TOPLAM</td>
                        <td class="px-3 py-2 text-right font-bold tabular-nums text-red-600 whitespace-nowrap">{{ number_format($totalOverdue, 2, ',', '.') }} ₺</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
