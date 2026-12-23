@extends('layouts.app')

@section('title', 'Hesabım')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-slate-950">Hesabım</h1>
        <button type="button" data-password-open class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Parola değiştir</button>
    </div>

    <div class="grid items-start gap-5">
        <section class="min-w-0 overflow-hidden rounded-2xl bg-white shadow-sm" aria-labelledby="contact-details-title">
            <div class="border-b border-slate-100 px-4 py-4 md:px-6">
                <h2 id="contact-details-title" class="text-lg font-bold text-slate-950">İletişim bilgileri</h2>
                <p class="mt-1 text-sm text-slate-600">Ödeme işlemlerinde bu iletişim bilgileri kullanılır.</p>
            </div>
            <form method="POST" action="{{ route('profile.update') }}" class="grid gap-x-4 gap-y-3 p-4 sm:grid-cols-2 md:px-6 lg:grid-cols-3">
                @csrf
                @method('PATCH')
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-600" for="name">Ad Soyad</label>
                    <input id="name" name="name" maxlength="60" type="text" autocomplete="name" value="{{ old('name', $user->name) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-950 focus:outline-none">
                    @error('name')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <p class="mb-1 text-sm font-medium text-slate-600">E-posta</p>
                    <p class="break-all rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $user->email }}</p>
                    <p class="mt-1 text-xs text-slate-500">Bu adresle giriş yaparsınız.</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-600" for="phone">Telefon *</label>
                    <input id="phone" required name="phone" type="tel" pattern="(?:\+90)?[1-9][0-9]{9}" maxlength="13" autocomplete="tel" placeholder="5551234567" title="Başında 0 olmadan 10 hane girin. Örnek: 5551234567" aria-describedby="phone-format" value="{{ old('phone', $user->phone) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-950 focus:outline-none">
                    <p id="phone-format" class="mt-1 text-xs text-slate-500">Başında 0 olmadan 10 hane.</p>
                    @error('phone')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="mb-1 block text-sm font-medium text-slate-600" for="address">İletişim adresi *</label>
                    <textarea id="address" name="address" required maxlength="400" rows="2" autocomplete="street-address" aria-describedby="contact-address-help" @if (request()->query('complete') === 'address') autofocus @endif class="w-full scroll-mt-24 rounded-lg border border-slate-300 px-3 py-2 text-sm target:border-emerald-500 target:ring-2 target:ring-emerald-100">{{ old('address', $user->address) }}</textarea>
                    <p id="contact-address-help" class="mt-1 text-xs text-slate-500">Hesabınıza ait iletişim adresini girin. Fatura adresi, fatura profilinizde ayrıca saklanır.</p>
                    @error('address')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="border-t border-slate-100 pt-3 sm:col-span-2 lg:col-span-3">
                    <button type="submit" class="rounded-xl bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Bilgileri kaydet</button>
                </div>
            </form>
        </section>

        <section class="min-w-0 overflow-hidden rounded-2xl bg-white shadow-sm" aria-labelledby="accepted-documents-title">
            <div class="border-b border-slate-100 px-4 py-4 md:px-6">
                <h2 id="accepted-documents-title" class="text-lg font-bold text-slate-950">Onaylanan belgeler</h2>
            </div>
            <ul class="divide-y divide-slate-100 px-4 md:px-6">
                @forelse ($acceptances as $acceptance)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-4">
                        <div class="min-w-0">
                            <h3 class="break-words text-sm font-semibold text-slate-950">{{ \App\Support\LegalConsent::label($acceptance->document_key) }}</h3>
                            <p class="mt-1 text-xs text-slate-500">{{ $acceptance->accepted_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') }} · Sürüm {{ $acceptance->document_version }}</p>
                        </div>
                        @if (filled($acceptance->accepted_content))
                            <button type="button" data-document-open="accepted-document-{{ $acceptance->id }}" aria-haspopup="dialog" class="min-h-10 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Metni görüntüle</button>
                            <dialog id="accepted-document-{{ $acceptance->id }}" aria-labelledby="accepted-document-title-{{ $acceptance->id }}" class="m-auto w-[calc(100%-2rem)] max-w-2xl overflow-hidden rounded-2xl bg-white shadow-xl backdrop:bg-slate-950/50">
                                <div class="flex max-h-[85dvh] flex-col">
                                    <header class="shrink-0 border-b border-slate-100 px-4 py-4 md:px-6">
                                        <h3 id="accepted-document-title-{{ $acceptance->id }}" class="break-words text-lg font-bold text-slate-950">{{ \App\Support\LegalConsent::label($acceptance->document_key) }}</h3>
                                        @include('legal.version-metadata', ['documentVersion' => $acceptance->document_version, 'publicationDate' => $acceptance->legalDocumentVersion?->published_at])
                                    </header>
                                    <div tabindex="0" role="region" aria-label="Kabul edilen metin" class="min-h-0 overflow-y-auto overscroll-contain whitespace-pre-wrap break-words px-4 py-4 text-sm leading-relaxed text-slate-700 md:px-6">{{ $acceptance->accepted_content }}</div>
                                    <form method="dialog" class="flex shrink-0 justify-end border-t border-slate-100 px-4 py-4 md:px-6">
                                        <button autofocus class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Kapat</button>
                                    </form>
                                </div>
                            </dialog>
                        @endif
                    </li>
                @empty
                    <li class="py-4 text-sm text-slate-500">Henüz onaylanmış bir belge yok.</li>
                @endforelse
            </ul>
        </section>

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
        document.querySelectorAll('[data-document-open]').forEach((button) => {
            button.addEventListener('click', () => document.getElementById(button.dataset.documentOpen).showModal());
        });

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
