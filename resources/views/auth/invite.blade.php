@extends('layouts.guest')

@section('title', 'AidatCep Daveti')
@section('guest_logo_size', 'h-12 sm:h-14')
@section('guest_wordmark_size', 'text-2xl sm:text-3xl')

@section('content')
    <div @class([
        'w-full max-w-lg rounded-2xl border border-t-4 bg-white p-5 shadow-sm sm:p-7',
        'border-slate-200 border-t-[#336633]' => $invitation,
        'border-amber-200 border-t-amber-500' => ! $invitation,
    ])>
        @if (! $invitation)
            <h1 class="text-xl font-bold text-amber-950">Davet bağlantısı kullanılamıyor</h1>
            <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-relaxed text-amber-950">Bağlantı geçersiz veya süresi dolmuş. Yeni bağlantı için apartman yöneticinize başvurun.</p>
        @else
            @php
                $inviteEmail = $invitation->email ?? $invitation->user?->email;
                $inviteName = $invitation->account?->name ?? $invitation->user?->name;
            @endphp
            <h1 class="text-xl font-bold leading-snug tracking-tight text-[#336633] sm:text-2xl">AidatCep’e davetlisiniz</h1>
            @if ($inviteName)
                <p class="mt-3 text-sm font-medium text-slate-900">Merhaba {{ $inviteName }},</p>
            @endif
            @if ($apartment)
                <div class="mt-3 space-y-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm leading-6 text-emerald-950">
                    <p>
                        @if ($apartment->user?->name)
                            <strong class="font-semibold text-slate-950">{{ $apartment->name }}</strong> yöneticisi <strong class="font-semibold text-slate-950">{{ $apartment->user->name }}</strong> sizi AidatCep’e davet etti.
                        @else
                            <strong class="font-semibold text-slate-950">{{ $apartment->name }}</strong> yönetimi sizi AidatCep’e davet etti.
                        @endif
                        Aidat, ödeme ve borç durumunuzu buradan takip edebilirsiniz.
                    </p>
                </div>
                <p class="mt-3 rounded-lg border-l-2 border-amber-400 bg-amber-50 px-3 py-2 text-sm leading-6 text-amber-950">Daveti kabul etmek için ödeme yapmanız gerekmez. Bu daveti beklemiyorsanız apartman yöneticinize danışabilirsiniz.</p>
            @else
                <p class="mt-2 text-sm leading-6 text-slate-600">AidatCep, apartman hesap bilgilerini takip edebileceğiniz bir portaldır.</p>
            @endif

            <section class="mt-5 border-t border-slate-200 pt-4" aria-labelledby="invite-account-title">
                <h2 id="invite-account-title" class="text-lg font-semibold text-slate-950">
                    {{ ! $requiresLogin ? 'AidatCep üyeliğinizi oluşturun' : ($canAccept ? 'Daveti kabul edin' : 'AidatCep hesabınıza giriş yapın') }}
                </h2>
                <p class="mt-2 break-words text-sm leading-relaxed text-slate-600">
                    @if (! $requiresLogin)
                        Daveti kabul ettiğinizde <strong class="font-semibold text-[#336633]">{{ $inviteEmail }}</strong> adresiyle AidatCep üyeliğiniz oluşturulur. Devam etmek için bir parola belirleyin.
                    @elseif ($canAccept)
                        Daveti kabul ettiğinizde apartman hesabınız <strong class="font-semibold text-[#336633]">{{ $inviteEmail }}</strong> adresine bağlı AidatCep üyeliğinize eklenir.
                    @else
                        Daveti kabul etmek için <strong class="font-semibold text-[#336633]">{{ $inviteEmail }}</strong> adresiyle oturum açın.
                    @endif
                </p>
            </section>

            @error('token')<p role="alert" class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror

            @if (! $canAccept)
                @auth
                    <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm leading-relaxed text-amber-950">Önce açık oturumunuzu kapatın. Ardından davet edilen e-posta ile giriş yapıp bu bağlantıyı tekrar açın.</p>
                    <form method="POST" action="{{ route('logout') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">Oturumu kapat</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="mt-4 inline-flex rounded-lg bg-[#336633] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#285128] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#336633]">Oturum aç</a>
                    <p class="mt-2 text-xs text-slate-600">Giriş yaptıktan sonra davet bağlantısını tekrar açın.</p>
                @endauth
            @else
                <form method="POST" action="{{ route('invite.accept', $token) }}" class="mt-4 space-y-4">
                    @csrf
                    @if (! $requiresLogin)
                        <div>
                            <label for="password" class="text-sm font-medium text-slate-700">Parola</label>
                            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required aria-describedby="invite-password-help" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#336633]">
                            <p id="invite-password-help" class="mt-1 text-xs text-slate-600">En az 8 karakter kullanın.</p>
                            @error('password')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="password_confirmation" class="text-sm font-medium text-slate-700">Parolayı tekrar yazın</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#336633]">
                        </div>
                    @endif

                    @include('auth._consents')

                    <button type="submit" data-invite-submit disabled class="w-full rounded-lg bg-[#336633] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#285128] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#336633] disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500">{{ $requiresLogin ? 'Daveti kabul et' : 'Üye ol ve daveti kabul et' }}</button>
                </form>
                <script>
                    (() => {
                        const submit = document.querySelector('[data-invite-submit]');
                        const form = submit.closest('form');
                        const checks = form.querySelectorAll('[data-membership-consents] input[type="checkbox"]');
                        const update = () => { submit.disabled = !Array.from(checks).every(check => check.checked); };
                        form.addEventListener('consents-updated', update);
                        update();
                    })();
                </script>
            @endif
        @endif
    </div>
@endsection
