@if ($residenceAccounts->isNotEmpty())
    <section id="residence-accounts" class="scroll-mt-4">
        <h2 class="text-lg font-bold text-slate-950">Dairelerim</h2>
        <p class="mt-1 text-sm text-slate-500">Dairelerine ait aidat, ödeme ve bakiye bilgilerini buradan takip edebilirsin.</p>
        <div class="mt-4 space-y-4">
            @foreach ($residenceAccounts as $account)
                <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-4 p-5">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-emerald-800">{{ $account->apartment->name }}</p>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <h3 class="text-xl font-bold text-slate-950">{{ $account->unit ? 'Daire '.str_pad($account->unit->unit_no, 2, '0', STR_PAD_LEFT) : $account->name }}</h3>
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $account->residenceHasEnded() ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-800' }}">{{ $account->residence_status_label }}</span>
                            </div>
                            @if ($account->residenceHasEnded())
                                <p class="mt-1 text-xs text-slate-500">{{ $account->residence_started_at?->format('d.m.Y') ?? '—' }} – {{ $account->account_end_date?->format('d.m.Y') ?? '—' }}</p>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('current-apartment.update') }}">
                            @csrf
                            <input type="hidden" name="apartment_id" value="{{ $account->apartment_id }}">
                            <input type="hidden" name="destination" value="dairem">
                            <input type="hidden" name="account_id" value="{{ $account->id }}">
                            <button type="submit" class="rounded-xl bg-zinc-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700">Daire durumum</button>
                        </form>
                    </div>
                    @if ($account->portalIsSuspended())
                        <div class="border-t border-amber-200 bg-amber-50 px-5 py-3 text-sm text-amber-900">
                            Erişim geçici durduruldu · {{ $account->portal_suspended_until->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}
                            <p class="mt-1">Gerekçe: {{ $account->portal_suspension_reason }}</p>
                        </div>
                    @else
                        @php($balance = (float) $account->status_balance)
                        <dl class="grid divide-y divide-slate-100 border-t border-slate-100 sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                            <div class="px-5 py-4"><dt class="text-xs font-semibold text-slate-500">Toplam borç</dt><dd class="mt-1 text-lg font-bold text-red-700">{{ number_format((float) $account->status_debit, 2, ',', '.') }} TL</dd></div>
                            <div class="px-5 py-4"><dt class="text-xs font-semibold text-slate-500">Toplam ödeme / alacak</dt><dd class="mt-1 text-lg font-bold text-emerald-700">{{ number_format((float) $account->status_credit, 2, ',', '.') }} TL</dd></div>
                            <div class="px-5 py-4"><dt class="text-xs font-semibold text-slate-500">{{ $balance < 0 ? 'Borç bakiyesi' : ($balance > 0 ? 'Alacak bakiyesi' : 'Bakiye') }}</dt><dd class="mt-1 text-lg font-bold {{ $balance < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ number_format(abs($balance), 2, ',', '.') }} TL</dd></div>
                        </dl>
                    @endif
                </article>
            @endforeach
        </div>
    </section>
@endif
