@extends('layouts.report-pdf')

@section('title', ($tableTitle ?? 'Borç Listesi') . ' — ' . $apartment->name)

@section('content')
    <style>
        @page { size: A4; margin: 10mm; }
        body { margin: 0; }
        .debt-list-heading { margin-bottom: 3px; }
        .debt-list-note { margin-bottom: 5px; }
        .debt-list-table { table-layout: fixed; font-size: 10px; line-height: 1.25; }
        .debt-list-table th, .debt-list-table td { padding: 2.5px 4px; overflow-wrap: anywhere; }
        .debt-list-table thead { display: table-header-group; }
        .debt-list-table tfoot { display: table-row-group; }
        .debt-list-table .detail-row { margin-bottom: 1px; break-inside: avoid; }
        .debt-list-table .detail-row:last-child { margin-bottom: 0; }
        .debt-list-table .detail-row > div,
        .debt-list-table .detail-row > div > div { display: inline; }
        .debt-list-table .detail-row > div > div::before { content: ' · '; }
        .debt-list-table .debt-number { white-space: nowrap; font-variant-numeric: tabular-nums; }
    </style>
    <h2 class="debt-list-heading">{{ $tableTitle ?? 'Genel Borç Listesi' }} — {{ $apartment->name }}</h2>
    <p class="note debt-list-note">{{ now()->format('d.m.Y') }} · Listeyi yalnızca yetkili kişilerle paylaşın. Ortak alanlarda ilan etmeyin.</p>

    <table class="debt-list-table">
        <thead>
            <tr>
                <th style="width: 6%;">Daire</th>
                @unless($hideAccountNames)
                    <th style="width: 15%;">Hesap Adı</th>
                @endunless
                <th style="width: {{ $hideAccountNames ? '79%' : '64%' }};">Detaylar</th>
                <th style="width: 15%;" class="text-right">Toplam Borç (₺)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($groups as $group)
                <tr>
                    <td>{{ $group->unit?->unit_no ?? '-' }}</td>
                    @unless($hideAccountNames)
                        <td>{{ $group->account?->name ?? '-' }}</td>
                    @endunless
                    <td>
                        @foreach($group->dues as $due)
                            <div class="detail-row">
                                <span class="debt-number">{{ $due->created_at_manual?->format('d.m.Y') ?? $due->created_at?->format('d.m.Y') ?? '-' }}</span>
                                · <span class="debt-number">{{ number_format($due->remaining_amount, 2, ',', '.') }} ₺</span>
                                · {{ $due->description ?? '-' }}
                                @include('late-compensation._payable', ['summary' => $due->relationLoaded('lateCompensationBalance') ? $due->getRelation('lateCompensationBalance') : null])
                            </div>
                        @endforeach
                    </td>
                    <td class="text-right text-red"><span class="debt-number">{{ number_format($group->total_remaining, 2, ',', '.') }} ₺</span>
    @include('late-compensation._payable', ['summary' => [
        'remaining_compensation' => $group->remaining_compensation ?? 0,
        'total' => (int) round($group->total_remaining * 100) + ($group->remaining_compensation ?? 0),
    ]])</td>
                </tr>
            @empty
                <tr><td colspan="{{ $hideAccountNames ? 3 : 4 }}" class="text-center text-muted">Borçlu hesap bulunamadı.</td></tr>
            @endforelse
        </tbody>
        @if($groups->count())
        <tfoot>
            <tr>
                <td colspan="{{ $hideAccountNames ? 2 : 3 }}">TOPLAM</td>
                <td class="text-right text-red debt-number">{{ number_format($totalOverdue, 2, ',', '.') }} ₺</td>
            </tr>
        </tfoot>
        @endif
    </table>
@endsection
