@extends('layouts.app')

@section('title', 'Hesabım')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-slate-950">Hesabım</h1>
        @if ($remainingApartments > 0)
            <form method="POST" action="{{ route('profile.open-apartment') }}">
                @csrf
                <button type="submit" class="rounded-xl border border-emerald-200 bg-white px-4 py-2.5 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Apartman Oluştur</button>
            </form>
        @endif
    </div>

    <div class="grid items-start gap-5 xl:grid-cols-5">
        <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 xl:col-span-3" aria-labelledby="contact-details-title">
            <h2 id="contact-details-title" class="text-lg font-semibold text-slate-950">İletişim bilgileri</h2>
            <p class="mt-1 text-sm text-slate-600">Ödeme işlemlerinde bu iletişim bilgileri kullanılır.</p>
            <form method="POST" action="{{ route('profile.update') }}" class="mt-5 grid gap-5 sm:grid-cols-2">
                @csrf
                @method('PATCH')
                <div>
                    <label class="mb-2 block text-sm font-medium text-slate-600" for="name">Ad Soyad</label>
                    <input id="name" name="name" maxlength="60" type="text" autocomplete="name" value="{{ old('name', $user->name) }}" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    @error('name')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <p class="mb-2 text-sm font-medium text-slate-600">E-posta</p>
                    <p class="break-all rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">{{ $user->email }}</p>
                    <p class="mt-1 text-xs text-slate-500">Bu adresle giriş yaparsınız.</p>
                </div>
                <div>
                    <label class="mb-2 block text-sm font-medium text-slate-600" for="phone">Telefon *</label>
                    <input id="phone" required name="phone" type="tel" inputmode="numeric" pattern="[1-9][0-9]{9}" maxlength="10" autocomplete="tel-national" placeholder="5551234567" title="Başında 0 olmadan 10 hane girin. Örnek: 5551234567" aria-describedby="phone-format" value="{{ old('phone', $user->phone) }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    <p id="phone-format" class="mt-1 text-xs text-slate-500">Başında 0 olmadan 10 hane.</p>
                    @error('phone')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-2 block text-sm font-medium text-slate-600" for="address">İletişim adresi *</label>
                    <textarea id="address" name="address" required maxlength="400" rows="3" autocomplete="street-address" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ old('address', $user->address) }}</textarea>
                    @error('address')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="border-t border-slate-100 pt-4 sm:col-span-2">
                    <button type="submit" class="rounded-xl bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Bilgileri kaydet</button>
                </div>
            </form>
        </section>

        <div class="grid min-w-0 gap-5 xl:col-span-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="security-title">
                <h2 id="security-title" class="text-lg font-semibold text-slate-950">Hesap güvenliği</h2>
                <button type="button" data-password-open class="mt-3 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Parola değiştir</button>
            </section>
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="accepted-documents-title">
                <h2 id="accepted-documents-title" class="text-lg font-semibold text-slate-950">Onaylanan belgeler</h2>
                <p class="mt-1 text-sm text-slate-500">Kabul ettiğiniz aydınlatma ve sözleşmeler.</p>
                @if ($acceptances->isEmpty())
                    <p class="mt-4 text-sm text-slate-500">Henüz onaylanmış bir belge yok.</p>
                @else
                    <ul class="mt-4 divide-y divide-slate-200">
                        @foreach ($acceptances as $acceptance)
                            <li class="py-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <div class="text-sm font-semibold text-slate-900">{{ \App\Support\LegalConsent::label($acceptance->document_key) }}</div>
                                        @if ($acceptance->order)
                                            <div class="mt-0.5 text-xs text-slate-500">Sipariş {{ $acceptance->order->order_number }}</div>
                                        @elseif ($acceptance->apartment)
                                            <div class="mt-0.5 text-xs text-slate-500">{{ $acceptance->apartment->name }}</div>
                                        @endif
                                    </div>
                                    <div class="shrink-0 text-right text-xs text-slate-500">
                                        <div>{{ $acceptance->accepted_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</div>
                                        <div>Sürüm {{ $acceptance->document_version }}</div>
                                    </div>
                                </div>
                                @if (filled($acceptance->accepted_content))
                                    <details class="mt-2">
                                        <summary class="cursor-pointer text-xs font-semibold text-slate-600">Kabul edilen metin</summary>
                                        <div class="mt-2 whitespace-pre-wrap rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm text-slate-700">{{ $acceptance->accepted_content }}</div>
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($remainingApartments === 0)
                <section id="apartment-management" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 sm:p-6" aria-labelledby="apartment-management-title">
                    <h2 id="apartment-management-title" class="text-lg font-semibold text-emerald-950">AidatCep’te apartman yönetimi</h2>
                    <p class="mt-2 text-sm leading-relaxed text-emerald-900">Apartman oluşturma hakkı talep etmek için AidatCep’e e-posta gönderin. Hakkınız tanımlandığında apartman kurulumuna başlayabilirsiniz.</p>
                    <a href="mailto:info@aidatcep.com" class="mt-3 inline-flex text-sm font-semibold text-emerald-800 underline">info@aidatcep.com</a>
                </section>
            @endif
        </div>
    </div>
    @php
        $passwordDialogOpen = $errors->has('current_password') || $errors->has('password');
    @endphp
    <div id="password-dialog" @class([
        'fixed inset-0 z-50 items-center justify-center bg-black/50 p-4',
        'flex' => $passwordDialogOpen,
        'hidden' => ! $passwordDialogOpen,
    ]) role="dialog" aria-modal="true" aria-labelledby="password-dialog-title">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h2 id="password-dialog-title" class="text-base font-bold text-slate-950">Yeni parola</h2>
            <p class="mt-1 text-sm text-slate-500">Mevcut parolanızı yazıp yeni bir parola belirleyin.</p>
            <form method="POST" action="{{ route('profile.password') }}" class="mt-5 space-y-4">
                @csrf
                @method('PATCH')
                <div>
                    <label class="mb-2 block text-sm font-medium text-slate-600" for="current_password">Mevcut parola</label>
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    @error('current_password')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-2 block text-sm font-medium text-slate-600" for="password">Yeni parola</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    @error('password')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-2 block text-sm font-medium text-slate-600" for="password_confirmation">Yeni parola tekrar</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                </div>
                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" data-password-close class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
                    <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Parolayı kaydet</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const dialog = document.getElementById('password-dialog');
            const open = function () {
                dialog.classList.remove('hidden');
                dialog.classList.add('flex');
                const field = document.getElementById('current_password');
                if (field) field.focus();
            };
            const close = function () {
                dialog.classList.add('hidden');
                dialog.classList.remove('flex');
            };
            document.querySelectorAll('[data-password-open]').forEach(function (button) {
                button.addEventListener('click', open);
            });
            document.querySelectorAll('[data-password-close]').forEach(function (button) {
                button.addEventListener('click', close);
            });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) close();
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && ! dialog.classList.contains('hidden')) close();
            });
        })();
    </script>
@endsection
