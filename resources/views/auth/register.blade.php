@extends('layouts.guest')

@section('title', 'Üye Ol')
@section('guest_logo_size', 'h-12 sm:h-14')
@section('guest_wordmark_size', 'text-2xl sm:text-3xl')

@section('content')
    @php
        $oldText = static function (string $field): string {
            $value = old($field);

            return is_string($value) ? $value : '';
        };
    @endphp
    <div class="w-full max-w-lg rounded-2xl bg-white p-4 shadow-sm sm:p-6">
        <h1 class="text-xl font-bold text-slate-950">Ücretsiz Hesabınızı Oluşturun</h1>
        <p class="mt-1 text-sm text-slate-500">Hesabınızı oluşturun, apartmanınızı ekleyin ve temel özellikleri ücretsiz kullanmaya başlayın.</p>

        <form method="POST" action="{{ route('register') }}" class="mt-4 space-y-3">
            @csrf
            <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)] sm:gap-3">
                <label for="name" class="text-sm font-medium text-slate-700 sm:pt-2">Ad soyad<span class="hidden sm:inline">:</span></label>
                <div class="min-w-0">
                <input id="name" name="name" maxlength="60" type="text" value="{{ $oldText('name') }}" required autocomplete="name" class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 min-h-11 text-base sm:min-h-0 sm:text-sm">
                @error('name')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)] sm:gap-3">
                <label for="email" class="text-sm font-medium text-slate-700 sm:pt-2">E-posta<span class="hidden sm:inline">:</span></label>
                <div class="min-w-0">
                <input id="email" name="email" maxlength="100" type="email" value="{{ $oldText('email') }}" required autocomplete="email" class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 min-h-11 text-base sm:min-h-0 sm:text-sm">
                @error('email')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)] sm:gap-3">
                <label for="phone" class="text-sm font-medium text-slate-700 sm:pt-2">Telefon<span class="hidden sm:inline">:</span></label>
                <div class="min-w-0">
                <div class="mt-0.5 flex">
                    <span class="flex shrink-0 items-center rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 px-3 py-2 text-sm text-slate-600" aria-label="Türkiye ülke kodu">+90</span>
                    <input id="phone" name="phone" type="tel" value="{{ $oldText('phone') }}" required inputmode="numeric" pattern="[1-9][0-9]{9}" maxlength="10" autocomplete="tel-national" placeholder="5551234567" aria-describedby="register-phone-format" class="min-w-0 flex-1 rounded-r-lg border border-slate-300 px-3 py-2 min-h-11 text-base sm:min-h-0 sm:text-sm">
                </div>
                <p id="register-phone-format" class="mt-1 text-xs text-slate-500">Türkiye (+90) · Başında 0 olmadan 10 hane.</p>
                @error('phone')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)] sm:gap-3">
                <label for="password" class="text-sm font-medium text-slate-700 sm:pt-2">Şifre<span class="hidden sm:inline">:</span></label>
                <div class="min-w-0">
                <input id="password" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="password-hint" class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 min-h-11 text-base sm:min-h-0 sm:text-sm">
                <p id="password-hint" class="mt-1 text-xs text-slate-500">En az 8 karakter kullanın.</p>
                @error('password')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)] sm:gap-3">
                <label for="password_confirmation" class="text-sm font-medium text-slate-700 sm:pt-2">Şifre tekrarı<span class="hidden sm:inline">:</span></label>
                <div class="min-w-0">
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 min-h-11 text-base sm:min-h-0 sm:text-sm">
                </div>
            </div>

            @if ($turnstile)
                <div>
                    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                    <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-action="register" data-language="tr" data-size="flexible" data-theme="light" data-appearance="interaction-only"></div>
                    @error('cf-turnstile-response')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            @else
                <div class="absolute -left-[9999px] h-0 overflow-hidden" aria-hidden="true">
                    <label for="company">Şirket</label>
                    <input id="company" name="company" type="text" tabindex="-1" autocomplete="off">
                </div>
                <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)] sm:gap-3">
                    <label for="human_answer" class="text-sm font-medium text-slate-700 sm:pt-2">Güvenlik sorusu<span class="hidden sm:inline">:</span></label>
                    <div class="min-w-0">
                    <div class="flex items-center gap-3">
                        <span id="human-question" class="shrink-0 text-sm font-semibold text-slate-700">{{ $challengeA }} + {{ $challengeB }} = ?</span>
                        <input id="human_answer" name="human_answer" aria-describedby="human-question" type="number" inputmode="numeric" min="4" max="18" step="1" required class="mt-0.5 min-w-0 w-full rounded-lg border border-slate-300 px-3 py-2 min-h-11 text-base sm:min-h-0 sm:text-sm">
                    </div>
                    @error('human_answer')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                    @error('company')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                    </div>
                </div>
            @endif

            @include('auth._consents')

            <button type="submit" class="min-h-11 w-full rounded-lg bg-slate-950 px-4 py-2 sm:min-h-0 text-sm font-semibold text-white hover:bg-slate-800">Ücretsiz Başla</button>
        </form>

        <script>
            (function () {
                const password = document.getElementById('password');
                const confirmation = document.getElementById('password_confirmation');
                const encoder = new TextEncoder();

                const validatePasswords = function () {
                    password.setCustomValidity(encoder.encode(password.value).length > 72
                        ? 'Şifre en fazla 72 bayt olabilir.'
                        : '');
                    confirmation.setCustomValidity(confirmation.value && confirmation.value !== password.value
                        ? 'Şifre ve şifre tekrarı eşleşmiyor.'
                        : '');
                };
                password.addEventListener('input', validatePasswords);
                confirmation.addEventListener('input', validatePasswords);
            })();
        </script>

        <p class="mt-3 text-center text-sm text-slate-500">
            Zaten hesabınız var mı?
            <a href="{{ route('login') }}" class="font-semibold text-slate-950">Giriş yapın</a>
        </p>
    </div>
@endsection
