<details class="mb-8 space-y-3 rounded-2xl bg-white p-5 shadow-sm" @if ($errors->has('late_compensation_enrollment')) open @endif>
    <summary class="cursor-pointer font-semibold text-slate-900">Açık borçları kapsama alma geçmişi ({{ $lateCompensationEnrollments->count() }})</summary>
    @error('late_compensation_enrollment')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    @foreach ($lateCompensationEnrollments as $entry)
        @php $items = $lateCompensationEnrollmentItems[$entry->id]; @endphp
        <details class="rounded-xl border border-slate-200 p-3 text-sm">
            <summary class="cursor-pointer font-medium">
                {{ $entry->starts_on }} başlangıçlı · {{ $items->count() }} borç
                @if ($entry->cancelled_at) · İptal edildi @endif
            </summary>
            <div class="mt-3 space-y-2">
                <p>İşlem zamanı {{ $entry->created_at }} · Kullanıcı #{{ $entry->created_by }}</p>
                <ul class="space-y-1">
                    @foreach ($items as $item)
                        <li>{{ $item->due_reference ?? '#'.$item->due_id }} · {{ number_format((float) $item->opening_principal, 2, ',', '.') }} TL başlangıç ana parası</li>
                    @endforeach
                </ul>
                @if ($entry->cancelled_at)
                    <p>İptal zamanı {{ $entry->cancelled_at }} · Kullanıcı #{{ $entry->cancelled_by }}</p>
                @else
                    <form method="POST" action="{{ route('apartments.late-compensation.enrollments.cancel', [$apartment, $entry->id]) }}"
                        onsubmit="return confirm('Bu işlemdeki borçların kapsam kaydını iptal etmek istiyor musunuz?')">
                        @csrf
                        <button class="rounded-lg border border-red-200 px-3 py-2 font-semibold text-red-700">Kapsama alma işlemini iptal et</button>
                    </form>
                @endif
            </div>
        </details>
    @endforeach
</details>
