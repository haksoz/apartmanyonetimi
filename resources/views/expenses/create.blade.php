@extends('layouts.app')

@section('content')
    @php
        $selectedAccount = $accounts->firstWhere('id', (int) old('account_id', $selectedAccountId ?? 0));
    @endphp

    {{-- Breadcrumb + Hızlı Buton --}}
    <div class="mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="flex items-center gap-2 text-sm text-slate-400">
            <a href="{{ route('accounts.index') }}" class="hover:text-slate-600">Hesaplar</a>
            @if ($selectedAccount)
                <span>/</span>
                <a href="{{ route('accounts.show', $selectedAccount) }}" class="text-slate-500 hover:text-slate-600">
                    @if ($selectedAccount->unit)
                        Daire {{ str_pad($selectedAccount->unit->unit_no, 2, '0', STR_PAD_LEFT) }}
                    @else
                        {{ $selectedAccount->type_label }}
                    @endif
                </a>
            @endif
        </div>
        <div class="flex gap-2">
            <a href="{{ route('expenses.index') }}" class="flex-1 md:flex-none rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 text-center hover:bg-slate-50">Giderlere Dön</a>
        </div>
    </div>

    <form id="expense-create-form" method="POST" action="{{ route('expenses.store') }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <input type="hidden" name="expense_relation" value="{{ $selectedRelation }}">
        <input type="hidden" name="submission_token" value="{{ $submissionToken }}">

        <div class="rounded-2xl bg-white p-6 shadow-sm">
            <h1 class="text-2xl font-bold text-slate-950">Gider Ekle</h1>
            <p class="mt-2 text-sm font-semibold text-sky-700">{{ \App\Enums\ExpenseRelation::from($selectedRelation)->label() }}</p>
            @error('expense_relation')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            <p class="mt-1 text-sm text-slate-500">{{ $apartment->name }} için yeni gider kaydı oluşturun.</p>

            <div class="mt-5 grid gap-5 border-t border-slate-100 pt-5 md:grid-cols-2">
                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <label for="account_id" class="text-sm font-medium text-slate-600">Hesap / Tedarikçi</label>
                        <button type="button" id="open-supplier-modal" class="text-xs font-semibold text-emerald-600 hover:text-emerald-700">+ Yeni Tedarikçi Ekle</button>
                    </div>
                    <select id="account_id" name="account_id" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                        <option value="">Hesap seçmeden kaydet</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" @selected((string) old('account_id', $selectedAccountId ?? '') === (string) $account->id)>{{ $account->name }} ({{ $account->type_label }})</option>
                        @endforeach
                    </select>
                    @error('account_id')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label for="category_id" class="mb-2 block text-sm font-medium text-slate-600">Kategori</label>
                    <select id="category_id" name="category_id" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                        <option value="">Kategori seçin</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @if ($categories->isEmpty())
                        <p id="expense-category-empty" class="mt-2 text-sm text-amber-700">Bu gider türüne uygun aktif kategori bulunamadı. Yeni Tedarikçi Ekle penceresinden veya Kategoriler ekranından kategori tanımlayabilirsiniz.</p>
                    @endif
                    @error('category_id')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label for="expense_date" class="mb-2 block text-sm font-medium text-slate-600">Gider Tarihi</label>
                    <input id="expense_date" name="expense_date" type="date" value="{{ old('expense_date', now()->toDateString()) }}" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    @error('expense_date')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label for="due_date" class="mb-2 block text-sm font-medium text-slate-600">Son Ödeme Tarihi <span class="font-normal text-slate-400">(opsiyonel)</span></label>
                    <input id="due_date" name="due_date" type="date" value="{{ old('due_date') }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    @error('due_date')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label for="amount" class="mb-2 block text-sm font-medium text-slate-600">Tutar</label>
                    <input id="amount" name="amount" type="number" min="0.01" step="0.01" value="{{ old('amount') }}" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    @error('amount')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label for="description" class="mb-2 block text-sm font-medium text-slate-600">Açıklama</label>
                    <input id="description" name="description" value="{{ old('description') }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none" placeholder="Fatura no, dönem veya kısa açıklama">
                    @error('description')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>


            </div>
        </div>

        {{-- Dokümanlar --}}
        <div class="rounded-2xl bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-slate-700 mb-4">Doküman</h3>
            <div>
                <label for="document" class="mb-2 block text-sm font-medium text-slate-600">Dosya / Fotoğraf</label>
                <input id="document" name="document" type="file" accept="image/*,.pdf,application/pdf" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none file:mr-4 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                <p class="mt-1 text-xs text-slate-500">Mobilden fatura/fiş fotoğrafı çekebilir veya PDF yükleyebilirsiniz. Maks. 10 MB.</p>
                @error('document')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>
        </div>

        {{-- Ödeme Bilgisi --}}
        <div class="rounded-2xl bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-slate-700 mb-4">Ödeme Bilgisi</h3>
            <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-4 text-sm text-slate-700 cursor-pointer" id="is-paid-label">
                <input type="checkbox" name="is_paid" id="is_paid" value="1" @checked(old('is_paid')) class="rounded border-slate-300">
                Bu gider ödendi
            </label>

            <div id="payment-fields" class="hidden mt-4 grid gap-5 md:grid-cols-2">
                <div>
                    <label for="payment_date" class="mb-2 block text-sm font-medium text-slate-600">Ödeme Tarihi</label>
                    <input id="payment_date" name="payment_date" type="date" value="{{ old('payment_date', now()->toDateString()) }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    @error('payment_date')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label for="cash_box_id" class="mb-2 block text-sm font-medium text-slate-600">Ödeme Yapılan Kasa</label>
                    <select id="cash_box_id" name="cash_box_id" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                        <option value="">Kasa seçin</option>
                        @foreach ($cashBoxes as $cashBox)
                            <option value="{{ $cashBox->id }}" @selected((string) old('cash_box_id') === (string) $cashBox->id)>{{ $cashBox->name }}</option>
                        @endforeach
                    </select>
                    @error('cash_box_id')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button id="expense-submit-button" type="submit" class="w-full md:w-auto rounded-xl bg-slate-950 px-8 py-3 text-sm font-semibold text-white hover:bg-slate-800 disabled:cursor-wait disabled:opacity-60">Gideri Kaydet</button>
        </div>
    </form>

    <script>
        (() => {
            const form = document.getElementById('expense-create-form');
            const submitButton = document.getElementById('expense-submit-button');

            form?.addEventListener('submit', (event) => {
                if (form.dataset.submitting === 'true') {
                    event.preventDefault();
                    return;
                }

                form.dataset.submitting = 'true';
                submitButton.disabled = true;
                submitButton.setAttribute('aria-busy', 'true');
                submitButton.textContent = 'Kaydediliyor...';
            });
        })();

        // Global scope for access from modal script
        const accountCategoryMap = {!! $accountCategoryMap !!};

        (() => {
            // Use global accountCategoryMap

            const accountSelect = document.getElementById('account_id');
            const categorySelect = document.getElementById('category_id');
            const expenseDateInput = document.getElementById('expense_date');
            const descriptionInput = document.getElementById('description');
            const isPaidCheckbox = document.getElementById('is_paid');
            const paymentFields = document.getElementById('payment-fields');
            const dueDateInput = document.getElementById('due_date');
            let isDueDateManuallySet = !!dueDateInput?.value;

            // Auto-fill category from selected account's default
            const fillCategoryFromAccount = () => {
                const accountId = accountSelect.value;
                if (accountId && accountCategoryMap[accountId]) {
                    const defaultCatId = accountCategoryMap[accountId].toString();
                    const option = [...categorySelect.options].find(o => o.value === defaultCatId);
                    if (option && !categorySelect.value) {
                        categorySelect.value = defaultCatId;
                        categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                }
            };

            accountSelect?.addEventListener('change', () => {
                categorySelect.value = '';
                fillCategoryFromAccount();
            });

            // Toggle payment fields visibility
            const togglePaymentFields = () => {
                if (isPaidCheckbox.checked) {
                    paymentFields.classList.remove('hidden');
                } else {
                    paymentFields.classList.add('hidden');
                }
            };

            isPaidCheckbox?.addEventListener('change', togglePaymentFields);
            togglePaymentFields();

            const months = {
                '01': 'Ocak', '02': 'Şubat', '03': 'Mart', '04': 'Nisan',
                '05': 'Mayıs', '06': 'Haziran', '07': 'Temmuz', '08': 'Ağustos',
                '09': 'Eylül', '10': 'Ekim', '11': 'Kasım', '12': 'Aralık'
            };



            const syncDueDate = () => {
                const dateVal = expenseDateInput?.value;
                if (dateVal && !isDueDateManuallySet) {
                    const dueDate = new Date(dateVal);
                    dueDate.setDate(dueDate.getDate() + 15);
                    const year = dueDate.getFullYear();
                    const month = String(dueDate.getMonth() + 1).padStart(2, '0');
                    const day = String(dueDate.getDate()).padStart(2, '0');
                    dueDateInput.value = `${year}-${month}-${day}`;
                }
            };

            const updateDescription = () => {
                if (descriptionInput.value && descriptionInput.dataset.userEdited) return;
                const period = expenseDateInput?.value?.substring(0, 7);
                const categoryOption = categorySelect.options[categorySelect.selectedIndex];
                const categoryName = categoryOption ? categoryOption.text : '';

                if (period && categoryName) {
                    const [year, month] = period.split('-');
                    const monthName = months[month] || month;
                    descriptionInput.value = `${year} ${monthName} - ${categoryName}`;
                }
            };

            expenseDateInput?.addEventListener('change', () => {
                syncDueDate();
                updateDescription();
            });

            dueDateInput?.addEventListener('input', () => {
                isDueDateManuallySet = dueDateInput.value !== '';
                updateDescription();
            });

            categorySelect?.addEventListener('change', () => {
                descriptionInput.dataset.userEdited = '';
                updateDescription();
            });

            descriptionInput?.addEventListener('input', () => {
                descriptionInput.dataset.userEdited = '1';
            });

            // Init
            syncDueDate();

            // On page load: if account is pre-selected, fill category
            if (accountSelect?.value) fillCategoryFromAccount();
        })();
    </script>

    {{-- Supplier Modal --}}
    <div id="supplier-modal" class="fixed inset-0 z-50 hidden">
        <div class="fixed inset-0 bg-black/50" id="modal-overlay"></div>
        <div class="fixed inset-0 flex items-center justify-center p-4">
            <div class="max-h-full w-full max-w-md overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-lg font-bold text-slate-950">Yeni Tedarikçi Ekle</h3>
                    <button type="button" id="close-supplier-modal" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
                <form id="supplier-category-form" method="POST" action="{{ route('categories.store', [], false) }}">
                    @csrf
                    <input type="hidden" name="expense_relation" value="{{ $selectedRelation }}">
                </form>
                <form id="supplier-form" class="space-y-4">
                    <input type="hidden" name="type" value="supplier">
                    <input type="hidden" name="apartment_id" value="{{ $apartment->id }}">
                    @csrf

                    <div>
                        <label class="mb-2 block text-sm font-semibold text-slate-700">Tedarikçi Adı</label>
                        <input type="text" name="name" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none" placeholder="Örn. A Enerji, Su ve Kanalizasyon">
                    </div>

                    <div>
                        <label for="supplier-category" class="mb-2 block text-sm font-semibold text-slate-700">Kategori <span class="font-normal text-slate-400">(opsiyonel)</span></label>
                        <select id="supplier-category" name="default_category_id" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                            <option value="">Kategori seçin</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                        <details id="supplier-category-quick-add" class="mt-2">
                            <summary class="cursor-pointer text-sm font-semibold text-emerald-700">Yeni Kategori Ekle</summary>
                            <div class="mt-2 grid gap-2 rounded-xl border border-slate-200 p-3">
                                <label for="supplier-category-name" class="text-sm font-semibold text-slate-700">Kategori Adı</label>
                                <input id="supplier-category-name" form="supplier-category-form" name="name" required maxlength="255"
                                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                <p id="supplier-category-error" role="alert" class="text-sm text-red-700" hidden></p>
                                <button id="supplier-category-save" form="supplier-category-form" type="submit"
                                        class="justify-self-start rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                                    Kategoriyi Kaydet
                                </button>
                            </div>
                        </details>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">Açılış Tarihi</label>
                            <input type="date" name="account_opening_date" value="{{ now()->toDateString() }}" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                        </div>
                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">Açılış Bakiyesi</label>
                            <input type="number" id="supplier-balance" name="balance" min="0" step="0.01" value="0" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                        </div>
                    </div>

                    <div id="supplier-opening-side" class="hidden">
                        <p class="mb-2 text-sm font-semibold text-slate-700">Girilen bakiye borç mu, alacak mı?</p>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-4 py-3 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                                <input type="radio" name="opening_side" value="debit" class="h-4 w-4 accent-emerald-600">
                                Borç
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-4 py-3 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                                <input type="radio" name="opening_side" value="credit" class="h-4 w-4 accent-emerald-600">
                                Alacak
                            </label>
                        </div>
                    </div>

                    <div class="flex gap-3">
                        <button type="button" id="cancel-supplier" class="flex-1 rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">İptal</button>
                        <button type="submit" class="flex-1 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white hover:bg-emerald-700">Kaydet</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const modal = document.getElementById('supplier-modal');
            const overlay = document.getElementById('modal-overlay');
            const openBtn = document.getElementById('open-supplier-modal');
            const closeBtn = document.getElementById('close-supplier-modal');
            const cancelBtn = document.getElementById('cancel-supplier');
            const supplierForm = document.getElementById('supplier-form');
            const supplierSubmit = supplierForm.querySelector('button[type="submit"]:not([form])');
            const categoryForm = document.getElementById('supplier-category-form');
            const categoryQuickAdd = document.getElementById('supplier-category-quick-add');
            const categorySave = document.getElementById('supplier-category-save');
            const categoryError = document.getElementById('supplier-category-error');
            const supplierCategory = document.getElementById('supplier-category');
            const expenseCategory = document.getElementById('category_id');
            const accountSelect = document.getElementById('account_id');
            const balanceInput = document.getElementById('supplier-balance');
            const openingSide = document.getElementById('supplier-opening-side');

            const syncOpeningSide = () => {
                const hasBalance = Math.abs(parseFloat(balanceInput?.value || '0')) >= 0.01;
                openingSide?.classList.toggle('hidden', !hasBalance);
                openingSide?.querySelectorAll('input[name="opening_side"]').forEach((input) => {
                    input.disabled = !hasBalance;
                    if (!hasBalance) input.checked = false;
                });
            };

            const openModal = () => {
                modal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
                syncOpeningSide();
            };

            const closeModal = () => {
                if (categorySave.disabled) return;
                modal.classList.add('hidden');
                document.body.style.overflow = '';
                supplierForm.reset();
                categoryForm.reset();
                categoryQuickAdd.open = false;
                categoryError.hidden = true;
                syncOpeningSide();
            };

            balanceInput?.addEventListener('input', syncOpeningSide);

            openBtn?.addEventListener('click', openModal);
            closeBtn?.addEventListener('click', closeModal);
            cancelBtn?.addEventListener('click', closeModal);
            overlay?.addEventListener('click', closeModal);

            categoryForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (supplierSubmit.disabled || categorySave.disabled) return;

                categoryError.hidden = true;
                categorySave.disabled = true;
                supplierSubmit.disabled = true;
                try {
                    const response = await fetch(categoryForm.action, {
                        method: 'POST',
                        body: new FormData(categoryForm),
                        headers: { 'Accept': 'application/json' },
                    });
                    const data = await response.json().catch(() => null);
                    if (!response.ok || !data?.category) {
                        throw new Error(data?.errors?.name?.[0] || data?.message || 'Kategori kaydedilemedi.');
                    }

                    const { id, name } = data.category;
                    supplierCategory.add(new Option(name, id));
                    supplierCategory.value = String(id);
                    expenseCategory.add(new Option(name, id));
                    document.getElementById('expense-category-empty')?.remove();
                    categoryForm.reset();
                    categoryQuickAdd.open = false;
                    supplierCategory.focus();
                } catch (error) {
                    categoryError.textContent = error.message || 'Kategori kaydedilemedi.';
                    categoryError.hidden = false;
                } finally {
                    categorySave.disabled = false;
                    supplierSubmit.disabled = false;
                }
            });

            supplierForm?.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (supplierSubmit.disabled) return;
                const formData = new FormData(supplierForm);

                try {
                    supplierSubmit.disabled = true;
                    supplierSubmit.textContent = 'Kaydediliyor...';

                    const response = await fetch('{{ route('accounts.store', [], false) }}', {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        }
                    });

                    const data = await response.json();

                    if (response.ok && data.account) {
                        const option = document.createElement('option');
                        option.value = data.account.id;
                        option.textContent = `${data.account.name} (${data.account.type})`;
                        option.selected = true;
                        accountSelect.appendChild(option);
                        // Update category map with new account's default
                        if (data.account.default_category_id) {
                            accountCategoryMap[data.account.id] = data.account.default_category_id;
                        }
                        closeModal();
                        // Trigger auto-fill
                        accountSelect.dispatchEvent(new Event('change'));
                    } else {
                        const details = data.errors
                            ? Object.values(data.errors).flat().join('\n')
                            : (data.message || 'Tedarikçi oluşturulamadı');
                        alert(details);
                    }
                } catch (error) {
                    alert('Hata: ' + error.message);
                } finally {
                    supplierSubmit.disabled = false;
                    supplierSubmit.textContent = 'Kaydet';
                }
            });
        })();
    </script>
@endsection
