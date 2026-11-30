@php
    $remainingCompensation = $due->relationLoaded('lateCompensationBalance')
        ? $due->getRelation('lateCompensationBalance')['remaining_compensation'] : 0;
@endphp
@if (app(\App\Support\LateCompensationScope::class)->previewEnabled() && ($remainingCompensation > 0 || $lateCompensationWaivers->isNotEmpty()))
    <details class="mb-5 rounded-xl border bg-white p-4 text-sm" @if ($errors->hasAny(['waiver_amount', 'waiver_reason'])) open @endif>
        <summary class="cursor-pointer font-semibold">Gecikme Tazminatından Vazgeç</summary>
        @if ($remainingCompensation > 0)
            <form method="POST" action="{{ route('dues.late-compensation.waive', $due) }}" class="mt-3 space-y-3">
                @csrf
                <label class="block">Vazgeçilecek tutar (TL)
                    <input class="ml-2 rounded-lg border px-3 py-2" type="number" name="waiver_amount" required min="0.01"
                        max="{{ \App\Services\LateCompensationCalculator::money($remainingCompensation) }}" step="0.01" value="{{ old('waiver_amount') }}">
                </label>
                @error('waiver_amount')<p class="text-red-600">{{ $message }}</p>@enderror
                <label class="block">Gerekçe
                    <textarea class="mt-1 block w-full rounded-lg border px-3 py-2" name="waiver_reason" maxlength="500" required>{{ old('waiver_reason') }}</textarea>
                </label>
                @error('waiver_reason')<p class="text-red-600">{{ $message }}</p>@enderror
                <button class="rounded-lg bg-slate-900 px-3 py-2 font-semibold text-white">Vazgeçme kararını kaydet</button>
            </form>
        @endif
        @foreach ($lateCompensationWaivers as $waiver)
            <p class="mt-2">{{ $waiver->effective_on }} · {{ number_format((float) $waiver->amount, 2, ',', '.') }} TL · Kullanıcı #{{ $waiver->created_by }} · {{ $waiver->reason }}</p>
        @endforeach
    </details>
@endif
