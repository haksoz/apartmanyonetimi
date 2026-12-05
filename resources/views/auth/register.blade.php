@extends('layouts.guest')

@section('title', 'Üye Ol')

@section('content')
    @php
        $oldText = static function (string $field): string {
            $value = old($field);

            return is_string($value) ? $value : '';
        };
    @endphp
    <div class="w-full max-w-md rounded-2xl bg-white p-4 shadow-sm sm:p-6">
        <h1 class="text-xl font-bold text-slate-950">Ücretsiz Hesabınızı Oluşturun</h1>
        <p class="mt-1 text-sm text-slate-500">Hesabınızı oluşturun, apartmanınızı ekleyin ve temel özellikleri ücretsiz kullanmaya başlayın.</p>

        <form method="POST" action="{{ route('register') }}" class="mt-3 space-y-2">
            @csrf
            <div>
                <label for="name" class="text-sm font-medium text-slate-700">Ad Soyad</label>
                <input id="name" name="name" maxlength="60" type="text" value="{{ $oldText('name') }}" required autofocus class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('name')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div>
                <label for="email" class="text-sm font-medium text-slate-700">E-posta</label>
                <input id="email" name="email" maxlength="100" type="email" value="{{ $oldText('email') }}" required class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('email')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div>
                <label for="phone" class="text-sm font-medium text-slate-700">Telefon</label>
                <input id="phone" name="phone" type="tel" value="{{ $oldText('phone') }}" required inputmode="numeric" pattern="[1-9][0-9]{9}" maxlength="10" autocomplete="tel-national" placeholder="5551234567" class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <p class="mt-1 text-xs text-slate-500">Başında 0 olmadan 10 hane.</p>
                @error('phone')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>
            <div>
                <label for="address" class="text-sm font-medium text-slate-700">İletişim adresi</label>
                <textarea id="address" name="address" required maxlength="400" rows="2" autocomplete="street-address" class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ $oldText('address') }}</textarea>
                @error('address')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>
            <div>
                <label for="password" class="text-sm font-medium text-slate-700">Şifre</label>
                <input id="password" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="password-hint" class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <p id="password-hint" class="mt-1 text-xs text-slate-500">En az 8 karakter kullanın.</p>
                @error('password')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div>
                <label for="password_confirmation" class="text-sm font-medium text-slate-700">Şifre Tekrar</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>

            <div class="absolute -left-[9999px] h-0 overflow-hidden" aria-hidden="true">
                <label for="company">Şirket</label>
                <input id="company" name="company" type="text" tabindex="-1" autocomplete="off">
            </div>

            <div>
                <label for="human_answer" class="text-sm font-medium text-slate-700">Güvenlik sorusu: {{ $challengeA }} + {{ $challengeB }} = ?</label>
                <input id="human_answer" name="human_answer" type="number" inputmode="numeric" min="4" max="18" step="1" required class="mt-0.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('human_answer')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                @error('company')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            @include('auth._consents')

            <button type="submit" class="w-full rounded-lg bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Ücretsiz Başla</button>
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
