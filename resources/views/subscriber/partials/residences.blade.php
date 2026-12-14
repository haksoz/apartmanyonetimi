    @if ($residenceAccounts->isNotEmpty())
        <section>
            <h2 class="text-lg font-bold text-slate-950">Dairelerim</h2>
            <p class="mt-1 text-sm text-slate-500">Güncel ve geçmiş daire hesaplarınız.</p>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                @foreach ($residenceAccounts as $account)
                    <article class="rounded-2xl bg-white p-5 shadow-sm">
                        <p class="text-sm font-semibold text-slate-500">{{ $account->apartment->name }}</p>
                        <h3 class="mt-1 text-lg font-bold text-slate-950">
                            @if ($account->unit)
                                Daire {{ str_pad($account->unit->unit_no, 2, '0', STR_PAD_LEFT) }}
                            @else
                                {{ $account->name }}
                            @endif
                        </h3>
                        <p class="mt-1 text-sm text-slate-500">{{ $account->residence_status_label }}</p>
                        @if ($account->residenceHasEnded())
                            <p class="mt-1 text-xs text-slate-500">{{ $account->residence_started_at?->format('d.m.Y') ?? '—' }} – {{ $account->account_end_date?->format('d.m.Y') ?? '—' }}</p>
                        @endif
                        @if ($account->portalIsSuspended())
                            <p class="mt-2 text-sm font-semibold text-amber-700">Erişim geçici durduruldu · {{ $account->portal_suspended_until->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</p>
                            <p class="mt-1 text-sm text-amber-800">Gerekçe: {{ $account->portal_suspension_reason }}</p>
                        @endif
                        <form method="POST" action="{{ route('current-apartment.update') }}" class="mt-4">
                            @csrf
                            <input type="hidden" name="apartment_id" value="{{ $account->apartment_id }}">
                            <input type="hidden" name="destination" value="dairem">
                            <input type="hidden" name="account_id" value="{{ $account->id }}">
                            <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Daire durumum</button>
                        </form>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
