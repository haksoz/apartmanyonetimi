@if ($lateCompensationWaivers->isNotEmpty())
    <details class="mb-5 rounded-xl border bg-white p-4 text-sm">
        <summary class="cursor-pointer font-semibold">Gecikme tazminatından vazgeçme geçmişi ({{ $lateCompensationWaivers->count() }})</summary>
        <ul class="mt-2 space-y-2 text-slate-600">
            @foreach ($lateCompensationWaivers as $waiver)
                <li>
                    {{ \Illuminate\Support\Carbon::parse($waiver->effective_on)->format('d.m.Y') }} · {{ number_format((float) $waiver->amount, 2, ',', '.') }} TL
                    @if ($waiver->settlement_payment_id ?? null)
                        · <a href="{{ route('payments.show', $waiver->settlement_payment_id) }}" class="font-medium text-blue-700 hover:underline">İlgili tahsilat</a>
                    @else
                        · Kullanıcı #{{ $waiver->created_by }} · {{ $waiver->reason }}
                    @endif
                </li>
            @endforeach
        </ul>
    </details>
@endif
