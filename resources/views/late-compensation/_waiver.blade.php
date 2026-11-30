@if ($canWaive)
    <dialog id="late-compensation-waiver" aria-labelledby="late-compensation-waiver-title"
        class="fixed inset-0 m-auto max-h-[85vh] w-11/12 max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-xl backdrop:bg-slate-950/60">
        <h2 id="late-compensation-waiver-title" class="text-lg font-semibold text-slate-900">Gecikme Tazminatından Vazgeç</h2>
        <p class="mt-2 text-sm text-slate-600">Seçilen tutar ödenmemiş gecikme tazminatından düşülür. Kalan ana para üzerinden gecikme tazminatı işlemeye devam edebilir.</p>
        <form method="POST" action="{{ route('dues.late-compensation.waive', $due) }}" class="mt-4 space-y-3 text-sm">
            @csrf
            <label class="block font-medium">Vazgeçilecek tutar (TL)
                <input class="mt-1 block w-full rounded-lg border px-3 py-2" type="number" name="waiver_amount" required min="0.01"
                    max="{{ \App\Services\LateCompensationCalculator::money($summary['remaining_compensation']) }}" step="0.01" value="{{ old('waiver_amount') }}">
            </label>
            @error('waiver_amount')<p class="text-red-600">{{ $message }}</p>@enderror
            <label class="block font-medium">Gerekçe
                <textarea class="mt-1 block w-full rounded-lg border px-3 py-2" name="waiver_reason" maxlength="500" required>{{ old('waiver_reason') }}</textarea>
            </label>
            @error('waiver_reason')<p class="text-red-600">{{ $message }}</p>@enderror
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" onclick="this.closest('dialog').close()" class="rounded-lg border px-3 py-2">İptal</button>
                <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 font-semibold text-white">Vazgeçme kararını kaydet</button>
            </div>
        </form>
    </dialog>
    @if ($errors->hasAny(['waiver_amount', 'waiver_reason']))
        <script>document.getElementById('late-compensation-waiver').showModal();</script>
    @endif
@endif

@if ($lateCompensationWaivers->isNotEmpty())
    <details class="mb-5 rounded-xl border bg-white p-4 text-sm">
        <summary class="cursor-pointer font-semibold">Gecikme tazminatından vazgeçme geçmişi ({{ $lateCompensationWaivers->count() }})</summary>
        <ul class="mt-2 space-y-2 text-slate-600">
            @foreach ($lateCompensationWaivers as $waiver)
                <li>{{ $waiver->effective_on }} · {{ number_format((float) $waiver->amount, 2, ',', '.') }} TL · Kullanıcı #{{ $waiver->created_by }} · {{ $waiver->reason }}</li>
            @endforeach
        </ul>
    </details>
@endif
