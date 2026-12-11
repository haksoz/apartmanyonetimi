@php
    $previewRows = collect($lateCompensationPreview['rows']);
    [$selectableRows, $unselectableRows] = $previewRows->partition(fn ($row) => ! empty($row['due_date']) && $row['due_date'] >= $openMinimum);
    $eligibleRows = $previewRows->whereNull('reason');
    $excludedRows = $previewRows->whereNotNull('reason');
    $openingPrincipal = $eligibleRows->sum(fn ($row) => \App\Services\LateCompensationCalculator::cents($row['principal']));
    $displayDate = fn ($date) => $date ? \Carbon\CarbonImmutable::parse($date)->format('d.m.Y') : '—';
@endphp
<dialog id="late-compensation-preview" aria-labelledby="late-compensation-preview-title"
    data-preview-date="{{ $lateCompensationPreview['start'] }}"
    data-preview-token="{{ $lateCompensationPreviewToken }}"
    class="fixed inset-0 m-auto max-h-[85vh] w-11/12 max-w-4xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-xl backdrop:bg-slate-950/60">
    <div class="flex items-start justify-between gap-3">
        <h3 id="late-compensation-preview-title" class="text-lg font-semibold text-slate-900">Açık Borç Önizlemesi</h3>
        <button type="button" data-close-preview class="rounded-lg border px-3 py-1.5 text-sm">Kapat</button>
    </div>
    <div class="mt-4 flex flex-wrap items-end gap-3">
        <label class="text-sm font-medium">
            Uygulama başlangıç tarihi
            <input id="late-compensation-preview-date" name="preview_date" type="date" min="{{ $openMinimum }}"
                value="{{ old('preview_date', $lateCompensationPreview['start']) }}" class="mt-1 block rounded-xl border px-3 py-2">
        </label>
        <button id="late-compensation-refresh-preview" type="submit" name="preview_late_compensation" value="refresh" class="rounded-xl border px-4 py-2 text-sm font-semibold">Önizlemeyi Yenile</button>
    </div>
    <p class="mt-2 text-sm text-slate-600">Bir vade tarihine tıklayarak önizlemeyi o tarihten başlatabilirsiniz. Daha önce vadesi dolan borçlar kapsam dışında kalır.</p>
    @error('preview_date')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
    @if (old('preview_late_compensation') === 'refresh')
        @error('late_compensation.'.$dateField)<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
    @endif
    <p class="mt-3 text-sm text-slate-600">{{ $displayDate($lateCompensationPreview['start']) }} tarihli önizleme</p>
    <dl class="mt-2 grid gap-2 rounded-xl bg-slate-50 p-3 text-sm sm:grid-cols-3">
        <div><dt>Kapsama alınabilecek borç</dt><dd class="font-semibold">{{ $eligibleRows->count() }}</dd></div>
        <div><dt>Toplam başlangıç ana parası</dt><dd class="font-semibold">{{ number_format($openingPrincipal / 100, 2, ',', '.') }} TL</dd></div>
        <div><dt>Kapsama alınamayan borç</dt><dd class="font-semibold">{{ $excludedRows->count() }}</dd></div>
    </dl>
    @foreach ($excludedRows->countBy('reason') as $reason => $count)
        <p class="mt-2 text-sm text-slate-600">{{ $reason }} ({{ $count }})</p>
    @endforeach
    @if ($unselectableRows->isNotEmpty())
        <details class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm">
            <summary class="cursor-pointer font-semibold text-slate-900">Vadesi seçilemeyen borçlar ({{ $unselectableRows->count() }})</summary>
            <p class="mt-2 text-slate-600">
                @if ($initial)
                    Mevcut tahsilat ve mahsup kayıtlarını korumak için {{ $displayDate($openMinimum) }} tarihinden önceki vadeler başlangıç tarihi olarak seçilemez.
                @else
                    Geçerlilik tarihi {{ $displayDate($openMinimum) }} tarihinden önce olamaz.
                @endif
            </p>
            <ul class="mt-2 divide-y divide-slate-200">
                @foreach ($unselectableRows as $row)
                    <li class="flex flex-wrap justify-between gap-x-3 py-2">
                        <span>{{ \Illuminate\Support\Str::limit(trim((string) ($row['description'] ?? '')), 80) ?: '—' }}</span>
                        <span class="text-slate-600">{{ empty($row['due_date']) ? 'Vade bilgisi yok' : $displayDate($row['due_date']) }}</span>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
    @if ($previewRows->isEmpty())
        <p class="mt-3 text-sm">Henüz kapsamda olmayan açık borç bulunamadı.</p>
    @elseif ($selectableRows->isNotEmpty())
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50"><tr>
                    <th scope="col" class="px-2 py-2">Kısa açıklama</th>
                    <th scope="col" class="px-2 py-2">Vade</th>
                    <th scope="col" class="px-2 py-2">Başlangıç ana parası</th>
                    <th scope="col" class="px-2 py-2">Fiilî tazminat başlangıcı</th>
                    <th scope="col" class="px-2 py-2">Durum</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($selectableRows as $row)
                        @php $dueDate = $row['due_date']; @endphp
                        <tr>
                            <th scope="row" class="px-2 py-2 font-medium">{{ \Illuminate\Support\Str::limit(trim((string) ($row['description'] ?? '')), 80) ?: '—' }}</th>
                            <td class="whitespace-nowrap px-2 py-2">
                                <button type="button" data-preview-select-date="{{ $dueDate }}"
                                    aria-label="{{ $displayDate($dueDate) }} tarihinden itibaren önizle"
                                    class="font-semibold text-emerald-700 underline">{{ $displayDate($dueDate) }}</button>
                            </td>
                            <td class="whitespace-nowrap px-2 py-2">{{ $row['reason'] ? '—' : number_format((float) $row['principal'], 2, ',', '.').' TL' }}</td>
                            <td class="px-2 py-2">{{ $row['reason'] ? '—' : $displayDate($row['accrual_starts_on'] ?? null) }}</td>
                            <td class="px-2 py-2">{{ $row['reason'] ?? 'Uygun' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Seçimi uygulamak için ayarlarda Kaydet’e basın.</p>
        <button id="late-compensation-accept-date" type="button" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Bu tarihi kullan</button>
    </div>
</dialog>
