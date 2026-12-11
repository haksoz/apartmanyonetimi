@extends('layouts.guest')

@section('title', 'Giriş Yap')
@section('guest_logo_size', 'h-12 sm:h-14')
@section('guest_wordmark_size', 'text-2xl sm:text-3xl')

@section('content')
    <div class="w-full max-w-md rounded-2xl bg-white p-8 shadow-sm">
        <h1 class="text-2xl font-bold text-slate-950">AidatCep’e giriş yapın</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Apartmanınızı yönetin veya dairenize ait aidat, ödeme ve hesap hareketlerini takip edin.</p>
        @if (session('status'))
            <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="email" class="text-sm font-medium text-slate-700">E-posta</label>
                <input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus class="mt-1 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                @error('email')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div>
                <label for="password" class="text-sm font-medium text-slate-700">Şifre</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required class="mt-1 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                @error('password')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                <div class="mt-2 text-right">
                    <a href="{{ route('password.request') }}" class="text-sm font-semibold text-slate-700 hover:text-slate-950">Şifremi unuttum</a>
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input name="remember" type="checkbox" value="1" class="rounded border-slate-300">
                Beni hatırla
            </label>

            <button type="submit" class="w-full rounded-xl bg-slate-950 px-4 py-3 text-sm font-semibold text-white hover:bg-slate-800">Giriş Yap</button>
        </form>

        <p class="mt-4 rounded-lg bg-slate-50 px-3 py-2.5 text-sm leading-relaxed text-slate-600">
            Yöneticinizden davet aldıysanız hesabınızı davet bağlantısından açabilirsiniz.
        </p>

        @if (\App\Models\SystemSetting::registrationEnabled())
        <p class="mt-6 text-center text-sm text-slate-500">
            Hesabınız yok mu?
            <a href="{{ route('register') }}" class="font-semibold text-slate-950">Üye olun</a>
        </p>
        @endif
    </div>
@endsection
