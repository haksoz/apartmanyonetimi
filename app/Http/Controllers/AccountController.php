<?php

namespace App\Http\Controllers;

use App\Enums\DueType;
use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Apartment;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\Due;
use App\Models\Expense;
use App\Models\TenantAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Models\CashBox;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Services\DueCollectionGuard;
use App\Services\DueCollectionReplay;
use App\Services\LateCompensationBalances;
use App\Support\AidatPeriodReconciliation;
use App\Support\BulkImportGuard;
use App\Support\CurrentApartment;
use App\Support\DueProductionSource;
use App\Support\ExpensePaymentGuard;
use App\Support\LateCompensationScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AccountController extends Controller
{
    public function __construct(private readonly AidatPeriodReconciliation $aidatReconciliation)
    {
    }

    /**
     * Parse Turkish number format (1.135,00 -> 1135.00)
     */
    private function parseTurkishNumber($value)
    {
        if (is_numeric($value)) {
            return round(floatval($value), 2);
        }

        if (is_string($value)) {
            // Türkçe format: binlik ayırıcı nokta, ondalık ayırıcı virgül
            // Önce binlik ayırıcıları kaldır, sonra virgülü noktaya çevir
            $value = str_replace('.', '', $value); // Binlik ayırıcıları kaldır
            $value = str_replace(',', '.', $value); // Ondalık ayırıcıyı noktaya çevir
            return round(floatval($value), 2);
        }

        return 0.0;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        $filterSearch = $request->query('search');
        $filterType   = $request->query('type');
        $filterStatus = $request->query('status', 'active'); // Default: sadece aktifler
        $sortBy       = $request->query('sort', 'unit_no');
        $sortDir      = $request->query('direction', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['name', 'type', 'debit_total', 'credit_total', 'balance', 'unit_no'];
        if (!in_array($sortBy, $allowedSorts)) {
            $sortBy = 'name';
        }

        $accounts = Account::query()
            ->with('unit')
            ->leftJoin('units', 'units.id', '=', 'accounts.unit_id')
            ->select('accounts.*')
            ->withSum(['transactions as debit_total' => function ($query) {
                $query->where('type', 'debit');
            }], 'amount')
            ->withSum(['transactions as credit_total' => function ($query) {
                $query->where('type', 'credit');
            }], 'amount')
            ->when($apartment, fn ($q) => $q->where('accounts.apartment_id', $apartment->id))
            ->when($filterSearch, fn ($q) => $q->where(function ($sub) use ($filterSearch) {
                $sub->where('accounts.name', 'like', '%' . $filterSearch . '%')
                    ->orWhere('units.unit_no', 'like', '%' . $filterSearch . '%');
            }))
            ->where('accounts.is_hidden', false)
            ->when($filterType,   fn ($q) => $q->where('accounts.type', $filterType))
            ->when($filterStatus === 'active', fn ($q) => $q->where('accounts.is_active', true))
            ->when($filterStatus === 'inactive', fn ($q) => $q->where('accounts.is_active', false))
            ->when($sortBy === 'balance', fn ($q) => $q->orderByRaw("(credit_total - debit_total) {$sortDir}"))
            ->when($sortBy === 'unit_no', fn ($q) => $q->orderByRaw("units.unit_no IS NULL {$sortDir}, units.unit_no {$sortDir}"))
            ->when(!in_array($sortBy, ['balance', 'unit_no']), fn ($q) => $q->orderBy($sortBy, $sortDir))
            ->paginate(25)->withQueryString();

        $outstandingCompensation = collect();
        if ($apartment && $accounts->isNotEmpty()) {
            $openDues = Due::query()
                ->where('apartment_id', $apartment->id)
                ->whereIn('account_id', $accounts->getCollection()->modelKeys())
                ->where('remaining_amount', '>', 0)
                ->where('late_compensation_applies', true)
                ->get();
            $balances = app(LateCompensationBalances::class)->forDues($apartment, $openDues);
            $outstandingCompensation = $openDues->groupBy('account_id')
                ->map(fn ($dues) => $dues->sum(fn (Due $due) => $balances[$due->id]['remaining_compensation'] ?? 0) / 100);
        }

        $filters = compact('filterSearch', 'filterType', 'filterStatus', 'sortBy', 'sortDir');

        // Hesapsız (account_id = null) ödemeleri hesapla
        $orphanPaymentsCount = 0;
        $orphanPaymentsTotal = 0;
        if ($apartment) {
            $orphanPayments = \App\Models\Payment::where('apartment_id', $apartment->id)
                ->whereNull('account_id')
                ->where('unallocated_amount', '>', 0)
                ->selectRaw('COUNT(*) as count, SUM(unallocated_amount) as total')
                ->first();
            $orphanPaymentsCount = $orphanPayments->count ?? 0;
            $orphanPaymentsTotal = $orphanPayments->total ?? 0;
        }

        $isOwner = $apartment && $this->isOwnerOf($apartment);

        // Check if there are any imported account transactions
        $hasImported = $apartment ? \App\Models\AccountTransaction::where('apartment_id', $apartment->id)
            ->where('is_imported', true)
            ->exists() : false;

        $historyKey = 'account_filters.'.auth()->id().'.'.($apartment?->id ?? 'none');
        $recentFilters = $request->session()->get($historyKey, []);
        $selection = array_filter(['type' => $filterType, 'status' => $filterStatus, 'search' => $filterSearch],
            fn ($value) => $value !== null && $value !== '');
        if (($filterType || $filterSearch || $filterStatus !== 'active') && ! $request->has('page')) {
            $typeNames = ['owner' => 'Kat Maliki', 'tenant' => 'Kiracı', 'supplier' => 'Tedarikçi'];
            $statusNames = ['active' => 'Aktif', 'inactive' => 'Pasif', 'all' => 'Tümü'];
            $labels = [];
            if ($filterType) $labels[] = $typeNames[$filterType] ?? $filterType;
            $labels[] = $statusNames[$filterStatus] ?? $filterStatus;
            if ($filterSearch) $labels[] = 'Arama: '.$filterSearch;
            $recentFilters = array_values(array_filter($recentFilters, fn ($item) => $item['values'] !== $selection));
            array_unshift($recentFilters, ['values' => $selection, 'label' => implode(' · ', $labels),
                'summary' => implode(' · ', array_slice($labels, 0, 2)), 'extra' => max(0, count($labels) - 2)]);
            $recentFilters = array_slice($recentFilters, 0, 3);
            $request->session()->put($historyKey, $recentFilters);
        }
        $listUrl = route('accounts.index', $request->only(['type', 'status', 'search', 'sort', 'direction', 'page']));
        $returnKey = 'account_return.'.auth()->id();
        $returnUrls = $request->session()->get($returnKey, []);
        foreach ($accounts as $account) {
            unset($returnUrls[$account->id]);
            $returnUrls[$account->id] = $listUrl;
        }
        $request->session()->put($returnKey, array_slice($returnUrls, -100, null, true));

        return view('accounts.index', compact(
            'accounts', 'apartment', 'filters',
            'orphanPaymentsCount', 'orphanPaymentsTotal', 'isOwner', 'hasImported',
            'sortBy', 'sortDir', 'recentFilters', 'outstandingCompensation'
        ));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        if (! $apartment) {
            return redirect()->route('apartments.create');
        }

        $units = Unit::query()
            ->where('apartment_id', $apartment->id)
            ->withMax('tenantAssignments as latest_tenant_move_out_date', 'move_out_date')
            ->withCasts(['latest_tenant_move_out_date' => 'date'])
            ->orderBy('unit_no')
            ->get();

        $categories = Category::query()
            ->where('apartment_id', $apartment->id)
            ->where('is_active', true)
            ->where('allow_expense', true)
            ->orderedForDisplay()
            ->get();

        return view('accounts.create', compact('apartment', 'units', 'categories'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor($request->user());

        if (! $apartment && $currentApartment->hasAvailableFor($request->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        if (! $apartment) {
            return redirect()->route('apartments.create');
        }

        $validator = \Validator::make($request->all(), [
            'type' => ['required', Rule::in([Account::TYPE_OWNER, Account::TYPE_TENANT, Account::TYPE_SUPPLIER])],
            'unit_id' => [
                'required_if:type,'.Account::TYPE_OWNER.','.Account::TYPE_TENANT,
                'nullable',
                'integer',
                Rule::exists('units', 'id')->where('apartment_id', $apartment->id),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('accounts', 'name')->where(fn ($query) => $query
                    ->where('apartment_id', $apartment->id)
                    ->whereNull('deleted_at')),
            ],
            'phone' => ['nullable', 'string', \App\Support\TurkishPhone::RULE],
            'email' => ['nullable', 'email', 'max:255'],
            'balance' => ['nullable', 'numeric', 'min:0'],
            'opening_side' => [
                'nullable',
                Rule::requiredIf(fn () => abs((float) $request->input('balance', 0)) >= 0.01),
                Rule::in(['debit', 'credit']),
            ],
            'is_active' => ['nullable', 'boolean'],
            'move_in_date' => ['nullable', 'date'],
            'account_opening_date' => [
                'nullable',
                'date',
                Rule::requiredIf(fn () => abs((float) $request->input('balance', 0)) >= 0.01),
            ],
            'default_category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')
                ->where('apartment_id', $apartment->id)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->where('allow_expense', true)],
        ], [
            'unit_id.required_if' => 'Kat maliki ve kiracı hesapları için daire seçimi zorunludur.',
            'name.required'        => 'Ad Soyad / Ünvan zorunludur.',
            'name.unique'          => 'Bu isimde bir hesap zaten mevcut.',
            'phone.regex' => \App\Support\TurkishPhone::MESSAGE,
            'phone.string' => \App\Support\TurkishPhone::MESSAGE,
            'balance.min'          => 'Açılış bakiyesi sıfır veya daha büyük olmalıdır. Yönü borç veya alacak olarak seçin.',
            'opening_side.required' => 'Açılış bakiyesi için borç veya alacak seçin.',
            'opening_side.in'      => 'Açılış bakiyesi için borç veya alacak seçin.',
            'account_opening_date.required' => 'Açılış bakiyesi için açılış tarihi zorunludur.',
        ]);

        if ($validator->fails()) {
            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first() ?: 'Validasyon hatası',
                    'errors' => $validator->errors()
                ], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $validated = $validator->validated();

        if ($validated['type'] === Account::TYPE_TENANT && empty($validated['unit_id'])) {
            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => false,
                    'message' => 'Kiracı hesabı için daire bağlantısı zorunludur.'
                ], 422);
            }
            return back()->withErrors(['unit_id' => 'Kiracı hesabı için daire bağlantısı zorunludur.'])->withInput();
        }

        if ($validated['type'] === Account::TYPE_OWNER && empty($validated['unit_id'])) {
            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => false,
                    'message' => 'Kat maliki hesabı için daire bağlantısı zorunludur.'
                ], 422);
            }
            return back()->withErrors(['unit_id' => 'Kat maliki hesabı için daire bağlantısı zorunludur.'])->withInput();
        }

        if ($validated['type'] === Account::TYPE_OWNER && Account::where('unit_id', $validated['unit_id'])->where('type', Account::TYPE_OWNER)->where('is_active', true)->exists()) {
            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => false,
                    'message' => 'Bu dairede aktif kat maliki var. Önce mevcut kat malikini pasife alın.'
                ], 422);
            }
            return back()->withErrors(['unit_id' => 'Bu dairede aktif kat maliki var. Önce mevcut kat malikini pasife alın.'])->withInput();
        }

        $account = DB::transaction(function () use ($apartment, $request, $validated) {
            $isTenant = $validated['type'] === Account::TYPE_TENANT;
            if ($isTenant) {
                $unit = Unit::where('apartment_id', $apartment->id)->lockForUpdate()->findOrFail($validated['unit_id']);
                $moveInDate = \Carbon\Carbon::parse($validated['account_opening_date'] ?? today())->startOfDay();
                $previous = $unit->tenantAssignments()
                    ->reorder()
                    ->orderByRaw('move_out_date IS NULL DESC')
                    ->orderByDesc('move_out_date')
                    ->lockForUpdate()
                    ->first();

                if ($previous && ! $previous->move_out_date) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'unit_id' => 'Bu dairede aktif kiracı var. Önce mevcut kiracıya çıkış tarihi girin.',
                    ]);
                }
                if ($previous?->move_out_date?->gt($moveInDate)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'account_opening_date' => 'Kiracı giriş tarihi önceki kiracının çıkış tarihinden ('.$previous->move_out_date->format('d.m.Y').') daha erken olamaz.',
                    ]);
                }
            }

            $account = Account::create([
                'apartment_id' => $apartment->id,
                'unit_id' => in_array($validated['type'], [Account::TYPE_OWNER, Account::TYPE_TENANT], true) ? ($validated['unit_id'] ?? null) : null,
                'type' => $validated['type'],
                'name' => $validated['name'],
                'phone' => \App\Support\TurkishPhone::forStorage($validated['phone'] ?? null),
                'email' => $validated['email'] ?? null,
                'balance' => 0,
                'account_opening_date' => $validated['account_opening_date'] ?? null,
                'is_active' => $request->boolean('is_active', true),
                'default_category_id' => $validated['default_category_id'] ?? null,
            ]);

            if ($isTenant) {
                TenantAssignment::create([
                    'apartment_id' => $apartment->id,
                    'unit_id' => $account->unit_id,
                    'account_id' => $account->id,
                    'move_in_date' => $moveInDate,
                ]);

                Unit::whereKey($account->unit_id)->update(['occupant_account_id' => $account->id]);
            }

            if ($account->type === Account::TYPE_OWNER && $account->unit_id) {
                Unit::whereKey($account->unit_id)->update(['owner_account_id' => $account->id]);
            }

            $this->postOpeningBalance($account, $validated);

            return $account;
        });

        if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return response()->json([
                'success' => true,
                'account' => $account,
                'message' => 'Tedarikçi oluşturuldu.'
            ]);
        }

        return redirect()->route('accounts.index')->with('status', 'Hesap oluşturuldu.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        $account = Account::query()
            ->with([
                'defaultCategory',
                'unit',
                'user',
                'portalOffers' => fn ($query) => $query->where('status', 'pending'),
                'activeTenantAssignment',
                'transactions' => fn ($query) => $query->orderBy('transaction_date')->orderBy('id'),
                'dues' => fn ($query) => $query->where('remaining_amount', '>', 0)->where('is_imported', false)->orderByDesc('due_date'),
                'payments' => fn ($query) => $query->where('unallocated_amount', '>', 0)->where('is_imported', false)->orderByDesc('payment_date'),
                'expenses' => fn ($query) => $query->where('is_paid', false)->orderBy('expense_date'),
            ])
            ->when($apartment, fn ($query) => $query->where('apartment_id', $apartment->id))
            ->findOrFail($id);

        // Hazır ordered transactions ile satır satır çalışan bakiye hesapla
        $transactions = $account->transactions->values();
        $collectedCompensation = $transactions->whereNotNull('late_compensation_allocation_id')->sum('amount');
        $running = 0;
        foreach ($transactions as $t) {
            $debit = $t->type === 'debit' ? $t->amount : 0;
            $credit = $t->type === 'credit' ? $t->amount : 0;
            $running += $debit - $credit;
            // runtime attribute for view
            $t->running_balance = $running;
        }

        $transactions->whereNotNull('late_compensation_allocation_id')->load('lateCompensationAllocation:id,payment_id');
        $transactions = $transactions->reverse()->groupBy(function (AccountTransaction $movement) {
            $paymentId = $movement->relationLoaded('lateCompensationAllocation')
                ? $movement->lateCompensationAllocation?->payment_id
                : null;

            return $paymentId ? 'compensation-'.$paymentId : 'movement-'.$movement->id;
        })->take(8)->map(function ($group) {
            $movement = $group->first();
            if ($group->count() > 1) {
                $movement->compensation_group_amount = $group->sum('amount');
                $movement->compensation_group_payment_id = $movement->lateCompensationAllocation->payment_id;
            }

            return $movement;
        })->values();

        // Ödemelere ait tahsisleri yükle ve transactionlara ekle
        $paymentIds = $transactions
            ->filter(fn($t) => ($t->transactionable_type ?? '') === Payment::class)
            ->pluck('transactionable_id')
            ->unique()
            ->values();

        // Ödemelere ait tahsisleri ve kasa hareketlerini yükle
        $cashUrlMap = [];
        if ($paymentIds->isNotEmpty()) {
            $payments = Payment::with(['allocations.due', 'allocations.expense', 'cashTransactions'])->whereIn('id', $paymentIds)->get()->keyBy('id');

            foreach ($transactions as $t) {
                if (($t->transactionable_type ?? '') === Payment::class && isset($payments[$t->transactionable_id])) {
                    $t->allocations = $payments[$t->transactionable_id]->allocations;
                    $cashTx = $payments[$t->transactionable_id]->cashTransactions->first();
                    if ($cashTx) {
                        $cashUrlMap[$t->id] = route('cash.show', $cashTx);
                    }
                } else {
                    $t->allocations = collect();
                }
            }
        } else {
            foreach ($transactions as $t) {
                $t->allocations = collect();
            }
        }

        // Giderlere ait kasa hareketlerini yükle
        $expenseIds = $transactions
            ->filter(fn($t) => ($t->transactionable_type ?? '') === Expense::class)
            ->pluck('transactionable_id')
            ->unique()
            ->values();

        if ($expenseIds->isNotEmpty()) {
            $expenses = Expense::with('cashTransactions')->whereIn('id', $expenseIds)->get()->keyBy('id');

            foreach ($transactions as $t) {
                if (($t->transactionable_type ?? '') === Expense::class && isset($expenses[$t->transactionable_id])) {
                    $cashTx = $expenses[$t->transactionable_id]->cashTransactions->first();
                    if ($cashTx) {
                        $cashUrlMap[$t->id] = route('cash.show', $cashTx);
                    }
                }
            }
        }

        $cashBoxes = CashBox::query()
            ->where('apartment_id', $account->apartment_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $importedDues = $account->dues()
            ->where('remaining_amount', '>', 0)
            ->where('is_imported', true)
            ->orderByDesc('due_date')
            ->get();

        $importedPayments = $account->payments()
            ->where('unallocated_amount', '>', 0)
            ->where('is_imported', true)
            ->orderByDesc('payment_date')
            ->get();

        $unitIds = collect([$account->unit_id])
            ->merge($account->dues->pluck('unit_id'))
            ->filter()
            ->unique()
            ->values();

        $transferableAccounts = $unitIds->isNotEmpty()
            ? \App\Models\Account::query()
                ->where('apartment_id', $account->apartment_id)
                ->whereIn('unit_id', $unitIds)
                ->where('id', '!=', $account->id)
                ->whereIn('type', [\App\Models\Account::TYPE_OWNER, \App\Models\Account::TYPE_TENANT])
                ->orderBy('name')
                ->get(['id', 'name', 'type'])
            : collect();

        \Illuminate\Support\Facades\Log::info('Account transfer diagnostics', [
            'account_id' => $account->id,
            'account_type' => $account->type,
            'account_unit_id' => $account->unit_id,
            'account_is_active' => $account->is_active,
            'dues_count' => $account->dues->count(),
            'imported_dues_count' => $importedDues->count(),
            'unit_ids' => $unitIds->toArray(),
            'transferable_accounts_count' => $transferableAccounts->count(),
        ]);

        $dueBalances = app(\App\Services\LateCompensationBalances::class)
            ->attach($account->apartment, $account->dues->concat($importedDues));
        $outstandingCompensation = $dueBalances->sum('remaining_compensation') / 100;

        return view('accounts.show', compact('account', 'transactions', 'cashBoxes', 'importedDues', 'importedPayments',
            'transferableAccounts', 'cashUrlMap', 'collectedCompensation', 'outstandingCompensation'));
    }

    /**
     * Hesap ekstresi — tarih aralığı filtreli tüm hareketler.
     */
    public function statement(string $id, Request $request, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        $account = Account::query()
            ->with('unit')
            ->when($apartment, fn ($q) => $q->where('apartment_id', $apartment->id))
            ->findOrFail($id);

        // Varsayılan tarih aralığı: bir önceki ayın 1. günü - bugün
        $dateFrom = $request->query('date_from') ?? now()->subMonth()->startOfMonth()->format('Y-m-d');
        $dateTo   = $request->query('date_to') ?? now()->format('Y-m-d');

        // Filtre öncesi bakiye (açılış bakiyesi)
        $openingBalance = 0;
        if ($dateFrom) {
            $opening = $account->transactions()
                ->where('transaction_date', '<', $dateFrom)
                ->orderBy('transaction_date')->orderBy('id')
                ->get();
            foreach ($opening as $t) {
                $openingBalance += $t->type === 'debit' ? $t->amount : -$t->amount;
            }
        }

        // Filtreli hareketler
        $query = $account->transactions()
            ->with(['transactionable', 'lateCompensationAllocation.due' => fn ($query) => $query->withTrashed()])
            ->when($dateFrom, fn ($q) => $q->where('transaction_date', '>=', $dateFrom))
            ->when($dateTo,   fn ($q) => $q->where('transaction_date', '<=', $dateTo))
            ->orderBy('transaction_date')->orderBy('id');

        $netSql = "COALESCE(SUM(CASE WHEN type = 'debit' THEN amount ELSE -amount END), 0)";
        $periodTotals = $account->transactions()
            ->when($dateFrom, fn ($q) => $q->where('transaction_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->where('transaction_date', '<=', $dateTo))
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END), 0) as debit_total")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END), 0) as credit_total")
            ->first();
        $totalDebit = (float) $periodTotals->debit_total;
        $totalCredit = (float) $periodTotals->credit_total;
        $periodNet = $totalDebit - $totalCredit;
        $closingBalance = $openingBalance + $periodNet;

        $transactions = $query->paginate(25)->withQueryString();

        $offset = ($transactions->currentPage() - 1) * $transactions->perPage();
        $priorNet = 0.0;
        if ($offset > 0) {
            $priorNet = (float) DB::query()->fromSub(
                $account->transactions()
                    ->when($dateFrom, fn ($q) => $q->where('transaction_date', '>=', $dateFrom))
                    ->when($dateTo, fn ($q) => $q->where('transaction_date', '<=', $dateTo))
                    ->orderBy('transaction_date')->orderBy('id')
                    ->select(['type', 'amount'])
                    ->limit($offset),
                'prior_rows'
            )->selectRaw($netSql.' as net')->value('net');
        }

        $running = $openingBalance + $priorNet;
        foreach ($transactions as $t) {
            $running += $t->type === 'debit' ? $t->amount : -$t->amount;
            $t->running_balance = $running;
        }

        // Tahsisleri ve kasa hareketlerini yükle
        $paymentIds = $transactions
            ->filter(fn ($t) => ($t->transactionable_type ?? '') === Payment::class)
            ->pluck('transactionable_id')->unique()->values();

        $cashUrlMap = [];
        if ($paymentIds->isNotEmpty()) {
            $payments = Payment::with(['allocations.due', 'allocations.expense', 'cashTransactions'])->whereIn('id', $paymentIds)->get()->keyBy('id');
            foreach ($transactions as $t) {
                $t->allocations = (($t->transactionable_type ?? '') === Payment::class && isset($payments[$t->transactionable_id]))
                    ? $payments[$t->transactionable_id]->allocations
                    : collect();
                if (($t->transactionable_type ?? '') === Payment::class && isset($payments[$t->transactionable_id])) {
                    $cashTx = $payments[$t->transactionable_id]->cashTransactions->first();
                    if ($cashTx) {
                        $cashUrlMap[$t->id] = route('cash.show', $cashTx);
                    }
                }
            }
        } else {
            foreach ($transactions as $t) {
                $t->allocations = collect();
            }
        }

        // Giderlere ait kasa hareketlerini yükle
        $expenseIds = $transactions
            ->filter(fn ($t) => ($t->transactionable_type ?? '') === Expense::class)
            ->pluck('transactionable_id')->unique()->values();

        if ($expenseIds->isNotEmpty()) {
            $expenses = Expense::with('cashTransactions')->whereIn('id', $expenseIds)->get()->keyBy('id');
            foreach ($transactions as $t) {
                if (($t->transactionable_type ?? '') === Expense::class && isset($expenses[$t->transactionable_id])) {
                    $cashTx = $expenses[$t->transactionable_id]->cashTransactions->first();
                    if ($cashTx) {
                        $cashUrlMap[$t->id] = route('cash.show', $cashTx);
                    }
                }
            }
        }

        // İçe aktarılmış transaction sayısı
        $importedCount = $account->transactions()->where('is_imported', true)->count();

        return view('accounts.statement', compact(
            'account', 'transactions', 'openingBalance', 'closingBalance', 'dateFrom', 'dateTo', 'importedCount', 'cashUrlMap',
            'totalDebit', 'totalCredit'
        ));
    }

    /**
     * Excel export for account statement (XLSX)
     */
    public function statementExport(string $id, string $type, Request $request, CurrentApartment $currentApartment)
    {
        abort_unless(in_array($type, ['excel', 'pdf'], true), 404);

        $apartment = $currentApartment->getFor(auth()->user());

        $account = Account::query()
            ->with('unit')
            ->when($apartment, fn ($q) => $q->where('apartment_id', $apartment->id))
            ->findOrFail($id);

        $dateFrom = $request->query('date_from') ?? now()->subMonth()->startOfMonth()->format('Y-m-d');
        $dateTo   = $request->query('date_to') ?? now()->format('Y-m-d');

        $openingBalance = 0;
        $opening = $account->transactions()
            ->where('transaction_date', '<', $dateFrom)
            ->orderBy('transaction_date')->orderBy('id')
            ->get();
        foreach ($opening as $t) {
            $openingBalance += $t->type === 'debit' ? $t->amount : -$t->amount;
        }

        $transactions = $account->transactions()
            ->with(['transactionable', 'lateCompensationAllocation.due' => fn ($query) => $query->withTrashed()])
            ->where('transaction_date', '>=', $dateFrom)
            ->where('transaction_date', '<=', $dateTo)
            ->orderBy('transaction_date')->orderBy('id')
            ->get();

        $running = $openingBalance;
        foreach ($transactions as $t) {
            $running += $t->type === 'debit' ? $t->amount : -$t->amount;
            $t->running_balance = $running;
        }

        $closingBalance = $transactions->last()?->running_balance ?? $openingBalance;
        $summary = $closingBalance > 0
            ? 'Hesabın Toplam ' . number_format($closingBalance, 2, ',', '.') . ' TL borcu vardır'
            : ($closingBalance < 0
                ? 'Hesabın Toplam ' . number_format(abs($closingBalance), 2, ',', '.') . ' TL alacağı vardır'
                : 'Hesabın bakiyesi sıfırdır');

        if ($type === 'pdf') {
            $heading = $account->unit
                ? 'Daire: '.str_pad((string) $account->unit->unit_no, 2, '0', STR_PAD_LEFT).' - '.$account->name.' ('.$account->type_label.')'
                : $account->name.' ('.$account->type_label.')';

            return $this->statementPdfResponse('accounts.statement-pdf', [
                'account' => $account,
                'apartment' => $apartment,
                'heading' => $heading,
                'transactions' => $transactions,
                'dateFrom' => $dateFrom,
                'dateTo' => $dateTo,
                'openingBalance' => $openingBalance,
                'closingBalance' => $closingBalance,
                'summary' => $summary,
            ], 'hesap-ekstresi-'.$account->id);
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'Hesap Ekstresi');
        $sheet->setCellValue('A2', 'Hesap: ' . $account->name);
        $sheet->setCellValue('A3', 'Daire: ' . ($account->unit?->unit_no ?? '-'));
        $sheet->setCellValue('A4', 'Tarih Aralığı: ' . \Carbon\Carbon::parse($dateFrom)->format('d.m.Y') . ' - ' . \Carbon\Carbon::parse($dateTo)->format('d.m.Y'));

        $sheet->setCellValue('A5', $summary);
        $sheet->getStyle('A5')->getFont()->setBold(true);
        $sheet->getStyle('A5')->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color($closingBalance > 0 ? 'DC2626' : ($closingBalance < 0 ? '059669' : '64748B')));

        // Stil
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2:A4')->getFont()->setBold(true);

        // Sütun başlıkları
        $row = 6;
        $sheet->setCellValue('A' . $row, 'Tarih');
        $sheet->setCellValue('B' . $row, 'Açıklama');
        $sheet->setCellValue('C' . $row, 'Borç');
        $sheet->setCellValue('D' . $row, 'Alacak');
        $sheet->setCellValue('E' . $row, 'Bakiye');
        $sheet->getStyle('A' . $row . ':E' . $row)->getFont()->setBold(true);
        $sheet->getStyle('A' . $row . ':E' . $row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');

        // Açılış bakiyesi
        $row = 7;
        $sheet->setCellValue('A' . $row, \Carbon\Carbon::parse($dateFrom)->format('d.m.Y'));
        $sheet->setCellValue('B' . $row, 'Devreden Bakiye');
        $sheet->setCellValue('C' . $row, $openingBalance > 0 ? $openingBalance : 0);
        $sheet->setCellValue('D' . $row, $openingBalance < 0 ? abs($openingBalance) : 0);
        $sheet->setCellValue('E' . $row, $openingBalance);
        $sheet->getStyle('A' . $row . ':E' . $row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');

        // Hareketler
        $row = 8;
        foreach ($transactions as $t) {
            $sheet->setCellValue('A' . $row, $t->transaction_date->format('d.m.Y'));
            $sheet->setCellValueExplicit('B' . $row, $t->statementDescription(), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $row, $t->type === 'debit' ? $t->amount : 0);
            $sheet->setCellValue('D' . $row, $t->type === 'credit' ? $t->amount : 0);
            $sheet->setCellValue('E' . $row, $t->running_balance);

            // Para formatı
            $sheet->getStyle('C' . $row . ':E' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "TL"');

            $row++;
        }

        // Sütun genişlikleri
        $sheet->getColumnDimension('A')->setWidth(12);
        $sheet->getColumnDimension('B')->setWidth(65);
        $sheet->getColumnDimension('C')->setWidth(15);
        $sheet->getColumnDimension('D')->setWidth(15);
        $sheet->getColumnDimension('E')->setWidth(15);

        // Kenarlıklar
        $lastRow = $row - 1;
        $sheet->getStyle('A6:E' . $lastRow)->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

        // Dosya oluştur
        $filename = 'ekstre_' . $account->id . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');
        $content = ob_get_clean();

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private function statementPdfResponse(string $viewName, array $data, string $filename): Response
    {
        return app(\App\Support\PdfDownload::class)->response($viewName, $data, $filename);
    }

    public function destroyTransaction(string $id, AccountTransaction $transaction, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());
        $account = Account::query()
            ->when($apartment, fn ($q) => $q->where('apartment_id', $apartment->id))
            ->findOrFail($id);

        abort_unless($transaction->account_id === $account->id && $transaction->is_imported, 403);

        DB::transaction(function () use ($transaction, $account) {
            $guard = app(DueCollectionGuard::class);
            if ($account->type !== Account::TYPE_SUPPLIER) {
                $guard->lockAccount($account->apartment_id, $account->id);
            }
            $document = $transaction->transactionable;
            if ($document instanceof Due || ($document instanceof Payment && $account->type !== Account::TYPE_SUPPLIER)) {
                $replay = app(DueCollectionReplay::class);
                if ($replay->applies($account->apartment_id, $account->id)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'allocations' => 'Bağlı cari hareketi kaldırmak için borç veya tahsilat kaydını kullanın.',
                    ]);
                }
                if ($document instanceof Due) {
                    $guard->protectDue($document);
                } else {
                    $guard->protectPayment($document);
                }
            }
            $transaction->delete();
        });

        return redirect()->route('accounts.statement', $account->id)->with('status', 'Kayıt silindi.');
    }

    /**
     * Delete all imported account transactions and related expenses for the apartment.
     */
    public function destroyAllImported(CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment) {
            abort(403);
        }

        if (! $this->isOwnerOf($apartment)) {
            abort(403, 'Bu işlem için yönetici yetkisi gereklidir.');
        }

        if ($redirect = app(BulkImportGuard::class)->redirectIfDeleteBlocked($apartment)) {
            return $redirect;
        }

        $deletedDues = 0;
        $deletedExpenses = 0;
        $deletedPayments = 0;
        $deletedTransactions = 0;

        DB::transaction(function () use ($apartment, &$deletedDues, &$deletedExpenses, &$deletedPayments, &$deletedTransactions) {
            Account::where('apartment_id', $apartment->id)->where('type', '!=', Account::TYPE_SUPPLIER)
                ->orderBy('id')->lockForUpdate()->get(['id']);
            $guard = app(DueCollectionGuard::class);
            $replay = app(DueCollectionReplay::class);
            $payments = Payment::where('apartment_id', $apartment->id)->where('is_imported', true)
                ->orderBy('payment_date')->orderBy('id')->get();
            foreach ($payments as $payment) {
                if ($payment->account?->type !== Account::TYPE_SUPPLIER && ! $payment->is_opening
                    && $replay->applies($apartment->id, $payment->account_id)) {
                    $replay->cancelPayment($payment);
                    $deletedPayments++;
                }
            }

            // 1. Tüm içe aktarılmış aidatları (Due) bul ve sil
            $dues = Due::where('apartment_id', $apartment->id)
                ->where('is_imported', true)
                ->get();

            foreach ($dues as $due) {
                if ($replay->applies($apartment->id, $due->account_id) && $due->allocations()->exists()) {
                    $replay->invalidHistory();
                }
                $guard->protectDue($due);
                AccountTransaction::where('transactionable_type', Due::class)
                    ->where('transactionable_id', $due->id)
                    ->delete();
                $due->delete();
                $deletedDues++;
            }

            // 2. Tüm içe aktarılmış giderleri bul ve sil
            $expenses = Expense::where('apartment_id', $apartment->id)
                ->where('is_imported', true)
                ->get();

            foreach ($expenses as $expense) {
                AccountTransaction::where('transactionable_type', Expense::class)
                    ->where('transactionable_id', $expense->id)
                    ->delete();
                CashTransaction::where('expense_id', $expense->id)->forceDelete();
                $expense->delete();
                $deletedExpenses++;
            }

            // 3. Tüm içe aktarılmış ödemeleri sil (Payment + ilişkili CashTransaction)
            $payments = Payment::where('apartment_id', $apartment->id)
                ->where('is_imported', true)
                ->get();

            foreach ($payments as $payment) {
                $guard->protectPayment($payment);
                AccountTransaction::where('transactionable_type', Payment::class)
                    ->where('transactionable_id', $payment->id)
                    ->delete();
                CashTransaction::where('payment_id', $payment->id)->forceDelete();
                $payment->delete();
                $deletedPayments++;
            }

            // 4. Kalan import edilmiş cari hareketleri sil (bağımsız transactionlar)
            $deletedTransactions = AccountTransaction::where('apartment_id', $apartment->id)
                ->where('is_imported', true)
                ->delete();
        });

        $parts = [];
        if ($deletedDues)         $parts[] = $deletedDues . ' aidat';
        if ($deletedExpenses)     $parts[] = $deletedExpenses . ' gider';
        if ($deletedPayments)     $parts[] = $deletedPayments . ' ödeme';
        if ($deletedTransactions) $parts[] = $deletedTransactions . ' cari hareket';

        $msg = !empty($parts) ? implode(', ', $parts) . ' silindi.' : 'Silinecek kayıt bulunamadı.';

        return redirect()->back()->with('status', $msg);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        $account = Account::query()
            ->with('user')
            ->when($apartment, fn ($query) => $query->where('apartment_id', $apartment->id))
            ->findOrFail($id);

        $units = Unit::query()
            ->when($apartment, fn ($query) => $query->where('apartment_id', $apartment->id))
            ->orderBy('unit_no')
            ->get();

        $categories = Category::query()
            ->withTrashed()
            ->where('apartment_id', $account->apartment_id)
            ->where(fn ($q) => $q
                ->where(fn ($usable) => $usable->whereNull('deleted_at')->where('is_active', true)->where('allow_expense', true))
                ->orWhere('id', $account->default_category_id))
            ->orderedForDisplay()
            ->get();

        $openingTransaction = $account->transactions()
            ->where(fn ($q) => $q->where('is_opening', true)->orWhere(fn ($q) => $q->where('description', 'Açılış bakiyesi')->whereNull('transactionable_type')))
            ->orderBy('id')
            ->first();

        $openingSource = $openingTransaction?->transactionable;
        $openingLocked = $openingSource instanceof Expense
            ? $openingSource->paymentAllocations()->exists()
            : ($openingSource?->allocations()->exists() ?? false);
        $openingRemaining = (float) ($openingSource instanceof Payment
            ? $openingSource->unallocated_amount
            : ($openingSource?->remaining_amount ?? $openingTransaction?->amount ?? 0));

        $firstActivityDate = $account->firstActivityDate();
        $previousTenantMoveOutDate = $account->previousTenantMoveOutDate();

        return view('accounts.edit', compact('account', 'apartment', 'units', 'categories', 'openingTransaction', 'openingLocked', 'openingRemaining', 'firstActivityDate', 'previousTenantMoveOutDate'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor($request->user());

        if (! $apartment && $currentApartment->hasAvailableFor($request->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        $account = Account::query()
            ->when($apartment, fn ($query) => $query->where('apartment_id', $apartment->id))
            ->findOrFail($id);

        // Type değiştirilemez - mevcut type'ı koru
        if ($request->has('type') && $request->input('type') !== $account->type) {
            return back()->withErrors(['type' => 'Hesap türü değiştirilemez.'])->withInput();
        }

        // Owner ve tenant için unit_id değiştirilemez
        if (in_array($account->type, [Account::TYPE_OWNER, Account::TYPE_TENANT])) {
            if ($request->has('unit_id') && (int) $request->input('unit_id') !== (int) $account->unit_id) {
                return back()->withErrors(['unit_id' => 'Kat maliki ve kiracı hesaplarında daire bağlantısı değiştirilemez.'])->withInput();
            }
        }

        $validated = $request->validate([
            'unit_id' => [
                'required_if:type,'.Account::TYPE_OWNER.','.Account::TYPE_TENANT,
                'nullable',
                'integer',
                Rule::exists('units', 'id')->where('apartment_id', $account->apartment_id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', \App\Support\TurkishPhone::RULE],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'move_in_date' => ['nullable', 'date'],
            'balance' => ['nullable', 'numeric', 'in:0'],
            'opening_side' => ['prohibited'],
            'account_opening_date' => [
                'nullable',
                'date',
                Rule::requiredIf(fn () => $account->transactions()->where('is_opening', true)->exists()),
                ...(($firstActivityDate = $account->firstActivityDate()) ? ['before_or_equal:'.$firstActivityDate] : []),
                ...(($previousTenantMoveOutDate = $account->previousTenantMoveOutDate()) ? ['after_or_equal:'.$previousTenantMoveOutDate] : []),
            ],
            'default_category_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($account): void {
                    if ((int) $value === (int) $account->default_category_id) {
                        return;
                    }

                    $usable = Category::query()
                        ->whereKey($value)
                        ->where('apartment_id', $account->apartment_id)
                        ->where('is_active', true)
                        ->where('allow_expense', true)
                        ->exists();

                    if (! $usable) {
                        $fail('Seçilen varsayılan gider kategorisi aktif ve Gider kullanımına açık olmalıdır.');
                    }
                },
            ],
        ], [
            'unit_id.required_if' => 'Kat maliki ve kiracı hesapları için daire seçimi zorunludur.',
            'name.required'        => 'Ad Soyad / Ünvan zorunludur.',
            'phone.regex' => \App\Support\TurkishPhone::MESSAGE,
            'phone.string' => \App\Support\TurkishPhone::MESSAGE,
            'balance.in' => 'Açılış bakiyesini ayrı Açılış Bakiyesi bölümünden kaydedin.',
            'opening_side.prohibited' => 'Açılış bakiyesini ayrı Açılış Bakiyesi bölümünden kaydedin.',
            'account_opening_date.required' => 'Açılış bakiyesi bulunan hesabın açılış tarihi boş bırakılamaz.',
            'account_opening_date.before_or_equal' => 'Hesap açılış tarihi ilk hareket tarihinden daha geç olamaz.',
            'account_opening_date.after_or_equal' => 'Kiracı giriş tarihi önceki kiracının çıkış tarihinden daha erken olamaz.',
        ]);

        $account->loadMissing('user');
        $linkedUser = $account->user;
        $pendingEmailSync = false;

        if ($account->loginEmailIsLocked() && strcasecmp((string) ($validated['email'] ?? ''), (string) $account->email) !== 0) {
            return back()->withErrors(['email' => 'Daveti kabul eden kişinin giriş e-postası bu hesapta değiştirilemez.'])->withInput();
        }

        if ($linkedUser
            && ! $linkedUser->isActivated()
            && filled($account->email)
            && strcasecmp($account->email, $linkedUser->email) === 0
            && strcasecmp((string) ($validated['email'] ?? ''), $linkedUser->email) !== 0
        ) {
            if (blank($validated['email'] ?? null)) {
                return back()->withErrors(['email' => 'Davet bekleyen kullanıcının giriş e-postası boş bırakılamaz.'])->withInput();
            }

            $emailTaken = User::query()
                ->where('email', $validated['email'])
                ->whereKeyNot($linkedUser->id)
                ->exists();

            if ($emailTaken) {
                return back()->withErrors(['email' => 'Bu e-posta başka bir AidatCep kullanıcısında kayıtlı.'])->withInput();
            }

            $pendingEmailSync = true;
        }

        // Mevcut type'ı validated'a ekle
        $validated['type'] = $account->type;

        if ($validated['type'] === Account::TYPE_TENANT && empty($validated['unit_id'])) {
            return back()->withErrors(['unit_id' => 'Kiracı hesabı için daire bağlantısı zorunludur.'])->withInput();
        }

        if ($validated['type'] === Account::TYPE_TENANT && ! empty($validated['unit_id']) && $request->boolean('is_active')) {
            $hasOtherActiveTenant = TenantAssignment::where('unit_id', $validated['unit_id'])
                ->whereNull('move_out_date')
                ->where('account_id', '!=', $account->id)
                ->exists();

            if ($hasOtherActiveTenant) {
                return back()->withErrors(['unit_id' => 'Bu dairede aktif kiracı var. Önce mevcut kiracıya çıkış tarihi girin.'])->withInput();
            }
        }

        if ($validated['type'] === Account::TYPE_OWNER && empty($validated['unit_id'])) {
            return back()->withErrors(['unit_id' => 'Kat maliki hesabı için daire bağlantısı zorunludur.'])->withInput();
        }

        if ($validated['type'] === Account::TYPE_OWNER && ! empty($validated['unit_id'])) {
            $hasOtherOwner = Account::where('unit_id', $validated['unit_id'])
                ->where('type', Account::TYPE_OWNER)
                ->where('is_active', true)
                ->whereKeyNot($account->id)
                ->exists();

            if ($hasOtherOwner) {
                return back()->withErrors(['unit_id' => 'Bu dairede aktif kat maliki var. Önce mevcut kat malikini pasife alın veya düzenleyin.'])->withInput();
            }
        }

        DB::transaction(function () use ($account, $request, $validated, $pendingEmailSync, $linkedUser) {
            $updateData = [
                'unit_id' => in_array($validated['type'], [Account::TYPE_OWNER, Account::TYPE_TENANT], true) ? ($validated['unit_id'] ?? null) : null,
                'type' => $validated['type'],
                'account_opening_date' => $validated['account_opening_date'],
                'is_active' => $request->boolean('is_active'),
                'default_category_id' => $validated['default_category_id'] ?? null,
            ];

            $updateData['name']  = $validated['name'];
            $updateData['phone'] = \App\Support\TurkishPhone::forStorage($validated['phone'] ?? null);
            $updateData['email'] = $validated['email'] ?? null;

            $account->update($updateData);

            if ($pendingEmailSync && $linkedUser) {
                $linkedUser->update(['email' => $validated['email']]);
            }

            if ($account->wasChanged('account_opening_date')) {
                $opening = $account->transactions()->where(fn ($q) => $q->where('is_opening', true)
                    ->orWhere(fn ($q) => $q->whereNull('transactionable_type')->where('description', 'Açılış bakiyesi')))->first();
                if ($opening) {
                    try {
                        $this->postOpeningBalance($account, [
                            'balance' => $opening->amount,
                            'opening_side' => $opening->type,
                            'account_opening_date' => $validated['account_opening_date'],
                        ]);
                    } catch (\Illuminate\Validation\ValidationException $exception) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'account_opening_date' => $exception->validator->errors()->first(),
                        ]);
                    }
                }
            }

            if ($account->type === Account::TYPE_TENANT && $account->unit_id) {
                $isActive = $request->boolean('is_active');

                if ($isActive) {
                    // Aktif — açık assignment güncelle veya oluştur
                    $assignment = TenantAssignment::firstOrNew([
                        'account_id' => $account->id,
                        'move_out_date' => null,
                    ]);

                    $assignment->fill([
                        'apartment_id' => $account->apartment_id,
                        'unit_id' => $account->unit_id,
                        'move_in_date' => $validated['account_opening_date'],
                    ])->save();

                    Unit::whereKey($account->unit_id)->update(['occupant_account_id' => $account->id]);
                } else {
                    // Pasif — açık assignment'ı kapat
                    TenantAssignment::where('account_id', $account->id)
                        ->whereNull('move_out_date')
                        ->update(['move_out_date' => now()->toDateString()]);

                    // Dairenin kiracısını temizle (sadece bu kiracıysa)
                    Unit::whereKey($account->unit_id)
                        ->where('occupant_account_id', $account->id)
                        ->update(['occupant_account_id' => null]);
                }
            }

            if ($account->type === Account::TYPE_OWNER && $account->unit_id) {
                Unit::whereKey($account->unit_id)->update(['owner_account_id' => $account->id]);
            }
        });

        return redirect()->route('accounts.show', $account)->with('status', 'Hesap güncellendi.');
    }

    /**
     * Kiracı kiralamasını sonlandır.
     */
    public function terminateTenancy(Request $request, Account $account, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor($request->user());
        abort_unless($apartment && $account->apartment_id === $apartment->id, 403);
        abort_unless($account->type === Account::TYPE_TENANT, 400);

        $validated = $request->validate([
            'termination_date' => ['required', 'date'],
        ]);

        DB::transaction(function () use ($account, $validated, $apartment) {
            // Tenant assignment'ı güncelle
            $assignment = $account->activeTenantAssignment;
            if ($assignment) {
                $assignment->update(['move_out_date' => $validated['termination_date']]);
            }

            // Unit occupant'ı eski malike geri döndür (veya null yap)
            $unit = $account->unit;
            if ($unit) {
                $unit->update(['occupant_account_id' => $unit->owner_account_id]);
            }

            // Hesabı sonlandır, geçmiş erişimini koru
            $account->update([
                'is_active' => false,
                'account_end_date' => $validated['termination_date'],
            ]);

            // Keep the accepted identity linked to its historical account.
        });

        return redirect()->route('accounts.show', $account)->with('status', 'Kiralama sonlandırıldı.');
    }

    /**
     * Kat maliki malikliğini sonlandır ve yeni malik ata.
     */
    public function terminateOwnership(Request $request, string $id, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor($request->user());
        $account = Account::where('apartment_id', $apartment->id)->findOrFail($id);
        abort_unless($account->type === Account::TYPE_OWNER, 400);

        $validated = $request->validate([
            'termination_date' => ['required', 'date'],
        ]);

        $newOwner = DB::transaction(function () use ($account, $validated, $apartment) {
            $unit = $account->unit;

            // Eski maliki pasifleştir
            $account->update([
                'is_active' => false,
                'account_end_date' => $validated['termination_date'],
            ]);

            // Keep the accepted identity linked to its historical account.

            // Yeni boş malik hesabı aç
            $newOwner = Account::create([
                'apartment_id' => $apartment->id,
                'unit_id' => $unit?->id,
                'type' => Account::TYPE_OWNER,
                'name' => $unit ? str_pad($unit->unit_no, 2, '0', STR_PAD_LEFT).'. Daire Kat Maliki' : 'Kat Maliki',
                'is_active' => true,
                'account_opening_date' => $validated['termination_date'],
            ]);

            if ($unit) {
                $unit->update(['owner_account_id' => $newOwner->id]);
            }

            // Dairenin occupant'ını da güncelle (eğer eski malik occupant ise)
            if ($unit && $unit->occupant_account_id === $account->id) {
                $unit->update(['occupant_account_id' => $newOwner->id]);
            }

            return $newOwner;
        });

        return redirect()->route('accounts.edit', $newOwner)->with('status', 'Maliklik sonlandırıldı ve yeni malik hesabı oluşturuldu.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        $account = Account::query()
            ->when($apartment, fn ($query) => $query->where('apartment_id', $apartment->id))
            ->findOrFail($id);

        if ($account->user?->isActivated()) {
            return back()->withErrors(['account' => 'Kabul edilmiş portal bağlantısı olan hesap silinemez. İlişkiyi sonlandırarak geçmiş erişimini koruyun; yanlış bağlantı varsa portal erişimi yönetiminden kaldırın.']);
        }

        // Hesapta hareket var mı kontrol et
        $duesCount = $account->dues()->count();
        $transactionsCount = $account->transactions()->count();
        $expensesCount = $account->expenses()->count();
        $paymentsCount = $account->payments()->count();
        $assignmentsCount = $account->tenantAssignments()->count();

        // Kiracı atamalarını temizle (hesap silinmeden önce - bu engel olmamalı)
        if ($assignmentsCount > 0) {
            $account->tenantAssignments()->delete();
        }

        $hasTransactions = $duesCount > 0 || $transactionsCount > 0 || $expensesCount > 0 || $paymentsCount > 0;

        if ($hasTransactions) {
            $details = [];
            if ($duesCount > 0) $details[] = "Aidat: $duesCount";
            if ($transactionsCount > 0) $details[] = "Cari Hareket: $transactionsCount";
            if ($expensesCount > 0) $details[] = "Gider: $expensesCount";
            if ($paymentsCount > 0) $details[] = "Ödeme: $paymentsCount";

            return redirect()->back()->with('error', 'Bu hesapta hareket bulunduğu için silinemez. (' . implode(', ', $details) . ')');
        }

        // Kat maliki siliniyorsa, dairenin son kat maliki mi kontrol et
        if ($account->type === 'owner' && $account->unit_id) {
            $otherOwnersCount = Account::where('apartment_id', $apartment->id)
                ->where('type', 'owner')
                ->where('unit_id', $account->unit_id)
                ->where('id', '!=', $account->id)
                ->count();

            if ($otherOwnersCount === 0) {
                return redirect()->back()->with('error', 'Daire ' . $account->unit->unit_no . ' için bu son kat maliki. Her dairede en az bir kat maliki olmalıdır. Silme işlemi iptal edildi.');
            }
        }

        $account->delete();

        return redirect()->route('accounts.index')->with('status', 'Hesap silindi.');
    }

    /**
     * Show bulk account import form
     */
    public function bulkImportForm(CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment) {
            abort(403);
        }

        if (! $this->isOwnerOf($apartment)) {
            abort(403, 'Bu işlem için yönetici yetkisi gereklidir.');
        }

        if ($redirect = app(BulkImportGuard::class)->redirectIfBlocked($apartment)) {
            return $redirect;
        }

        return view('accounts.import', compact('apartment'));
    }

    /**
     * Download sample Excel template for bulk account import
     */
    public function bulkImportSample()
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Başlık
        $sheet->setCellValue('A1', 'Toplu Hesap ve Cari Hareket Import Şablonu');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        // Talimatlar
        $sheet->setCellValue('A3', 'Talimatlar:');
        $sheet->setCellValue('A4', '1. Tarih formatı: GG.AA.YYYY (örn: 05.01.2020)');
        $sheet->setCellValue('A5', '2. Hesap Adı: Zorunlu. Aynı isimdeki kayıtlar tek hesapta birleştirilir.');
        $sheet->setCellValue('A6', '3. Daire No: Aidat borçlarında gereklidir; tedarikçi hareketlerinde isteğe bağlıdır.');
        $sheet->setCellValue('A7', '4. Kategori: Dosyada yoksa borçlar için önizlemede seçin.');
        $sheet->setCellValue('A8', '5. Borç veya Alacak sütunlarından biri dolu olmalı; ikisi birlikte pozitif olamaz. Borç Türü: aidat veya malik_payi; boşsa önizlemede seçin.');
        $sheet->getStyle('A3:A8')->getFont()->setSize(10);

        // Sütun başlıkları
        $row = 9;
        $sheet->setCellValue('A' . $row, 'Tarih');
        $sheet->setCellValue('B' . $row, 'Hesap Adı');
        $sheet->setCellValue('C' . $row, 'Daire No');
        $sheet->setCellValue('D' . $row, 'Kategori');
        $sheet->setCellValue('E' . $row, 'Açıklama');
        $sheet->setCellValue('F' . $row, 'Alacak');
        $sheet->setCellValue('G' . $row, 'Borç');
        $sheet->setCellValue('H' . $row, 'Borç Türü');
        $sheet->getStyle('A' . $row . ':H' . $row)->getFont()->setBold(true);
        $sheet->getStyle('A' . $row . ':H' . $row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');

        // Örnek veri - Kat maliki
        $row = 10;
        $sheet->setCellValue('A' . $row, '05.01.2020');
        $sheet->setCellValue('B' . $row, 'Recep Kalkan');
        $sheet->setCellValue('C' . $row, '03');
        $sheet->setCellValue('D' . $row, '');
        $sheet->setCellValue('E' . $row, '2020 Bina Masraf Tahsilatı');
        $sheet->setCellValue('F' . $row, 481.26);
        $sheet->setCellValue('G' . $row, '');

        // Örnek veri - Kiracı
        $row = 11;
        $sheet->setCellValue('A' . $row, '02.12.2020');
        $sheet->setCellValue('B' . $row, '2020 Yıldırım Suyu');
        $sheet->setCellValue('C' . $row, '');
        $sheet->setCellValue('D' . $row, 'Demirbaş');
        $sheet->setCellValue('E' . $row, '2020 Yamur Suyu Gider Tamiri');
        $sheet->setCellValue('F' . $row, '');
        $sheet->setCellValue('G' . $row, 170.00);

        // Para formatı
        $sheet->getStyle('F10:G11')->getNumberFormat()->setFormatCode('#,##0.00');

        // Sütun genişlikleri
        $sheet->getColumnDimension('A')->setWidth(15);
        $sheet->getColumnDimension('B')->setWidth(30);
        $sheet->getColumnDimension('C')->setWidth(12);
        $sheet->getColumnDimension('D')->setWidth(15);
        $sheet->getColumnDimension('E')->setWidth(40);
        $sheet->getColumnDimension('F')->setWidth(15);
        $sheet->getColumnDimension('G')->setWidth(15);
        $sheet->getColumnDimension('H')->setWidth(22);

        // Kenarlıklar
        $sheet->getStyle('A9:H11')->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

        // Dosya oluştur
        $filename = 'toplu_hesap_import_sablon.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');
        $content = ob_get_clean();

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Preview bulk account import - parse Excel and show accounts to be created
     */
    public function bulkImportPreview(Request $request, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment) {
            abort(403);
        }

        if (! $this->isOwnerOf($apartment)) {
            abort(403, 'Bu işlem için yönetici yetkisi gereklidir.');
        }

        if ($redirect = app(BulkImportGuard::class)->redirectIfBlocked($apartment)) {
            return $redirect;
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls'],
        ]);

        $file = $validated['file'];
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray();

        // Başlık satırını dinamik bul: A sütununda 'Tarih' yazan ilk satır
        $dataStartIndex = 1;
        foreach ($rows as $idx => $row) {
            $cell = trim((string)($row[0] ?? ''));
            if (mb_strtolower($cell) === 'tarih') {
                $dataStartIndex = $idx + 1;
                break;
            }
        }

        $transactions = [];
        $errors = [];
        $uniqueAccounts = []; // [accountName => ['min_date' => '', 'max_date' => '', 'unit_no' => '', 'types' => []]]

        for ($i = $dataStartIndex; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (empty($row[0])) continue;

            $date = trim($row[0] ?? '');
            $accountName = trim($row[1] ?? '');
            $unitNo = trim($row[2] ?? '');
            $categoryName = trim($row[3] ?? '');
            $description = trim($row[4] ?? '');
            $creditRaw = $row[5] ?? 0;
            $debitRaw = $row[6] ?? 0;

            if (empty($accountName) || $accountName === '-' || $accountName === '—') {
                $accountName = 'İçe Aktarma Tedarikçi';
            }

            // Tarih parse
            try {
                $parsedDate = \Carbon\Carbon::createFromFormat('d.m.Y', $date);
            } catch (\Exception $e) {
                $errors[] = 'Satır ' . ($i + 1) . ': Tarih formatı hatalı (GG.AA.YYYY bekleniyor): ' . $date;
                continue;
            }

            $credit = $this->parseTurkishNumber($creditRaw);
            $debit = $this->parseTurkishNumber($debitRaw);

            if ($debit > 0 && $credit > 0) {
                $errors[] = 'Satır ' . ($i + 1) . ': Borç ve Alacak aynı anda pozitif olamaz.';
                continue;
            }

            if ($debit == 0 && $credit == 0) {
                continue;
            }

            // Hesap anahtarı: ad + daire no kombinasyonu (aynı ad farklı daire = farklı hesap)
            $accountKey = $accountName . '|' . $unitNo;

            $transactions[] = [
                'date' => $parsedDate->format('Y-m-d'),
                'display_date' => $parsedDate->format('d.m.Y'),
                'account_key' => $accountKey,
                'account_name' => $accountName,
                'unit_no' => $unitNo,
                'category_name' => $categoryName,
                'description' => $description,
                'credit' => $credit,
                'debit' => $debit,
                'row_number' => $i + 1,
                'due_type' => match (mb_strtolower(trim((string) ($row[7] ?? '')))) {
                    'aidat' => 'aidat', 'malik_payi', 'malik payı', 'kat maliki payı' => 'malik_payi',
                    default => trim((string) ($row[7] ?? '')),
                },
            ];

            // Hesap istatistiklerini güncelle
            if (!isset($uniqueAccounts[$accountKey])) {
                $uniqueAccounts[$accountKey] = [
                    'name' => $accountName,
                    'min_date' => $parsedDate,
                    'max_date' => $parsedDate,
                    'unit_no' => $unitNo,
                    'transaction_count' => 0,
                ];
            } else {
                if ($parsedDate->lt($uniqueAccounts[$accountKey]['min_date'])) {
                    $uniqueAccounts[$accountKey]['min_date'] = $parsedDate;
                }
                if ($parsedDate->gt($uniqueAccounts[$accountKey]['max_date'])) {
                    $uniqueAccounts[$accountKey]['max_date'] = $parsedDate;
                }
            }
            $uniqueAccounts[$accountKey]['transaction_count']++;
        }

        if (empty($transactions) && empty($errors)) {
            return back()->with('error', 'İçeri aktarılacak veri bulunamadı.');
        }

        if (!empty($errors)) {
            return back()->with('error', 'Lütfen dosyayı kontrol edin:<br><br>' . implode('<br>', $errors));
        }

        // Mevcut hesapları bul - eşleştirme için (tip bilgisiyle birlikte)
        $existingAccountsWithType = Account::where('apartment_id', $apartment->id)
            ->select('id', 'name', 'type')
            ->get()
            ->keyBy('name')
            ->toArray();

        // Daireleri bul - unit_no eşleştirmesi için
        $units = Unit::where('apartment_id', $apartment->id)
            ->pluck('id', 'unit_no')
            ->toArray();

        // Her hesap için varsayılan tip belirle
        foreach ($uniqueAccounts as $key => &$account) {
            $name = $account['name'];
            // Mevcut hesap varsa onun tipini kullan, yoksa daire no'ya göre belirle
            if (isset($existingAccountsWithType[$name])) {
                $account['suggested_type'] = $existingAccountsWithType[$name]['type'];
            } else {
                $account['suggested_type'] = empty($account['unit_no']) ? 'supplier' : 'owner';
            }
            $account['existing_account_id'] = $existingAccountsWithType[$name]['id'] ?? null;
            $account['unit_id'] = !empty($account['unit_no']) && isset($units[$account['unit_no']])
                ? $units[$account['unit_no']]
                : null;
            $account['date_range'] = $account['min_date']->format('d.m.Y') . ' - ' . $account['max_date']->format('d.m.Y');
        }

        // Verileri session'a kaydet
        session([
            'bulk_import_transactions' => $transactions,
            'bulk_import_accounts' => $uniqueAccounts,
            'bulk_import_apartment_id' => $apartment->id,
        ]);

        return redirect()->route('accounts.bulk-import-preview-page');
    }

    /**
     * Show preview page for bulk import
     */
    public function bulkImportPreviewPage(CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment) {
            abort(403);
        }

        if (! $this->isOwnerOf($apartment)) {
            abort(403, 'Bu işlem için yönetici yetkisi gereklidir.');
        }

        if ($redirect = app(BulkImportGuard::class)->redirectIfBlocked($apartment)) {
            return $redirect;
        }

        $transactions = session('bulk_import_transactions', []);
        $accounts = session('bulk_import_accounts', []);
        $sessionApartmentId = session('bulk_import_apartment_id');

        if (empty($transactions) || $sessionApartmentId != $apartment->id) {
            return redirect()->route('accounts.bulk-import')
                ->with('error', 'Önizleme verisi bulunamadı. Lütfen dosyayı tekrar yükleyin.');
        }

        // Hesapları daire numarasına göre küçükten büyüğe sırala
        // Daire numarası belirlenebilenler en üstte, olmayanlar (tedarikçiler) en sonda
        $accounts = collect($accounts)->sortBy(function ($account) {
            $unitNo = $account['unit_no'] ?? '';
            
            // Daire numarası boş, null veya geçersizse en sona at
            if (empty($unitNo) || $unitNo === '-' || $unitNo === '—') {
                return [1, '']; // [has_unit_no, sort_key]
            }
            
            // Daire numarası varsa en üste al ve sayısal olarak sırala
            if (is_numeric($unitNo)) {
                return [0, (int) $unitNo];
            }
            
            // Sayısal değilse string olarak sırala ama yine en üstte
            return [0, $unitNo];
        })->toArray();

        // Tüm hesapları yükle (eşleştirme için)
        $allAccounts = Account::where('apartment_id', $apartment->id)
            ->with('unit')
            ->select('id', 'name', 'type', 'unit_id')
            ->get()
            ->map(fn($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'type' => $a->type,
                'unit_no' => $a->unit?->unit_no,
            ])
            ->toArray();

        // Tüm daireleri yükle (daire seçimi için)
        $allUnits = Unit::where('apartment_id', $apartment->id)
            ->pluck('unit_no', 'id')
            ->toArray();

        $dueCategories = Category::where('apartment_id', $apartment->id)->where('is_active', true)->orderedForDisplay()->get();
        $reservedCategoryNames = Category::withTrashed()->where('apartment_id', $apartment->id)->pluck('name');
        return view('accounts.import-preview', compact(
            'transactions', 'accounts', 'apartment', 'allAccounts', 'allUnits', 'dueCategories', 'reservedCategoryNames'
        ));
    }

    /**
     * Confirm and execute bulk account import
     */
    public function bulkImportConfirm(Request $request, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment) {
            abort(403);
        }

        if (! $this->isOwnerOf($apartment)) {
            abort(403, 'Bu işlem için yönetici yetkisi gereklidir.');
        }

        if ($redirect = app(BulkImportGuard::class)->redirectIfBlocked($apartment)) {
            return $redirect;
        }

        $transactions = session('bulk_import_transactions', []);
        $accounts = session('bulk_import_accounts', []);
        $sessionApartmentId = session('bulk_import_apartment_id');

        if (empty($transactions) || $sessionApartmentId != $apartment->id) {
            return redirect()->route('accounts.bulk-import')
                ->with('error', 'Import verisi bulunamadı. Lütfen dosyayı tekrar yükleyin.');
        }

        $request->validate([
            'account_types' => ['required', 'array'],
            'account_types.*' => ['required', \Illuminate\Validation\Rule::in(['owner', 'tenant', 'former_owner', 'former_tenant', 'supplier'])],
            'account_mapping' => ['sometimes', 'array'],
            'account_mapping.*' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('accounts', 'id')->where('apartment_id', $apartment->id)->whereNull('deleted_at')],
            'unit_mapping' => ['sometimes', 'array'],
            'unit_mapping.*' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('units', 'id')->where('apartment_id', $apartment->id)],
            'due_types' => ['sometimes', 'array'],
            'due_types.*' => ['nullable', 'string'],
            'due_categories' => ['sometimes', 'array'],
            'due_categories.*' => ['nullable'],
        ]);

        // Kullanıcıdan gelen seçimler
        $accountTypes = $request->input('account_types', []);
        $accountMapping = $request->input('account_mapping', []); // Hesap eşleştirme seçimi
        $renameAccounts = $request->input('rename_accounts', []); // Hesap adı güncelleme seçimi
        $unitMapping = $request->input('unit_mapping', []); // Daire eşleştirme seçimi

        // Tüm hesaplar için tip seçimi yapılmış mı kontrol et
        $missingTypes = [];
        foreach ($accounts as $accountKey => $accountData) {
            if (empty($accountTypes[$accountKey])) {
                $missingTypes[] = $accountData['name'] . ($accountData['unit_no'] ? ' (Daire ' . $accountData['unit_no'] . ')' : '');
            }
        }
        if (!empty($missingTypes)) {
            return redirect()->back()
                ->with('error', 'Tip seçimi yapılmamış hesaplar var: ' . implode(', ', $missingTypes))
                ->withInput();
        }

        $importedCount = 0;
        $createdAccounts = [];

        // Her hesap için tarih aralığını hesapla (tenant end date için)
        $accountDateRanges = [];
        foreach ($accounts as $accountKey => $accountData) {
            $accountTransactions = collect($transactions)->where('account_key', $accountKey);
            $accountDateRanges[$accountKey] = [
                'first' => $accountTransactions->min('date'),
                'last' => $accountTransactions->max('date'),
            ];
        }

        $debtSelections = app(\App\Support\ImportedDueSelection::class)->validate(
            $apartment->id, $transactions, $accounts, $accountTypes, $accountMapping,
            $request->input('due_types', []), $request->input('due_categories', []),
        );


        // Kategorileri önceden yükle (performans)
        $categories = Category::where('apartment_id', $apartment->id)
            ->whereIn('type', [Category::TYPE_INCOME, Category::TYPE_EXPENSE, Category::TYPE_ALL])
            ->where('is_active', true)
            ->get();
        $defaultExpenseCategory = $categories->firstWhere('allow_expense', true);

        DB::transaction(function () use ($apartment, $accounts, $transactions, $accountTypes, $accountMapping, $renameAccounts, $unitMapping, $accountDateRanges, $debtSelections, &$categories, $defaultExpenseCategory, &$importedCount, &$createdAccounts) {
            $apartment = Apartment::query()->lockForUpdate()->findOrFail($apartment->id);
            $scope = app(LateCompensationScope::class);
            $cashBox = CashBox::firstOrCreate(
                ['apartment_id' => $apartment->id, 'name' => 'İçe Aktarma Kasası'],
                ['is_active' => true, 'description' => 'İçe Aktarma Kasası — import işlemleri için otomatik oluşturuldu.'],
            );
            $newDebtCategories = [];
            // 1. Hesapları oluştur veya eşleştir
            foreach ($accounts as $accountKey => $accountData) {
                $accountName = $accountData['name'];
                $type = $accountTypes[$accountKey] ?? 'supplier';
                // Eski kiracı/eski kat maliki veritabanında orijinal tipte kaydedilir
                $dbType = match($type) {
                    'former_tenant' => 'tenant',
                    'former_owner'  => 'owner',
                    default         => $type,
                };
                $mappedAccountId = $accountMapping[$accountKey] ?? null;
                $selectedUnitId = $unitMapping[$accountKey] ?? null; // Kullanıcının seçtiği daire
                $originalUnitId = $accountData['unit_id'] ?? null; // Excel'deki daire
                $effectiveUnitId = $selectedUnitId ?: $originalUnitId; // Sonuçta kullanılacak daire

                if ($mappedAccountId) {
                    // Kullanıcı tarafından seçilen mevcut hesabı kullan
                    $account = Account::where('apartment_id', $apartment->id)
                        ->where('id', $mappedAccountId)
                        ->first();

                    if (! $account || $account->type !== $dbType) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping' => 'Eşlenen hesabın türü seçilen hesap türüyle uyumlu değil: '.$accountName]);
                    }

                    // Hesap adı güncellenmek isteniyorsa güncelle
                    if ($account && !empty($renameAccounts[$accountKey])) {
                        $account->update(['name' => $accountName]);
                    }

                    // Daire değişiyorsa ve bu bir kiracıysa, eski dairenin kiracısına end_date ver
                    if ($account && $type === 'tenant' && $selectedUnitId && $account->unit_id && $selectedUnitId != $account->unit_id) {
                        $lastDate = $accountDateRanges[$accountKey]['last'] ?? now();
                        TenantAssignment::where('account_id', $account->id)
                            ->where('unit_id', $account->unit_id)
                            ->whereNull('move_out_date')
                            ->update(['move_out_date' => $lastDate]);
                    }

                    // Daire değiştiriliyorsa hesabı güncelle
                    if ($account && $selectedUnitId && $selectedUnitId != $account->unit_id) {
                        $account->update(['unit_id' => $selectedUnitId]);
                    }
                } else {
                    // Yeni hesap oluştur
                    $firstDate = $accountDateRanges[$accountKey]['first'] ?? null;
                    $lastDate  = $accountDateRanges[$accountKey]['last'] ?? null;
                    $isFormer = in_array($type, ['former_tenant', 'former_owner']);
                    $newAccountData = [
                        'apartment_id'         => $apartment->id,
                        'type'                 => $dbType,
                        'name'                 => $accountName,
                        'is_active'            => $isFormer ? false : true,
                        'unit_id'              => $effectiveUnitId,
                        'account_opening_date' => $firstDate,
                        'account_end_date'     => ($isFormer && $lastDate) ? $lastDate : null,
                    ];

                    $account = Account::create($newAccountData);
                }

                // Kiracı/Eski Kiracı için TenantAssignment oluştur/güncelle (eğer daire varsa)
                if (in_array($type, ['tenant', 'former_tenant']) && $effectiveUnitId) {
                    $firstDate = $accountDateRanges[$accountKey]['first'] ?? now();
                    $lastDate = $accountDateRanges[$accountKey]['last'] ?? null;

                    // Bu hesap-daire kombinasyonu için mevcut assignment var mı kontrol et
                    $existingAssignment = TenantAssignment::where('account_id', $account->id)
                        ->where('unit_id', $effectiveUnitId)
                        ->first();

                    if (!$existingAssignment) {
                        $assignmentData = [
                            'account_id' => $account->id,
                            'apartment_id' => $apartment->id,
                            'unit_id' => $effectiveUnitId,
                            'move_in_date' => $firstDate,
                        ];

                        // Eski kiracı ise çıkış tarihini ekle (son hareket tarihi)
                        if (in_array($type, ['former_tenant']) && $lastDate) {
                            $assignmentData['move_out_date'] = $lastDate;
                        }

                        TenantAssignment::create($assignmentData);
                    }
                }

                // Keep the unit occupant in sync for imported current tenants too.
                if ($type === 'tenant' && $effectiveUnitId
                    && $account->type === Account::TYPE_TENANT
                    && ! $account->residenceHasEnded()
                    && TenantAssignment::where('account_id', $account->id)
                        ->where('unit_id', $effectiveUnitId)
                        ->whereDate('move_in_date', '<=', today())
                        ->where(fn ($query) => $query->whereNull('move_out_date')
                            ->orWhereDate('move_out_date', '>', today()))
                        ->exists()) {
                    Unit::where('apartment_id', $apartment->id)
                        ->whereKey($effectiveUnitId)
                        ->update(['occupant_account_id' => $account->id]);
                }

                $createdAccounts[$accountKey] = $account->id;
            }

            // 2. Cari hareketleri oluştur
            foreach ($transactions as $transactionIndex => $t) {
                $accountId = $createdAccounts[$t['account_key']] ?? null;
                if (!$accountId) continue;

                // Hesabı bul
                $account = Account::find($accountId);
                $isSupplier = $account->type === 'supplier';

                $catName = $t['category_name'] ?? '';

                if ($isSupplier) {
                    // TEDARİKÇİ MANTIĞI:
                    // Alacak (credit) = Tedarikçiye borçluyuz = Gider (Expense)
                    // Borç (debit)    = Biz ödeme yaptık = Ödeme (Payment + CashTransaction)

                    if ($t['credit'] > 0) {
                        // Tedarikçi alacak → Gider (Expense)
                        if ($catName) {
                            $normalCatName = mb_strtolower(trim($catName));
                            $category = $categories->first(fn($c) => mb_strtolower(trim($c->name)) === $normalCatName);
                            if (!$category) {
                                $category = Category::firstOrCreate(
                                    ['apartment_id' => $apartment->id, 'name' => trim($catName)],
                                    ['type' => Category::TYPE_EXPENSE, 'is_active' => true, ...\App\Support\CategoryUsage::attributes(['allow_aidat' => true, 'allow_malik_payi' => true, 'allow_expense' => true])]
                                );
                                if (!$categories->contains('id', $category->id)) {
                                    $categories->push($category);
                                }
                            }
                        } else {
                            $category = $defaultExpenseCategory;
                        }

                        $expense = Expense::create([
                            'apartment_id'     => $apartment->id,
                            'account_id'       => $accountId,
                            'category_id'      => $category?->id,
                            'description'      => $t['description'] ?: 'İçe Aktarma',
                            'amount'           => $t['credit'],
                            'paid_amount'      => 0,
                            'remaining_amount' => $t['credit'],
                            'expense_date'     => $t['date'],
                            'is_paid'          => false,
                            'is_imported'      => true,
                        ]);

                        AccountTransaction::create([
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'transactionable_type' => Expense::class,
                            'transactionable_id' => $expense->id,
                            'transaction_date' => $t['date'],
                            'description' => $t['description'] ?: 'İçe Aktarma',
                            'type' => 'credit',
                            'amount' => $t['credit'],
                            'is_imported' => true,
                        ]);
                    } else {
                        // Tedarikçi borç → Biz ödeme yaptık (Payment + CashTransaction)
                        $payment = Payment::create([
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'amount' => $t['debit'],
                            'unallocated_amount' => $t['debit'],
                            'payment_date' => $t['date'],
                            'description' => $t['description'],
                            'is_imported' => true,
                        ]);

                        CashTransaction::create([
                            'cash_box_id' => $cashBox->id,
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'payment_id' => $payment->id,
                            'type' => 'expense',
                            'amount' => $t['debit'],
                            'description' => $t['description'],
                            'transaction_date' => $t['date'],
                            'is_active' => true,
                        ]);

                        AccountTransaction::create([
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'transactionable_type' => Payment::class,
                            'transactionable_id' => $payment->id,
                            'transaction_date' => $t['date'],
                            'description' => $t['description'],
                            'type' => 'debit',
                            'amount' => $t['debit'],
                            'is_imported' => true,
                        ]);
                    }
                } else {
                    // KAT MALİKİ / KİRACİ MANTIĞI:
                    // Borç (debit)    = Aidat (Due)
                    // Alacak (credit) = Tahsilat (Payment + CashTransaction)

                    if ($t['debit'] > 0) {
                        $row = $t['row_number'] ?? ($transactionIndex + 1);
                        $selection = $debtSelections[$row];
                        try {
                            app(\App\Support\DueTargeting::class)->assertAccount(
                                $account, $selection['type'], \Carbon\Carbon::parse($t['date'])->startOfMonth(), true,
                            );
                        } catch (\Illuminate\Validation\ValidationException $exception) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'due_types.'.$row => 'Satır '.$row.': '.collect($exception->errors())->flatten()->first(),
                            ]);
                        }
                        if ($selection['category'] === 'new') {
                            $name = $selection['name'];
                            if (! isset($newDebtCategories[$name]) && Category::withTrashed()->where('apartment_id', $apartment->id)->where('name', $name)->exists()) {
                                throw \Illuminate\Validation\ValidationException::withMessages(['due_categories.'.$row => 'Satır '.$row.': kategori adı artık kullanılıyor. Önizlemeyi yenileyip mevcut kategoriyi seçin.']);
                            }
                            $category = $newDebtCategories[$name] ??= Category::create([
                                'apartment_id' => $apartment->id, 'name' => $name, 'type' => Category::TYPE_INCOME,
                                'is_active' => true, ...array_fill_keys(array_keys(Category::USAGE_PERMISSIONS), false),
                                $selection['type']->categoryPermission() => true,
                            ]);
                            // Yalnızca bu aktarımda açıkça yeni oluşturulması seçilen kategorinin yetkisi genişletilir.
                            $category->update([$selection['type']->categoryPermission() => true]);
                        } else {
                            $category = Category::where('apartment_id', $apartment->id)->where('is_active', true)
                                ->where($selection['type']->categoryPermission(), true)->find($selection['category']);
                            if (! $category) {
                                throw \Illuminate\Validation\ValidationException::withMessages(['due_categories.'.$row => 'Satır '.$row.': kategori artık bu tür için kullanılamıyor.']);
                            }
                        }

                        $due = Due::create([
                            ...$scope->dueAttributes($apartment, DueProductionSource::Import, $selection['type'], $category?->id),
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'unit_id' => $account->unit_id,
                            'due_type' => $selection['type'],
                            'category_id' => $category?->id,
                            'amount' => $t['debit'],
                            'remaining_amount' => $t['debit'],
                            'due_date' => $t['date'],
                            'created_at_manual' => $t['date'],
                            'status' => 'unpaid',
                            'description' => $t['description'],
                            'is_imported' => true,
                        ]);

                        AccountTransaction::create([
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'transactionable_type' => Due::class,
                            'transactionable_id' => $due->id,
                            'transaction_date' => $t['date'],
                            'description' => $t['description'],
                            'type' => 'debit',
                            'amount' => $t['debit'],
                            'is_imported' => true,
                        ]);
                    } else {
                        // Kat maliki/Kiracı alacak → Tahsilat (Payment + CashTransaction)
                        $payment = Payment::create([
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'amount' => $t['credit'],
                            'unallocated_amount' => $t['credit'],
                            'payment_date' => $t['date'],
                            'description' => $t['description'],
                            'is_imported' => true,
                        ]);

                        CashTransaction::create([
                            'cash_box_id' => $cashBox->id,
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'payment_id' => $payment->id,
                            'type' => 'income',
                            'amount' => $t['credit'],
                            'description' => $t['description'],
                            'transaction_date' => $t['date'],
                            'is_active' => true,
                        ]);

                        AccountTransaction::create([
                            'apartment_id' => $apartment->id,
                            'account_id' => $accountId,
                            'transactionable_type' => Payment::class,
                            'transactionable_id' => $payment->id,
                            'transaction_date' => $t['date'],
                            'description' => $t['description'],
                            'type' => 'credit',
                            'amount' => $t['credit'],
                            'is_imported' => true,
                        ]);
                    }
                }

                $importedCount++;
            }
        });

        // Otomatik eşleştirme: tedarikçi hesaplarında açıklama+tutar ile gider-ödeme çiftlerini kapat
        $autoMatchedCount = 0;
        $supplierAccountIds = Account::where('apartment_id', $apartment->id)
            ->where('type', 'supplier')
            ->whereIn('id', array_values($createdAccounts))
            ->pluck('id');

        foreach ($supplierAccountIds as $suppAccountId) {
            // Bu hesaba ait import edilmiş, ödenmemiş giderler (kronolojik)
            $openExpenses = Expense::where('account_id', $suppAccountId)
                ->where('is_imported', true)
                ->where('is_paid', false)
                ->where('remaining_amount', '>', 0)
                ->orderBy('expense_date')
                ->orderBy('id')
                ->get();

            // Bu hesaba ait import edilmiş, tahsis edilmemiş ödemeler (kronolojik)
            $openPayments = Payment::where('account_id', $suppAccountId)
                ->where('is_imported', true)
                ->where('unallocated_amount', '>', 0)
                ->orderBy('payment_date')
                ->orderBy('id')
                ->get();

            if ($openExpenses->isEmpty() || $openPayments->isEmpty()) continue;

            foreach ($openPayments as $payment) {
                if ($payment->unallocated_amount <= 0) continue;

                $paymentDesc = mb_strtolower(trim($payment->description ?? ''));

                // Bu ödemeyle eşleşebilecek giderleri bul:
                // gider açıklaması ödeme açıklamasının içinde geçiyor + tutar eşit
                $matchedExpense = $openExpenses
                    ->filter(fn($e) => $e->remaining_amount > 0)
                    ->filter(function ($e) use ($paymentDesc) {
                        $expenseDesc = mb_strtolower(trim($e->description ?? ''));
                        return $expenseDesc !== '' && mb_strpos($paymentDesc, $expenseDesc) !== false;
                    })
                    ->filter(fn($e) => abs($e->remaining_amount - $payment->unallocated_amount) < 0.01)
                    ->sortBy('expense_date') // FIFO: en eskiyi seç
                    ->first();

                if (!$matchedExpense) continue;

                DB::transaction(function () use ($payment, $matchedExpense, &$autoMatchedCount) {
                    $amount = $matchedExpense->remaining_amount;

                    PaymentAllocation::create([
                        'payment_id'  => $payment->id,
                        'expense_id'  => $matchedExpense->id,
                        'due_id'      => null,
                        'amount'      => $amount,
                    ]);

                    $matchedExpense->update([
                        'paid_amount'      => $matchedExpense->amount,
                        'remaining_amount' => 0,
                        'is_paid'          => true,
                    ]);

                    $payment->update([
                        'unallocated_amount' => 0,
                    ]);

                    $autoMatchedCount++;
                });

                // Koleksiyon içindeki değeri de güncelle (bir sonraki döngü için)
                $matchedExpense->remaining_amount = 0;
            }
        }

        // Session temizle
        session()->forget(['bulk_import_transactions', 'bulk_import_accounts', 'bulk_import_apartment_id']);

        $statusMsg = count($createdAccounts) . ' hesap ve ' . $importedCount . ' cari hareket başarıyla import edildi.';
        if ($autoMatchedCount > 0) {
            $statusMsg .= ' ' . $autoMatchedCount . ' gider-ödeme çifti otomatik eşleştirildi.';
        }

        return redirect()->route('accounts.index')
            ->with('status', $statusMsg);
    }

    public function createSupplierPayment(Account $account)
    {
        if ($account->type !== Account::TYPE_SUPPLIER) {
            abort(404);
        }

        $cashBoxes = CashBox::where('apartment_id', $account->apartment_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('accounts.supplier-payment', compact('account', 'cashBoxes'));
    }

    public function previewSupplierAllocations(Request $request, Account $account)
    {
        if ($account->type !== Account::TYPE_SUPPLIER) {
            abort(404);
        }

        $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $expenses = Expense::query()
            ->where('apartment_id', $account->apartment_id)
            ->where('account_id', $account->id)
            ->where('is_paid', false)
            ->where(fn ($q) => $q->whereNull('remaining_amount')->orWhere('remaining_amount', '>', 0))
            ->orderBy('expense_date')
            ->orderBy('id')
            ->get()
            ->each(fn ($e) => $e->remaining_amount ??= $e->amount);

        if ($expenses->isEmpty()) {
            return response()->json([
                'has_expenses' => false,
                'expenses'     => [],
                'leftover'     => (float) $request->query('amount'),
            ]);
        }

        $budget    = round((float) $request->query('amount'), 2);
        $remaining = $budget;
        $result    = [];

        foreach ($expenses as $expense) {
            $suggested = min($remaining, round((float) $expense->remaining_amount, 2));
            $result[]  = [
                'id'               => $expense->id,
                'description'      => $expense->description ?: ($expense->category ?: 'Gider'),
                'expense_date'     => $expense->expense_date?->format('d.m.Y') ?? '-',
                'remaining_amount' => round((float) $expense->remaining_amount, 2),
                'suggested_amount' => $suggested > 0 ? $suggested : 0,
                'is_imported'      => (bool) $expense->is_imported,
            ];
            $remaining = round($remaining - $suggested, 2);
        }

        return response()->json([
            'has_expenses' => true,
            'expenses'     => $result,
            'leftover'     => max(0, $remaining),
        ]);
    }

    public function storeSupplierPayment(Request $request, Account $account)
    {
        if ($account->type !== Account::TYPE_SUPPLIER) {
            abort(404);
        }

        $validated = $request->validate([
            'amount'                   => ['required', 'numeric', 'min:0.01'],
            'cash_box_id'              => ['required', 'integer', Rule::exists('cash_boxes', 'id')->where('apartment_id', $account->apartment_id)->where('is_active', true)],
            'payment_date'             => ['required', 'date'],
            'description'              => ['nullable', 'string', 'max:255'],
            'action'                   => ['nullable', 'string', Rule::in(['save', 'fifo_popup'])],
            'allocations'              => ['nullable', 'array'],
            'allocations.*.expense_id' => ['nullable', 'integer', Rule::exists('expenses', 'id')->where('account_id', $account->id)],
            'allocations.*.amount'     => ['nullable', 'numeric', 'min:0.01'],
        ]);

        $paymentDescription = $validated['description'] ?? 'Tedarikçi ödemesi';
        $payment = null;

        DB::transaction(function () use ($account, $validated, $paymentDescription, &$payment) {
            ExpensePaymentGuard::lockSupplier($account->id, $account->apartment_id);
            $payment = Payment::create([
                'apartment_id'       => $account->apartment_id,
                'account_id'         => $account->id,
                'amount'             => $validated['amount'],
                'unallocated_amount' => $validated['amount'],
                'payment_date'       => $validated['payment_date'],
                'description'        => $paymentDescription,
            ]);

            CashTransaction::create([
                'apartment_id'     => $account->apartment_id,
                'cash_box_id'      => $validated['cash_box_id'],
                'account_id'       => $account->id,
                'payment_id'       => $payment->id,
                'type'             => 'expense',
                'description'      => $paymentDescription,
                'amount'           => $validated['amount'],
                'transaction_date' => $validated['payment_date'],
                'is_active'        => true,
            ]);

            AccountTransaction::create([
                'apartment_id'         => $account->apartment_id,
                'account_id'           => $account->id,
                'transactionable_type' => Payment::class,
                'transactionable_id'   => $payment->id,
                'type'                 => 'debit',
                'description'          => $paymentDescription,
                'amount'               => $validated['amount'],
                'transaction_date'     => $validated['payment_date'],
            ]);
        });

        if (($validated['action'] ?? 'save') === 'fifo_popup') {
            $allocations = collect($validated['allocations'] ?? [])
                ->filter(fn ($a) => isset($a['expense_id']) && isset($a['amount']) && (float) $a['amount'] > 0)
                ->map(fn ($a) => ['expense_id' => (int) $a['expense_id'], 'amount' => (float) $a['amount']])
                ->values();

            if ($allocations->isNotEmpty()) {
                $totalAlloc = $allocations->sum('amount');

                if (round($totalAlloc, 2) > round((float) $payment->unallocated_amount, 2)) {
                    return back()->withErrors(['allocations' => 'Tahsis toplamı ödeme tutarını aşıyor.'])->withInput();
                }

                DB::transaction(function () use ($allocations, $payment, $account) {
                    ExpensePaymentGuard::lockSupplier($account->id, $account->apartment_id);
                    $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                    if (round($allocations->sum('amount'), 2) > round((float) $payment->unallocated_amount, 2)) {
                        abort(409, 'Ödemenin kullanılabilir bakiyesi değişti. Ekranı yenileyin.');
                    }
                    foreach ($allocations->sortBy('expense_id') as $alloc) {
                        $expense = Expense::query()
                            ->where('id', $alloc['expense_id'])
                            ->where('apartment_id', $account->apartment_id)
                            ->where('account_id', $account->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        $amount = round($alloc['amount'], 2);

                        $expenseRemaining = round((float) ($expense->remaining_amount ?? $expense->amount), 2);

                        if ($amount > $expenseRemaining) {
                            abort(400, 'Tahsis edilen tutar giderin kalan tutarından büyük olamaz.');
                        }

                        $payment->allocations()->create([
                            'expense_id' => $expense->id,
                            'amount'     => $amount,
                        ]);

                        $expense->paid_amount      = round(((float) ($expense->paid_amount ?? 0)) + $amount, 2);
                        $expense->remaining_amount = max(0, round($expenseRemaining - $amount, 2));
                        $expense->is_paid          = $expense->remaining_amount <= 0;
                        $expense->save();

                        $payment->decrement('unallocated_amount', $amount);
                    }
                });
            }

            return redirect()->route('accounts.show', $account)
                ->with('status', 'Tedarikçi ödemesi kaydedildi ve giderlere tahsis edildi.');
        }

        return redirect()->route('payments.show', $payment)
            ->with('status', 'Tedarikçi ödemesi kaydedildi.');
    }

    public function multiPayExpenses(Request $request, Account $account)
    {
        $expenseIds = array_filter(explode(',', $request->input('expense_ids', '')));

        $expenses = Expense::whereIn('id', $expenseIds)
            ->where('account_id', $account->id)
            ->where('is_paid', false)
            ->orderBy('expense_date')
            ->get();

        if ($expenses->isEmpty()) {
            return redirect()->route('accounts.show', $account)->with('error', 'Geçerli gider seçilmedi.');
        }

        $cashBoxes = CashBox::where('apartment_id', $account->apartment_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $totalAmount = $expenses->sum('amount');

        return view('accounts.expenses.multi-pay', compact('account', 'expenses', 'cashBoxes', 'totalAmount'));
    }

    public function storeMultiPayExpenses(Request $request, Account $account)
    {
        $apartment = app(CurrentApartment::class)->getFor(auth()->user());
        abort_unless($apartment && $account->apartment_id === $apartment->id
            && $account->type === Account::TYPE_SUPPLIER, 404);

        $validated = $request->validate([
            'expense_ids'   => ['required', 'string'],
            'cash_box_id'   => ['required', 'integer', Rule::exists('cash_boxes', 'id')->where('apartment_id', $account->apartment_id)->where('is_active', true)],
            'payment_date'  => ['required', 'date'],
            'description'   => ['nullable', 'string', 'max:255'],
        ]);

        $rawIds = explode(',', $validated['expense_ids']);
        foreach ($rawIds as $expenseId) {
            if (! preg_match('/^[1-9][0-9]*$/', trim($expenseId))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['expense_ids' => 'Geçersiz gider seçimi.']);
            }
        }
        $expenseIds = array_values(array_unique(array_map('intval', $rawIds)));

        $paymentDescription = $validated['description'] ?? (count($expenseIds) . ' gider toplu ödemesi');

        $payment = null;

        DB::transaction(function () use ($account, $apartment, $expenseIds, $validated, $paymentDescription, &$payment) {
            ExpensePaymentGuard::lockSupplier($account->id, $apartment->id);
            $expenses = Expense::where('apartment_id', $apartment->id)
                ->where('account_id', $account->id)->whereIn('id', $expenseIds)
                ->orderBy('id')->lockForUpdate()->get();
            if ($expenses->count() !== count($expenseIds)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'expense_ids' => 'Seçili giderlerden biri bulunamadı veya bu tedarikçiye ait değil. İşlem yapılmadı.',
                ]);
            }
            $totalAmount = $expenses->sum(fn ($expense) => ExpensePaymentGuard::fullAmount($expense)) / 100;
            $payment = Payment::create([
                'apartment_id'      => $account->apartment_id,
                'account_id'        => $account->id,
                'amount'            => $totalAmount,
                'unallocated_amount' => 0,
                'payment_date'      => $validated['payment_date'],
                'description'       => $paymentDescription,
            ]);

            CashTransaction::create([
                'apartment_id'     => $account->apartment_id,
                'cash_box_id'      => $validated['cash_box_id'],
                'account_id'       => $account->id,
                'payment_id'       => $payment->id,
                'type'             => 'expense',
                'description'      => $paymentDescription,
                'amount'           => $totalAmount,
                'transaction_date' => $validated['payment_date'],
                'is_active'        => true,
            ]);

            AccountTransaction::create([
                'apartment_id'         => $account->apartment_id,
                'account_id'           => $account->id,
                'transactionable_type' => Payment::class,
                'transactionable_id'   => $payment->id,
                'type'                 => 'debit',
                'description'          => $paymentDescription,
                'amount'               => $totalAmount,
                'transaction_date'     => $validated['payment_date'],
            ]);

            foreach ($expenses as $expense) {
                $payment->allocations()->create([
                    'expense_id' => $expense->id,
                    'amount'     => $expense->amount,
                ]);

                $expense->update([
                    'is_paid'          => true,
                    'paid_amount'      => $expense->amount,
                    'remaining_amount' => 0,
                ]);
            }
        });

        return redirect()->route('payments.show', $payment)
            ->with('status', count($expenseIds) . ' gider ödemesi başarıyla kaydedildi.');
    }

    public function updateOpeningBalance(Request $request, Account $account, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor($request->user());
        abort_unless($apartment && $account->apartment_id === $apartment->id, 404);
        $validated = $request->validateWithBag('openingBalance', [
            'balance' => ['required', 'numeric', 'min:0.01'],
            'opening_side' => ['required', Rule::in(['debit', 'credit'])],
        ], [
            'balance.min' => 'Tutar sıfırdan büyük olmalıdır. Açılışı silmek için Açılış Bakiyesini Kaldır işlemini kullanın.',
            'opening_side.required' => 'Borç veya alacak seçin.',
        ]);
        try {
            DB::transaction(function () use ($account, $validated) {
                $account = Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
                if (! $account->account_opening_date) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'balance' => 'Önce hesap bilgilerinden hesap açılış tarihini kaydedin.',
                    ]);
                }
                $this->postOpeningBalance($account, $validated + [
                    'account_opening_date' => $account->account_opening_date->toDateString(),
                ]);
            });
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception->errorBag('openingBalance');
        }

        return redirect()->route('accounts.edit', $account)->with('status', 'Açılış bakiyesi kaydedildi.');
    }

    public function destroyOpeningBalance(Request $request, Account $account, CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor($request->user());
        abort_unless($apartment && $account->apartment_id === $apartment->id, 404);
        try {
            app(\App\Support\AccountOpeningBalance::class)->save($account, 0, null, null);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception->errorBag('openingBalance');
        }

        return redirect()->route('accounts.edit', $account)->with('status', 'Açılış bakiyesi kaldırıldı. Hesap sıfır açılış bakiyesiyle devam ediyor.');
    }

    private function postOpeningBalance(Account $account, array $validated): void
    {
        app(\App\Support\AccountOpeningBalance::class)->save(
            $account, (float) ($validated['balance'] ?? 0), $validated['opening_side'] ?? null,
            $validated['account_opening_date'] ?? null,
        );
    }
}
