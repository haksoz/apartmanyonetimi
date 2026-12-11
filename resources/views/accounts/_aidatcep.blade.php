@if (in_array($account->type, [App\Models\Account::TYPE_OWNER, App\Models\Account::TYPE_TENANT]))
    @php
        $portalOpen = (bool) $account->user;
        $portalInvitation = $account->portalInvitations()->whereNull('accepted_at')->latest()->first();
        $portalInviteExpired = $portalInvitation && ! $portalInvitation->expires_at->isFuture();
        $portalOffer = $account->relationLoaded('portalOffers')
            ? $account->portalOffers->first()
            : $account->portalOffers()->where('status', 'pending')->first();
        $portalAccepted = $portalOpen && $account->user->isActivated();
        $portalSuspended = $portalAccepted && $account->portalIsSuspended();
        $portalPending = ! $portalAccepted && ($portalOpen || $portalOffer || $portalInvitation);
        $portalStatus = $portalAccepted
            ? ($portalSuspended ? 'Geçici durduruldu' : 'Açık')
            : ($portalPending ? ($portalInviteExpired ? 'Davet süresi doldu' : 'Kabul bekliyor') : 'Kapalı');
        $portalStatusColor = $portalPending || $portalSuspended
            ? 'border-amber-200 bg-amber-50 text-amber-700'
            : ($portalAccepted ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-red-200 bg-red-50 text-red-700');
    @endphp
    @if ($portalSummaryOnly ?? false)
        <div class="mt-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <p class="font-semibold text-slate-800">Portal erişimi</p>
                <span class="inline-flex rounded-md border px-2 py-0.5 font-semibold {{ $portalStatusColor }}">{{ $portalStatus }}</span>
            </div>
            @if ($portalInvitation && ! $portalOpen && ! $portalInviteExpired)
                <p class="mt-1">
                    Son geçerlilik
                    <time datetime="{{ $portalInvitation->expires_at->toIso8601String() }}" class="font-medium text-slate-800">{{ $portalInvitation->expires_at->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</time>
                </p>
            @elseif (! $portalPending && ! $portalOpen && ! $account->email)
                <p class="mt-1">Portal daveti için e-posta ekleyin.</p>
            @endif
            @if ($portalPending || $portalOpen || $account->email)
                <a href="{{ route('accounts.show', $account) }}#portal-erisim" class="mt-1.5 inline-block font-semibold text-emerald-800 underline">
                    {{ $portalPending && ! $portalInviteExpired ? 'Daveti görüntüle' : 'Portal işlemlerine git' }}
                </a>
            @endif
        </div>
    @else
    @php
        $portalInviteToken = $portalInvitation?->shareableTokenFor($account);
    @endphp
    <div id="portal-erisim" class="flex scroll-mt-24 items-center justify-between gap-3 bg-white px-4 py-3">
        <div class="min-w-0">
            <div class="text-xs text-slate-500">AidatCep Portal Erişimi <span class="inline-flex rounded-md border px-2 py-0.5 font-semibold {{ $portalStatusColor }}">{{ $portalStatus }}</span></div>
            @if (! $portalOpen && ! $account->email)
                <p class="mt-1 text-xs text-slate-400">Önce bu hesaba e-posta yazın.</p>
            @endif
            @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @error('reason')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @error('suspended_until')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @error('action')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @error('invite')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        @if ($portalOpen && $account->user->isActivated())
            @include('accounts._portal_access_controls', ['account' => $account])
        @elseif ($portalOpen)
            <form method="POST" action="{{ route('accounts.user.destroy', $account) }}" onsubmit="return confirm('Bekleyen davet iptal edilsin mi?')">
                @csrf @method('DELETE')
                <button type="submit" class="text-sm text-amber-700">Kabul bekliyor · Daveti iptal et</button>
            </form>
        @elseif ($portalOffer || $portalInvitation)
            <form method="POST" action="{{ route('accounts.user.destroy', $account) }}" onsubmit="return confirm('Bekleyen davet iptal edilsin mi?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex items-center gap-2">
                    <span class="text-sm font-semibold text-amber-600">{{ $portalInviteExpired ? 'Davet süresi doldu' : 'Kabul bekliyor' }}</span>
                    <span class="relative h-6 w-11 rounded-full bg-amber-500">
                        <span class="absolute top-0.5 left-0.5 h-5 w-5 translate-x-5 rounded-full bg-white"></span>
                    </span>
                </button>
            </form>
        @elseif ($account->email)
            <form method="POST" action="{{ route('accounts.user.store', $account) }}">
                @csrf
                <button type="submit" class="rounded-lg border border-emerald-200 bg-white px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Portal erişimini aç</button>
            </form>
        @else
            <button type="button" disabled title="Önce bu hesaba e-posta yazın." class="cursor-not-allowed rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-400">Portal erişimini aç</button>
        @endif
    </div>
    @if ($portalInvitation && ! $portalOpen)
        <div class="min-w-0 bg-white px-4 py-3 md:col-span-2">
            @if ($portalInviteToken)
                @php
                    $inviteUrl = route('invite.show', $portalInviteToken);
                    $phone = trim((string) $account->phone);
                    $phoneNumber = preg_match(\App\Support\TurkishPhone::REGEX, $phone)
                        ? \App\Support\TurkishPhone::forStorage($phone)
                        : null;
                    $whatsAppRecipient = str_starts_with($phoneNumber ?? '', '+90') ? substr($phoneNumber, 1) : '';
                    $whatsAppText = rawurlencode("Merhaba, AidatCep’te apartman hesabınıza erişmek için davet bağlantınız:\n\n".$inviteUrl);
                @endphp
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                    <p class="text-xs font-semibold text-slate-700">Davet bağlantısı</p>
                    <p class="inline-flex flex-wrap items-center gap-x-1.5 rounded-md bg-slate-100 px-2 py-1 text-xs text-slate-600">
                        Son geçerlilik
                        <time datetime="{{ $portalInvitation->expires_at->toIso8601String() }}" class="font-semibold tabular-nums text-slate-800">{{ $portalInvitation->expires_at->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</time>
                    </p>
                </div>
                @include('users._invite_link', ['inviteEmail' => $account->email, 'inviteUrl' => $inviteUrl])
            @elseif ($portalInviteExpired)
                <p class="text-xs text-slate-600">Paylaşmak için yeni bir davet bağlantısı oluşturun.</p>
            @else
                <p class="text-xs text-slate-600">Bu davetin bağlantısını paylaşmak için yeniden oluşturun.</p>
            @endif
            <div @class(['mt-2 flex flex-wrap items-center gap-2', 'justify-between' => $portalInviteToken, 'justify-end' => ! $portalInviteToken])>
                @if ($portalInviteToken)
                    <a href="https://wa.me/{{ $whatsAppRecipient }}?text={{ $whatsAppText }}" target="_blank" rel="noopener noreferrer" class="inline-flex rounded-md border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100">WhatsApp’ta Paylaş</a>
                @endif
                <form method="POST" action="{{ route('accounts.user.invite', $account) }}"
                    @if ($portalInviteToken || ! $portalInviteExpired)
                        onsubmit="return confirm('Bağlantı yenilendiğinde önceki davet bağlantısı geçersiz olacak. Devam edilsin mi?')"
                    @endif>
                    @csrf
                    <button type="submit" class="rounded-md px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">{{ $portalInviteToken ? 'Bağlantıyı yenile' : 'Yeni davet bağlantısı oluştur' }}</button>
                </form>
            </div>
        </div>
    @endif
    @if ($portalOpen && $account->user && ! $account->user->isActivated())
        <div class="bg-white px-4 py-3">
            <p class="text-xs font-semibold text-slate-900">
                Portal erişimi olan hesabın durumunu
                <a href="{{ route('users.show', $account->user) }}" class="underline">Kullanıcılar</a>
                ekranından takip edin ve yönetin.
            </p>
        </div>
    @endif
    @endif
@endif
