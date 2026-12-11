@if ($scheduledFor)
    <span class="inline-flex items-center gap-2 whitespace-nowrap text-xs text-slate-600" title="{{ $scheduledFor->lt(today()) ? 'Oluşturma günü geçti; sonraki otomatik görev bekleniyor.' : 'Otomatik oluşturma bu tarih için planlandı.' }}">
        @include('financial-plans._clock')
        <span>{{ $scheduledFor->format('d.m.Y') }}</span>
    </span>
@else
    <span class="text-xs text-slate-400">—</span>
@endif
