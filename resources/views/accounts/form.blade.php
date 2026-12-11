<form method="POST" action="{{ $action }}" class="space-y-4" data-account-form>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    @php
        $activeTenantAssignment = $account?->activeTenantAssignment;
        $fieldClass = $account
            ? 'w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-950 focus:outline-none'
            : 'w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none';
        $labelClass = $account ? 'mb-1 block text-sm font-medium text-slate-700' : 'mb-2 block text-sm font-medium text-slate-600';
        $sectionClass = $account ? 'rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5' : 'rounded-2xl bg-white p-4 shadow-sm md:p-6';
        $gridClass = $account ? 'grid gap-x-4 gap-y-3 sm:grid-cols-2' : 'grid gap-5 md:grid-cols-2';
    @endphp

    {{-- Hesap Türü, Daire & Kişisel Bilgiler --}}
    <div class="{{ $sectionClass }}">
        @if ($formTitle ?? null)
            <h2 class="{{ $account ? 'mb-3 text-lg font-semibold' : 'mb-5 text-2xl font-bold' }} text-slate-950">{{ $formTitle }}</h2>
        @endif
        <div class="{{ $gridClass }}">
            <div>
                <label for="type" class="{{ $labelClass }}">Hesap Türü</label>
                @if ($account)
                    <input type="hidden" id="type" name="type" value="{{ $account->type }}">
                    <div class="break-words rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">
                        {{ $account->type_label }}
                        <span class="text-xs text-slate-400 ml-2">(Değiştirilemez)</span>
                    </div>
                @else
                    <select id="type" name="type" required class="{{ $fieldClass }}">
                        <option value="owner"    @selected(old('type', $account?->type) === 'owner')>Kat Maliki</option>
                        <option value="tenant"   @selected(old('type', $account?->type) === 'tenant')>Kiracı</option>
                        <option value="supplier" @selected(old('type', $account?->type) === 'supplier')>Tedarikçi</option>
                    </select>
                @endif
                @error('type')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div data-unit-field class="{{ old('type', $account?->type ?? 'owner') === 'supplier' ? 'hidden' : '' }}">
                <label for="unit_id" class="{{ $labelClass }}">Daire Bağlantısı</label>
                @if ($account && in_array($account->type, [App\Models\Account::TYPE_OWNER, App\Models\Account::TYPE_TENANT]))
                    <input type="hidden" name="unit_id" value="{{ $account->unit_id }}">
                    <div class="break-words rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">
                        {{ $account->unit ? str_pad($account->unit->unit_no, 2, '0', STR_PAD_LEFT).' no.lu daire' : 'Daire yok' }}
                        <span class="text-xs text-slate-400 ml-2">(Değiştirilemez)</span>
                    </div>
                @else
                    <select id="unit_id" name="unit_id" class="{{ $fieldClass }}">
                        <option value="" disabled {{ old('unit_id', $account?->unit_id) ? '' : 'selected' }}>Daire seçiniz...</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" data-latest-tenant-move-out="{{ $unit->latest_tenant_move_out_date?->toDateString() }}" @selected((string) old('unit_id', $account?->unit_id) === (string) $unit->id)>{{ str_pad($unit->unit_no, 2, '0', STR_PAD_LEFT) }} no.lu daire</option>
                        @endforeach
                    </select>
                @endif
                @error('unit_id')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div data-default-category-field class="{{ old('type', $account?->type ?? 'owner') === 'supplier' ? '' : 'hidden' }}">
                <label for="default_category_id" class="{{ $labelClass }}">Kategori <span class="font-normal text-slate-400">(opsiyonel)</span></label>
                <select id="default_category_id" name="default_category_id" class="{{ $fieldClass }}">
                    <option value="">Kategori seçin</option>
                    @foreach ($categories ?? [] as $category)
                        <option value="{{ $category->id }}" @selected((string) old('default_category_id', $account?->default_category_id) === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('default_category_id')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div class="{{ $account ? 'min-w-0' : 'md:col-span-2' }}">
                <label for="name" class="{{ $labelClass }}">Adı Soyadı / Ünvan</label>
                <input id="name" name="name" value="{{ old('name', $account?->name) }}" required class="{{ $fieldClass }}">
                @error('name')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div>
                <label for="phone" class="{{ $labelClass }}">Telefon</label>
                @php
                    $phone = old('phone', \App\Support\TurkishPhone::forInput($account?->phone));
                @endphp
                <input id="phone" name="phone" type="tel" autocomplete="tel" pattern="{{ \App\Support\TurkishPhone::PATTERN }}" title="{{ \App\Support\TurkishPhone::MESSAGE }}" aria-describedby="account-phone-help" placeholder="(532)1234567" value="{{ is_string($phone) ? $phone : '' }}" class="{{ $fieldClass }}">
                <p id="account-phone-help" class="mt-1 text-xs text-slate-600">Alan koduyla birlikte rakamları yazın. Örn. (532)1234567.</p>
                @error('phone')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div>
                <label for="email" class="{{ $labelClass }}">E-posta</label>
                @if ($account?->loginEmailIsLocked())
                    <input type="hidden" name="email" value="{{ $account->email }}">
                    <div class="break-words rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $account->email }}</div>
                    <p class="mt-2 text-xs text-slate-500">Daveti kabul eden kişinin giriş e-postası. Buradan değiştirilemez.</p>
                @else
                    <input id="email" name="email" type="email" value="{{ old('email', $account?->email) }}" class="{{ $fieldClass }}">
                @endif
                @error('email')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                @if ($account)
                    @include('accounts._aidatcep', ['portalSummaryOnly' => true])
                @endif
            </div>
        </div>
    </div>

    {{-- Hesap Bilgileri --}}
    <div class="{{ $sectionClass }}">
        <h3 class="mb-3 text-sm font-semibold text-slate-900">Tarih ve Hesap Durumu</h3>
        <div class="{{ $gridClass }}">
            <div data-account-opening-date-field>
                @php
                    $openingLabel = match($account?->type) {
                        'tenant'   => 'Kiracı Giriş Tarihi',
                        default    => 'Hesap Açılış Tarihi',
                    };
                    $existingOpening = $account?->type === 'tenant'
                        ? ($activeTenantAssignment?->move_in_date?->format('Y-m-d') ?? $account?->account_opening_date?->format('Y-m-d'))
                        : $account?->account_opening_date?->format('Y-m-d');
                    $openingValue = old('account_opening_date', $existingOpening ?: ($account ? null : now()->toDateString()));
                @endphp
                <label for="account_opening_date" class="{{ $labelClass }}">{{ $openingLabel }}</label>
                <input id="account_opening_date" name="account_opening_date" type="date" @readonly($openingLocked ?? false) value="{{ $openingValue }}" @if ($firstActivityDate ?? null) max="{{ $firstActivityDate }}" @endif @if ($previousTenantMoveOutDate ?? null) min="{{ $previousTenantMoveOutDate }}" @endif class="{{ $fieldClass }}">
                @if ($firstActivityDate ?? null)
                    <p class="mt-2 text-xs text-slate-500">İlk hareket tarihi: {{ \Carbon\Carbon::parse($firstActivityDate)->format('d.m.Y') }}. Daha geç bir tarih seçilemez.</p>
                @endif
                @if ($previousTenantMoveOutDate ?? null)
                    <p class="mt-2 text-xs text-slate-500">Önceki kiracının çıkış tarihi: {{ \Carbon\Carbon::parse($previousTenantMoveOutDate)->format('d.m.Y') }}. Daha erken bir tarih seçilemez.</p>
                @endif
                @unless ($account)
                    <p data-tenant-date-hint class="mt-2 hidden text-xs text-slate-500"></p>
                @endunless
                @if ($openingLocked ?? false)
                    <p class="mt-2 text-xs text-amber-700">Açılış bakiyesi eşleştirildiği için bu tarih kilitlidir. Değiştirmek için önce açılışa bağlı eşleştirmeleri kaldırın.</p>
                @endif
                @error('account_opening_date')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            @unless ($account)
            <div>
                <label for="balance" class="{{ $labelClass }}">Açılış Bakiyesi</label>
                <input id="balance" name="balance" type="number" min="0" step="0.01" value="{{ old('balance', ($openingTransaction ?? null)?->amount ?? 0) }}" class="{{ $fieldClass }}">
                <p class="mt-2 text-xs text-slate-500">Geçmişten devreden tutardır; kasayı etkilemez. Mevcut kapatma ekranlarından eşleştirilir.</p>
                @error('balance')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>
                <div id="account-opening-side" class="md:col-span-2 {{ abs((float) old('balance', ($openingTransaction ?? null)?->amount ?? 0)) >= 0.01 ? '' : 'hidden' }}">
                    <p class="mb-2 text-sm font-medium text-slate-600">Girilen bakiye borç mu, alacak mı?</p>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-4 py-3 text-sm has-[:checked]:border-slate-950 has-[:checked]:bg-slate-50">
                            <input type="radio" name="opening_side" value="debit" @checked(old('opening_side', ($openingTransaction ?? null)?->type) === 'debit') class="h-4 w-4">
                            Borç
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-4 py-3 text-sm has-[:checked]:border-slate-950 has-[:checked]:bg-slate-50">
                            <input type="radio" name="opening_side" value="credit" @checked(old('opening_side', ($openingTransaction ?? null)?->type) === 'credit') class="h-4 w-4">
                            Alacak
                        </label>
                    </div>
                    <p class="mt-2 text-xs text-slate-400">Borç: hesap bize borçlu. Alacak: biz hesaba borçluyuz.</p>
                    @error('opening_side')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>

            @endunless

            <div class="{{ $account ? 'min-w-0' : 'md:col-span-2' }}">
                <label class="flex items-center gap-3 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account?->is_active ?? true)) class="rounded border-slate-300">
                    Aktif hesap
                </label>
            </div>
        </div>
    </div>

    <div class="flex justify-end">
        <button type="submit" class="w-full sm:w-auto rounded-lg bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">{{ $buttonText }}</button>
    </div>
</form>

<script>
    (() => {
        const form = document.querySelector('[data-account-form]');
        if (! form) {
            return;
        }

        const type = form.querySelector('#type');
        const unitField = form.querySelector('[data-unit-field]');
        const unitInput = form.querySelector('#unit_id');
        const accountOpeningDateField = form.querySelector('[data-account-opening-date-field]');
        const accountOpeningDateInput = form.querySelector('#account_opening_date');
        const tenantDateHint = form.querySelector('[data-tenant-date-hint]');
        const defaultCategoryField = form.querySelector('[data-default-category-field]');
        const defaultCategoryInput = form.querySelector('#default_category_id');
        const phone = form.querySelector('#phone');

        phone.addEventListener('input', () => {
            const value = phone.value;
            if (! /^\+?[0-9 ()-]*$/.test(value)) return;

            const compact = value.replace(/[ ()-]/g, '');
            const prefix = compact.match(/^(?:\+90|0090|0)(?=[2-589])/)?.[0] || '';
            const digits = compact.slice(prefix.length);
            if (! /^[2-589][0-9]*$/.test(digits) && digits !== '') return;

            const formatted = !digits || digits.startsWith('444')
                ? digits
                : '(' + digits.slice(0, 3) + (digits.length >= 3 ? ')' + digits.slice(3) : '');
            if (formatted === value) return;

            // Keep the caret after the same digit even when punctuation moves.
            const digitsBeforeCaret = value.slice(0, phone.selectionStart).replace(/\D/g, '').length;
            const prefixDigits = prefix.replace(/\D/g, '').length;
            const target = Math.max(0, digitsBeforeCaret - prefixDigits);
            let caret = target ? 0 : Number(formatted.startsWith('('));
            let seen = 0;
            while (seen < target && caret < formatted.length) {
                if (/[0-9]/.test(formatted[caret])) seen++;
                caret++;
            }

            phone.value = formatted;
            phone.setSelectionRange(caret, caret);
        });

        const toggleField = (field, input, show, required = false, clearWhenHidden = false) => {
            if (! field || ! input) return;
            field.classList.toggle('hidden', ! show);
            input.disabled = ! show;
            input.required = show && required;

            if (! show && clearWhenHidden) {
                input.value = '';
            }
        };

        const refreshTenantDate = () => {
            if (! tenantDateHint) return;
            const minDate = type.value === 'tenant' ? unitInput.selectedOptions[0]?.dataset.latestTenantMoveOut : '';
            accountOpeningDateInput.min = minDate || '';
            tenantDateHint.classList.toggle('hidden', ! minDate);
            tenantDateHint.textContent = minDate
                ? 'Bu daire için en erken kiracı giriş tarihi ' + minDate.split('-').reverse().join('.') + '.'
                : '';
        };

        const refresh = () => {
            const selectedType = type ? type.value : '';

            const requiresUnit = ['owner', 'tenant'].includes(selectedType);
            toggleField(unitField, unitInput, selectedType !== 'supplier', requiresUnit, selectedType === 'supplier');
            // Set empty value for supplier, first unit for others if not already selected
            if (selectedType === 'supplier' && unitInput) {
                unitInput.value = '';
            } else if (unitInput && !unitInput.value && unitInput.options.length > 0) {
                unitInput.value = unitInput.options[0].value;
            }
            // Hesap açılış tarihi: tüm hesap türleri için göster
            toggleField(accountOpeningDateField, accountOpeningDateInput, true, false, false);
            refreshTenantDate();
            if (defaultCategoryField && defaultCategoryInput) {
                toggleField(defaultCategoryField, defaultCategoryInput, selectedType === 'supplier', false, selectedType !== 'supplier');
            }
        };

        type.addEventListener('change', refresh);
        unitInput?.addEventListener('change', refreshTenantDate);
        refresh();

        const balanceInput = form.querySelector('#balance');
        const openingSide = form.querySelector('#account-opening-side');
        const syncOpeningSide = () => {
            if (! balanceInput || ! openingSide) return;
            const hasBalance = Math.abs(parseFloat(balanceInput.value || '0')) >= 0.01;
            openingSide.classList.toggle('hidden', ! hasBalance);
            openingSide.querySelectorAll('input[name="opening_side"]').forEach((input) => {
                input.disabled = ! hasBalance;
                if (! hasBalance) input.checked = false;
            });
        };
        balanceInput?.addEventListener('input', syncOpeningSide);
        syncOpeningSide();

        form.addEventListener('submit', () => {
            const submitButton = form.querySelector('button[type="submit"]');
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = 'Kaydediliyor...';
            }
        });
    })();
</script>
