@extends('layouts.apartment-setup')

@section('setup_width', '44rem')
@section('setup_description')
    {{ $apartment->name }}
@endsection

@section('wizard_steps')
    @include('apartments.wizard._steps', ['activeStep' => 3])
@endsection

@section('content')
    <div class="mb-4">
        <h1 class="text-xl font-bold text-slate-950 sm:text-2xl">Kasa Oluşturun</h1>
        <p class="mt-1 text-sm text-slate-600">Aidat tahsilatlarını ve ödemeleri kaydetmek için ilk kasanızı oluşturun.</p>
    </div>

    <form method="POST" action="{{ route('apartments.wizard.cash-box.store', $apartment) }}" class="max-w-2xl rounded-2xl bg-white p-4 shadow-sm sm:p-5">
        @csrf
        <div class="space-y-3">
            <div>
                <label for="name" class="text-sm font-medium text-slate-700">Kasa Adı</label>
                <input id="name" name="name" value="{{ old('name', 'Nakit Kasa') }}" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-slate-950 focus:outline-none" placeholder="Nakit Kasa">
                @error('name')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <details class="rounded-xl border border-slate-200 p-3" @if(old('description') || old('bank_name') || old('account_number') || old('iban') || $errors->hasAny(['description', 'bank_name', 'account_number', 'iban'])) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-slate-700">Açıklama ve banka bilgileri <span class="font-normal text-slate-500">(isteğe bağlı)</span></summary>
                <div class="mt-3 space-y-3">
                    <div>
                        <label for="description" class="text-sm font-medium text-slate-700">Açıklama</label>
                        <input id="description" name="description" value="{{ old('description') }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-slate-950 focus:outline-none" placeholder="Kasanın kullanım amacı">
                        @error('description')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="bank_name" class="text-sm font-medium text-slate-700">Banka Adı</label>
                            <input id="bank_name" name="bank_name" value="{{ old('bank_name') }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-slate-950 focus:outline-none">
                            @error('bank_name')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                        </div>

                        <div>
                            <label for="account_number" class="text-sm font-medium text-slate-700">Hesap No</label>
                            <input id="account_number" name="account_number" value="{{ old('account_number') }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-slate-950 focus:outline-none">
                            @error('account_number')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div>
                        <label for="iban" class="text-sm font-medium text-slate-700">IBAN</label>
                        <input id="iban" name="iban" value="{{ old('iban') }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-slate-950 focus:outline-none">
                        @error('iban')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                    </div>
                </div>
            </details>

            @php
                $openingBalance = old('opening_balance', 0);
                $hasOpeningBalance = is_numeric($openingBalance) && round((float) $openingBalance, 2) >= 0.01;
            @endphp
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <div class="grid grid-cols-2 gap-3">
                    <div class="min-w-0">
                        <label for="opening_balance" class="block text-sm font-semibold text-slate-900">Açılış bakiyesi</label>
                        <div class="relative mt-1">
                            <input id="opening_balance" name="opening_balance" type="number" min="0" step="0.01" inputmode="decimal" value="{{ is_scalar($openingBalance) ? $openingBalance : '' }}" aria-describedby="opening-balance-help" class="w-full rounded-lg border border-slate-300 bg-white py-2 pl-3 pr-12 text-sm">
                            <span aria-hidden="true" class="pointer-events-none absolute inset-y-0 right-7 flex items-center text-sm text-slate-500">₺</span>
                        </div>
                        <p id="opening-balance-help" class="mt-1 text-xs text-slate-600">Bakiye yoksa boş veya 0 bırakabilirsiniz.</p>
                        @error('opening_balance')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                    </div>
                    <fieldset id="opening-balance-details" class="min-w-0" @if (! $hasOpeningBalance) hidden disabled @endif>
                        <label for="opening_side" class="block text-sm font-semibold text-slate-900">Açılış yönü</label>
                        <select id="opening_side" name="opening_side" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option value="">Yön seçin</option>
                            <option value="income" @selected($hasOpeningBalance && old('opening_side') === 'income')>Giriş</option>
                            <option value="expense" @selected($hasOpeningBalance && old('opening_side') === 'expense')>Çıkış</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Kasada para varsa Giriş’i seçin.</p>
                        @error('opening_side')<div class="mt-1 text-sm text-red-600">{{ $message }}</div>@enderror
                    </fieldset>
                </div>
                <p class="mt-3 text-sm text-slate-700">Apartmanın hesap açılış tarihi <time datetime="{{ $openingDate->toDateString() }}" class="font-semibold">{{ $openingDate->format('d.m.Y') }}</time>. Açılış bakiyesi bu tarihe kaydedilir.</p>
            </div>
        </div>

        <div class="mt-4 flex items-center justify-end gap-3">
            <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Kaydet ve Devam Et</button>
        </div>
    </form>
    <script>
        (() => {
            const balance = document.getElementById('opening_balance');
            const details = document.getElementById('opening-balance-details');
            const side = document.getElementById('opening_side');

            const syncOpeningDetails = () => {
                const hasBalance = Math.round(balance.valueAsNumber * 100) > 0;
                details.hidden = !hasBalance;
                details.disabled = !hasBalance;

                if (!hasBalance) {
                    side.value = '';
                }
            };

            balance.addEventListener('input', syncOpeningDetails);
            window.addEventListener('pageshow', syncOpeningDetails);
            syncOpeningDetails();
        })();
    </script>
@endsection
