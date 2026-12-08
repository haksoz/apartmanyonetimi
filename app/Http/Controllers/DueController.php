<?php

namespace App\Http\Controllers;

use App\Enums\DueType;
use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Apartment;
use App\Models\CashBox;
use App\Models\Category;
use App\Models\Due;
use App\Models\DueBatch;
use App\Models\DuePlan;
use App\Models\AssessmentPlan;
use App\Models\Expense;
use App\Models\Unit;
use App\Services\DueCollection;
use App\Services\DueCollectionGuard;
use App\Services\DueCollectionReplay;
use App\Services\LateCompensationCalculator;
use App\Support\AidatPeriodReconciliation;
use App\Support\CurrentApartment;
use App\Support\DueProductionSource;
use App\Support\DueTargeting;
use App\Support\LateCompensationScope;
use App\Support\WholeLiraDistribution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DueController extends Controller
{
    public function __construct(private readonly AidatPeriodReconciliation $aidatReconciliation)
    {
    }
    public function index(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        if (! $this->isOwnerOf($apartment)) {
            return redirect()->route('residence.home');
        }

        $sortBy = $request->query('sort_by', 'created_at');
        $sortDirection = $request->query('sort_direction', 'desc');
        $validSortColumns = ['created_at', 'unit_id', 'due_date', 'amount', 'status'];

        if (! in_array($sortBy, $validSortColumns)) {
            $sortBy = 'created_at';
        }
        if (! in_array($sortDirection, ['asc', 'desc'])) {
            $sortDirection = 'desc';
        }
        $filterPeriod    = $request->query('period');
        $filterStatus  = $request->query('status');
        $filterSource  = $request->query('source');
        $filterBatchId = $request->query('batch_id');
        $filterSearch  = $request->query('search');
        $filterUnitId  = $request->query('unit_id');
        $request->validate([
            'period' => ['nullable', 'required_with:period_end', 'date_format:Y-m'],
            'period_end' => ['nullable', 'date_format:Y-m', 'after_or_equal:period'],
            'due_type' => ['nullable', Rule::in([...DueType::values(), 'opening'])],
            'plan' => ['nullable', 'regex:/^(aidat|assessment):[1-9][0-9]*$/'],
            'source' => ['nullable', Rule::in(['plan', 'assessment', 'batch', 'manual', 'import', 'opening'])],
            'status' => ['nullable', Rule::in(['open', 'unpaid', 'partial', 'paid', 'overdue'])],
        ]);
        $filterPeriodEnd = $filterPeriod ? ($request->query('period_end') ?: $filterPeriod) : null;
        $filterDueType = $request->query('due_type');
        $filterPlan = $request->query('plan');
        [$planType, $planId] = $filterPlan ? explode(':', $filterPlan) : [null, null];

        $isOwner = $this->isOwnerOf($apartment);

        $memberAccountIds = ! $isOwner && $apartment
            ? Account::where('apartment_id', $apartment->id)
                ->where('user_id', auth()->id())
                ->pluck('id')
            : null;

        $dues = Due::query()
            ->with(['account', 'unit', 'category', 'batch.plan'])
            ->when($apartment, fn ($q) => $q->where('dues.apartment_id', $apartment->id))
            ->when($memberAccountIds, fn ($q) => $q->whereIn('account_id', $memberAccountIds))
            ->when($filterSearch, function ($q) use ($filterSearch) {
                \App\Support\DueSearch::apply($q, (string) $filterSearch);
            })
            ->when($filterPeriod, fn ($q) => $q->recordDatesBetween(
                \Carbon\Carbon::parse($filterPeriod.'-01')->startOfMonth()->toDateString(),
                \Carbon\Carbon::parse($filterPeriodEnd.'-01')->endOfMonth()->toDateString()))
            ->forListType($filterDueType)
            ->when($filterPlan, fn ($q) => $q->whereHas('batch', fn ($b) => $b->where($planType === 'aidat' ? 'due_plan_id' : 'assessment_plan_id', $planId)))
            ->when($filterStatus,  fn ($q) => $this->applyStatusFilter($q, $filterStatus))
            ->when($filterBatchId, fn ($q) => $q->where('due_batch_id', $filterBatchId))
            ->when($filterUnitId,  fn ($q) => $q->where('unit_id', $filterUnitId))
            ->when($filterSource === 'plan',   fn ($q) => $q->whereHas('batch', fn ($b) => $b->whereNotNull('due_plan_id')))
            ->when($filterSource === 'assessment', fn ($q) => $q->whereHas('batch', fn ($b) => $b->whereNotNull('assessment_plan_id')))
            ->when($filterSource === 'batch',  fn ($q) => $q->whereHas('batch', fn ($b) => $b
                ->whereNull('due_plan_id')->whereNull('assessment_plan_id')
                ->where('source_type', '!=', DueBatch::SOURCE_INDIVIDUAL)))
            ->when($filterSource === 'opening', fn ($q) => $q->where('is_opening', true))
            ->when($filterSource === 'manual', fn ($q) => $q->withoutOpening()->where('is_imported', false)
                ->where(function ($manual) {
                    $manual->whereNull('due_batch_id')
                        ->orWhereHas('batch', fn ($batch) => $batch->where('source_type', DueBatch::SOURCE_INDIVIDUAL));
                }))
            ->when($filterSource === 'import', fn ($q) => $q->where('is_imported', true));

        if ($sortBy === 'unit_id') {
            $dues->orderByRaw('unit_id IS NULL, unit_id ' . $sortDirection)->orderBy('dues.id');
        } elseif ($sortBy === 'created_at') {
            $dues->orderByRaw('DATE(COALESCE(created_at_manual, created_at)) ' . $sortDirection)
                ->orderByRaw('unit_id IS NULL')
                ->orderByRaw('(SELECT CAST(units.unit_no AS UNSIGNED) FROM units WHERE units.id = dues.unit_id) ASC')
                ->orderBy('dues.id');
        } else {
            $dues->orderBy($sortBy, $sortDirection)->orderBy('dues.id');
        }

        $dues = $dues->paginate(25)->withQueryString();

        $units = $apartment
            ? Unit::where('apartment_id', $apartment->id)->orderBy('unit_no')->get(['id', 'unit_no'])
            : collect();

        $cashBoxes = $apartment
            ? CashBox::query()
                ->where('apartment_id', $apartment->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
            : collect();

        $dueTypeOptions = DueType::options();
        $filters = compact('filterPeriod', 'filterPeriodEnd', 'filterStatus', 'filterSource', 'filterBatchId', 'filterSearch', 'filterUnitId', 'filterDueType', 'filterPlan');

        $historyKey = 'due_filters.'.auth()->id().'.'.($apartment?->id ?? 'none');
        $recentFilters = array_values(array_filter($request->session()->get($historyKey, []),
            fn ($item) => !isset($item['values']['source']) && !isset($item['values']['plan']) && !isset($item['values']['batch_id'])));
        $request->session()->put($historyKey, $recentFilters);
        $selection = array_filter([
            'period' => $filterPeriod, 'period_end' => $filterPeriodEnd, 'status' => $filterStatus,
            'batch_id' => $filterBatchId, 'search' => $filterSearch,
            'unit_id' => $filterUnitId, 'due_type' => $filterDueType,
        ], fn ($value) => $value !== null && $value !== '');
        if ($selection !== [] && ! $request->has('page') && ! $request->filled('batch_id')) {
            $labels = [];
            if ($filterPeriod) {
                $labels[] = \Carbon\Carbon::parse($filterPeriod.'-01')->locale('tr')->translatedFormat('F Y')
                    .($filterPeriodEnd !== $filterPeriod ? ' – '.\Carbon\Carbon::parse($filterPeriodEnd.'-01')->locale('tr')->translatedFormat('F Y') : '');
            }
            if ($filterDueType) $labels[] = collect($dueTypeOptions)->firstWhere('value', $filterDueType)['label'] ?? 'Hesap Açılış Bakiyesi';
            $statusNames = ['open' => 'Tüm Açık Borçlar', 'unpaid' => 'Vadesi Gelmemiş', 'partial' => 'Kısmen Ödendi', 'paid' => 'Ödendi', 'overdue' => 'Gecikmiş'];
            if ($filterStatus) $labels[] = $statusNames[$filterStatus];
            if ($filterUnitId) $labels[] = 'Daire '.($units->firstWhere('id', $filterUnitId)?->unit_no ?? $filterUnitId);
            if ($filterSearch) $labels[] = 'Arama: '.$filterSearch;
            $recentFilters = array_values(array_filter($recentFilters, fn ($item) => $item['values'] !== $selection));
            array_unshift($recentFilters, ['values' => $selection, 'label' => implode(' · ', $labels),
                'summary' => implode(' · ', array_slice($labels, 0, 2)), 'extra' => max(0, count($labels) - 2)]);
            $recentFilters = array_slice($recentFilters, 0, 3);
            $request->session()->put($historyKey, $recentFilters);
        }
        $listUrl = route('dues.index', $request->only(['from', 'period', 'period_end', 'status', 'source', 'batch_id', 'search', 'unit_id', 'due_type', 'plan', 'sort_by', 'sort_direction', 'page']));
        $returnKey = 'due_return.'.auth()->id();
        $returnUrls = $request->session()->get($returnKey, []);
        foreach ($dues as $due) {
            unset($returnUrls[$due->id]);
            $returnUrls[$due->id] = $listUrl;
        }
        $request->session()->put($returnKey, array_slice($returnUrls, -100, null, true));
        app(\App\Services\LateCompensationBalances::class)->attach($apartment, $dues->getCollection());

        return view('dues.index', compact('dues', 'apartment', 'sortBy', 'sortDirection', 'filters', 'isOwner', 'units', 'cashBoxes', 'dueTypeOptions', 'recentFilters'));
    }

    public function create(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->resolveApartment($currentApartment);

        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        if (! $this->isOwnerOf($apartment)) {
            abort(403, 'Bu işlem için yönetici yetkisi gereklidir.');
        }

        $request->validate([
            'due_type' => ['sometimes', Rule::in(DueType::values())],
            'account_id' => ['sometimes', 'integer', Rule::exists('accounts', 'id')->where(fn ($query) => $query
                ->where('apartment_id', $apartment->id)->whereNull('deleted_at')->where('is_active', true)
                ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
                ->when($request->query('due_type') === DueType::MalikPayi->value, fn ($query) => $query->where('type', Account::TYPE_OWNER)))],
        ]);
        $selectedDueType = $request->old('due_type', $request->query('due_type'));
        if (! in_array($selectedDueType, DueType::values(), true)) {
            $pickerTenant = Account::whereKey($request->query('account_id'))->where('apartment_id', $apartment->id)
                ->where('type', Account::TYPE_TENANT)->exists();
            return view('dues.select-type', compact('pickerTenant'));
        }

        $dueTypes = DueType::options();
        $categories = $this->selectableDueCategories($apartment->id)
            ->filter(fn ($category) => $category->{DueType::from($selectedDueType)->categoryPermission()});
        $accounts = Account::query()
            ->where('accounts.apartment_id', $apartment->id)
            ->where('accounts.is_active', true)
            ->whereIn('accounts.type', $selectedDueType === 'malik_payi' ? [Account::TYPE_OWNER] : [Account::TYPE_OWNER, Account::TYPE_TENANT])
            ->with('unit')
            ->leftJoin('units', 'accounts.unit_id', '=', 'units.id')
            ->orderByRaw('units.unit_no IS NULL, CAST(units.unit_no AS UNSIGNED)')
            ->orderBy('accounts.name')
            ->select('accounts.*')
            ->get();

        $selectedAccountId = $request->query('account_id');

        return view('dues.create', compact('apartment', 'dueTypes', 'categories', 'accounts', 'selectedAccountId', 'selectedDueType'));
    }

    public function accountEligibility(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->resolveApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }
        abort_unless($this->isOwnerOf($apartment), 403);
        $input = $request->validate(['created_at_manual' => ['required', 'date']]);
        $period = \Carbon\Carbon::parse($input['created_at_manual'])->startOfMonth();
        $result = [];
        foreach (Account::where('apartment_id', $apartment->id)->where('is_active', true)
            ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT])->get() as $account) {
            foreach (DueType::cases() as $type) {
                try {
                    app(DueTargeting::class)->assertAccount($account, $type, $period);
                    $result[$account->id][$type->value] = null;
                } catch (\Illuminate\Validation\ValidationException $exception) {
                    $result[$account->id][$type->value] = collect($exception->errors())->flatten()->first();
                }
            }
        }
        return response()->json(['accounts' => $result]);
    }

    public function createBatch(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->resolveApartment($currentApartment);

        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        $selectedDueType = $request->old('due_type', $request->query('due_type'));
        if (! in_array($selectedDueType, DueType::values(), true)) {
            return view('dues.select-type');
        }

        $dueTypes = DueType::batchOptions();
        $categories = $this->selectableDueCategories($apartment->id)
            ->filter(fn ($category) => $category->{DueType::from($selectedDueType)->categoryPermission()});
        $expenseCategories = Category::query()
            ->where('apartment_id', $apartment->id)
            ->where('allow_expense', true)
            ->where('is_active', true)
            ->orderedForDisplay()
            ->get();

        $unitsCollection = Unit::query()
            ->where('apartment_id', $apartment->id)
            ->orderBy('unit_no')
            ->get(['id', 'unit_no', 'block', 'square_meters', 'share_coefficient']);

        $units = $unitsCollection->count();

        $unitsData = $unitsCollection->map(fn ($u) => [
            'label' => ($u->block ? $u->block . '/' : '') . $u->unit_no,
            'sqm'   => (float) ($u->square_meters ?? 0),
            'coef'  => (float) ($u->share_coefficient ?? 0),
        ]);

        // Get all expenses grouped by period for JavaScript calculation (SQLite compatible)
        $expensesByPeriod = Expense::withoutOpening()
            ->where('apartment_id', $apartment->id)
            ->selectRaw("DATE_FORMAT(expense_date, '%Y-%m') as period, SUM(amount) as total")
            ->groupBy('period')
            ->pluck('total', 'period')
            ->toArray();

        // Get category-wise expenses for filtered calculation
        $expensesByCategory = [];
        foreach ($expenseCategories as $category) {
            $categoryExpenses = Expense::withoutOpening()
                ->where('apartment_id', $apartment->id)
                ->where('category_id', $category->id)
                ->selectRaw("DATE_FORMAT(expense_date, '%Y-%m') as period, SUM(amount) as total")
                ->groupBy('period')
                ->pluck('total', 'period')
                ->toArray();
            $expensesByCategory[$category->id] = $categoryExpenses;
        }

        $consumptionPeriods = \App\Models\ConsumptionPeriod::where('apartment_id', $apartment->id)->unused()->billable($apartment->id)->orderByDesc('end_date')->get();
        $consumptionLabels = array_filter(\App\Models\ConsumptionSetting::TYPES, [\App\Models\ConsumptionSetting::class, 'enabledFor'], ARRAY_FILTER_USE_KEY);
        $legacyElectricity = $consumptionPeriods->contains('consumption_type', 'electricity');
        if (! $legacyElectricity) {
            unset($consumptionLabels['electricity']);
        } else {
            $consumptionLabels['electricity'] = 'Elektrik (Geçmiş Dönemler)';
        }
        $consumptionLabels += \App\Models\ConsumptionSetting::customTypes($apartment->id)
            ->where('is_active', true)->orderBy('name')->pluck('name', 'consumption_type')->all();
        return view('dues.batch-create', compact('apartment', 'dueTypes', 'categories', 'expenseCategories', 'units', 'unitsData', 'expensesByPeriod', 'expensesByCategory', 'selectedDueType', 'consumptionPeriods', 'consumptionLabels'));
    }

    public function getExpensesForPeriod(Request $request, CurrentApartment $currentApartment)
    {
        try {
            $apartment = $currentApartment->getFor(auth()->user());

            if (! $apartment) {
                return response()->json(['error' => 'Apartman seçili değil'], 403);
            }

            $range = $request->validate(['period' => ['required', 'date_format:Y-m'], 'period_end' => ['nullable', 'date_format:Y-m', 'after_or_equal:period']]);
            $period = $range['period'];
            $periodStart = \Carbon\Carbon::parse($period . '-01')->startOfMonth();
            $periodEnd = \Carbon\Carbon::parse(($range['period_end'] ?? $period).'-01')->endOfMonth();

            $expenses = Expense::withoutOpening()
                ->where('apartment_id', $apartment->id)
                ->whereDate('expense_date', '>=', $periodStart)
                ->whereDate('expense_date', '<=', $periodEnd)
                ->with('categoryRelation')
                ->orderBy('expense_date')
                ->get()
                ->map(fn ($expense) => [
                    'id' => $expense->id,
                    'reference_number' => $expense->reference_number,
                    'description' => $expense->description,
                    'amount' => $expense->amount,
                    'expense_date' => $expense->expense_date?->format('d.m.Y'),
                    'category_name' => $expense->categoryRelation?->name ?? '-',
                ]);

            return response()->json($expenses);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function store(Request $request, CurrentApartment $currentApartment)
    {
        $apartment = $this->resolveApartment($currentApartment);

        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        if (! $this->isOwnerOf($apartment)) {
            abort(403, 'Bu işlem için yönetici yetkisi gereklidir.');
        }

        $heating = $request->input('distribution_type') === DueBatch::DISTRIBUTION_CONSUMPTION
            && $request->input('consumption_type') === 'heating';
        if ($heating) {
            abort_unless(\App\Models\ConsumptionSetting::enabledFor('heating'), 403);
        }

        $validated = $request->validate([
            'source_type' => ['required', Rule::in([DueBatch::SOURCE_EXPENSES, DueBatch::SOURCE_MANUAL, DueBatch::SOURCE_INDIVIDUAL, DueBatch::SOURCE_FIXED])],
            'distribution_type' => ['required', Rule::in([DueBatch::DISTRIBUTION_EQUAL, DueBatch::DISTRIBUTION_INDIVIDUAL, DueBatch::DISTRIBUTION_SQUARE_METERS, DueBatch::DISTRIBUTION_SHARE_COEFFICIENT, DueBatch::DISTRIBUTION_CONSUMPTION])],
            'due_date' => ['required', 'date'],
            'due_type' => ['required', Rule::in($request->input('source_type') === DueBatch::SOURCE_INDIVIDUAL
                ? DueType::values()
                : array_column(DueType::batchOptions(), 'value'))],
            'category_id' => $this->categoryRules($request, $apartment->id),
            'description' => ['nullable', 'string', 'max:255'],
            'created_at_manual' => ['required', 'date'],
            'source_period' => ['required_if:source_type,'.DueBatch::SOURCE_EXPENSES, 'required_with:source_period_end', 'nullable', 'date_format:Y-m'],
            'source_period_end' => ['nullable', 'date_format:Y-m', 'after_or_equal:source_period'],
            'selected_expense_ids' => ['nullable', 'string'],
            'source_amount' => $heating ? ['exclude'] : ['required_if:source_type,'.DueBatch::SOURCE_MANUAL, 'nullable', 'numeric', 'min:0.01'],
            'fixed_amount'  => ['required_if:source_type,'.DueBatch::SOURCE_FIXED,  'nullable', 'numeric', 'min:0.01'],
            'account_id' => [
                'required_if:source_type,'.DueBatch::SOURCE_INDIVIDUAL,
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query
                    ->where('apartment_id', $apartment->id)
                    ->whereNull('deleted_at')
                    ->where('is_active', true)
                    ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
                    ->when($request->input('due_type') === DueType::MalikPayi->value,
                        fn ($query) => $query->where('type', Account::TYPE_OWNER))),
            ],
            'individual_amount' => ['required_if:source_type,'.DueBatch::SOURCE_INDIVIDUAL, 'nullable', 'numeric', 'min:0.01'],
            'round_to_integer' => ['nullable', 'boolean'],
            'consumption_type' => ['required_if:distribution_type,consumption', 'nullable', Rule::in(array_keys(\App\Models\ConsumptionSetting::labelsFor($apartment->id)))],
            'consumption_period_id' => ['required_if:distribution_type,consumption', 'nullable', 'integer', Rule::exists('consumption_periods', 'id')->where('apartment_id', $apartment->id)],
        ], [
            'account_id.exists' => 'Aktif bir kiracı veya kat maliki hesabı seçin. Kat Maliki Borcu yalnızca kat maliki hesabına yazılabilir.',
        ]);

        if ($validated['distribution_type'] === DueBatch::DISTRIBUTION_CONSUMPTION
            && ! in_array($validated['source_type'], [DueBatch::SOURCE_MANUAL, DueBatch::SOURCE_EXPENSES], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['distribution_type' => 'Tüketime göre dağıtım toplam tutar veya dönem gideri üzerinden yapılır.']);
        }

        if ($heating && $validated['source_type'] !== DueBatch::SOURCE_MANUAL) {
            throw \Illuminate\Validation\ValidationException::withMessages(['source_type' => 'Isınma için Tutardan Hesapla seçeneğini kullanın.']);
        }

        // Period formdan gönderilmemişse oluşturulma tarihinden otomatik belirle
        if ($validated['source_type'] === DueBatch::SOURCE_EXPENSES && ! \App\Support\FeatureGate::allows($apartment, 'expense_distribution')) {
            abort(403, 'Giderin dairelere dağıtılması ücretli plandadır.');
        }

        if (in_array($validated['distribution_type'], [DueBatch::DISTRIBUTION_SQUARE_METERS, DueBatch::DISTRIBUTION_SHARE_COEFFICIENT], true)
            && ! \App\Support\FeatureGate::allows($apartment, 'distribution_advanced')) {
            abort(403, 'Metrekare ve gider dağıtım katsayısı dağıtımı ücretli plandadır.');
        }

        $validated['period'] = \Carbon\Carbon::parse($validated['created_at_manual'])->format('Y-m');

        if ($validated['source_type'] === DueBatch::SOURCE_FIXED && $validated['distribution_type'] !== DueBatch::DISTRIBUTION_EQUAL) {
            $validated['distribution_type'] = DueBatch::DISTRIBUTION_EQUAL;
        }

        if ($validated['source_type'] === DueBatch::SOURCE_INDIVIDUAL && $validated['distribution_type'] !== DueBatch::DISTRIBUTION_INDIVIDUAL) {
            return back()->withErrors(['distribution_type' => 'Birebir borçlandırma için dağıtım yöntemi birebir olmalıdır.'])->withInput();
        }

        if ($validated['source_type'] !== DueBatch::SOURCE_INDIVIDUAL && $validated['distribution_type'] === DueBatch::DISTRIBUTION_INDIVIDUAL) {
            return back()->withErrors(['distribution_type' => 'Birebir dağıtım yalnızca birebir borçlandırma kaynağıyla kullanılabilir.'])->withInput();
        }

        $selectedExpenseIds = collect(explode(',', $heating ? '' : $request->input('selected_expense_ids', '')))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
        $sourceAmount = $heating ? 0.0 : $this->sourceAmount($apartment->id, $validated, $selectedExpenseIds);

        $roundToInteger = filter_var($validated['round_to_integer'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $fromExpenses = $validated['source_type'] === DueBatch::SOURCE_EXPENSES;
        $wholeLira = $roundToInteger && ! $heating
            && ($validated['source_type'] === DueBatch::SOURCE_MANUAL || $fromExpenses);
        $originalAmount = $sourceAmount;
        if ($wholeLira && ! $fromExpenses) {
            $request->validate(['source_amount' => 'required|numeric|min:1|multiple_of:1|max:9999999999'], [
                'source_amount.multiple_of' => 'Dağıtılacak toplam tutarı tam TL olarak girin.',
            ]);
        } elseif ($roundToInteger && $validated['distribution_type'] !== DueBatch::DISTRIBUTION_CONSUMPTION) {
            $sourceAmount = ceil($sourceAmount);
        }

        if (! $heating && $sourceAmount <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'source_amount' => 'Borçlandırılacak toplam tutar sıfırdan büyük olmalıdır.',
            ]);
        }
        if ($wholeLira && $validated['distribution_type'] !== DueBatch::DISTRIBUTION_CONSUMPTION && $sourceAmount > 9999999999) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'source_amount' => 'Tam TL dağıtım toplamı en fazla 9.999.999.999 TL olabilir.',
            ]);
        }

        $validated['category_id'] = $this->resolveDueCategoryId(
            $apartment->id,
            $validated['due_type'],
            $validated['category_id'] ?? null,
        );


        if ($request->routeIs('dues.batch.preview-whole-lira')) {
            abort_unless($wholeLira && $validated['distribution_type'] !== DueBatch::DISTRIBUTION_CONSUMPTION, 422);
            $rows = $this->wholeLiraBatchShares($apartment, $validated, (int) $sourceAmount);

            return response()->json([
                'total' => (int) $sourceAmount,
                'counts' => array_count_values(array_column($rows, 'amount')),
                ...($fromExpenses ? ['source_total' => $originalAmount] : []),
            ]);
        }

        if ($validated['distribution_type'] === DueBatch::DISTRIBUTION_CONSUMPTION) {
            return $this->consumptionFlow($request, $apartment, $validated, $selectedExpenseIds, $sourceAmount);
        }

        DB::transaction(function () use ($apartment, $validated, $selectedExpenseIds, $sourceAmount, $roundToInteger, $wholeLira) {
            $apartment = Apartment::query()->lockForUpdate()->findOrFail($apartment->id);
            $batch = DueBatch::create([
                'apartment_id' => $apartment->id,
                'due_type' => $validated['due_type'],
                'source_type' => $validated['source_type'],
                'distribution_type' => $validated['distribution_type'],
                'assessment_date' => $validated['created_at_manual'],
                'source_period' => isset($validated['source_period']) ? $validated['source_period'].'-01' : null,
                'source_period_end' => $validated['source_type'] === DueBatch::SOURCE_EXPENSES ? ($validated['source_period_end'] ?? $validated['source_period']).'-01' : null,
                'category_filter_ids' => $selectedExpenseIds,
                'source_amount' => $sourceAmount,
                'description' => $validated['description'] ?? null,
                'created_by' => auth()->id(),
            ]);

            if ($wholeLira) {
                foreach ($this->wholeLiraBatchShares($apartment, $validated, (int) $sourceAmount) as $row) {
                    $this->createDue($batch, $row['unit'], $row['account'], $row['amount'], $validated);
                }
                if ((float) $batch->dues()->sum('amount') !== $sourceAmount) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'source_amount' => 'Oluşturulan borçların toplamı dağıtılacak tutarla eşleşmedi. Bilgileri kontrol edip yeniden deneyin.',
                    ]);
                }

                return;
            }

            if ($validated['source_type'] === DueBatch::SOURCE_INDIVIDUAL) {
                $account = Account::query()->where('apartment_id', $apartment->id)->findOrFail($validated['account_id']);
                $this->createDue($batch, $account->unit, $account, $sourceAmount, $validated);

                return;
            }

            if ($validated['source_type'] === DueBatch::SOURCE_FIXED) {
                $perUnitAmount = (float) $validated['fixed_amount'];
                $periodStart   = \Carbon\Carbon::parse($validated['period'].'-01')->startOfMonth();
                $periodEnd     = $periodStart->copy()->endOfMonth();

                $units = Unit::query()
                    ->with(['ownerAccount', 'accounts'])
                    ->where('apartment_id', $apartment->id)
                    ->orderBy('unit_no')
                    ->get();

                foreach ($units as $unit) {
                    $account = app(DueTargeting::class)->accountFor($unit, $periodStart, DueType::from($validated['due_type']));
                    if ($account) {
                        $this->createDue($batch, $unit, $account, $perUnitAmount, $validated);
                    }
                }

                return;
            }

            $periodStart = \Carbon\Carbon::parse($validated['period'].'-01')->startOfMonth();
            $periodEnd = $periodStart->copy()->endOfMonth();

            $units = Unit::query()
                ->with(['ownerAccount', 'accounts'])
                ->where('apartment_id', $apartment->id)
                ->orderBy('unit_no')
                ->get();

            $unitAccounts = [];
            foreach ($units as $unit) {
                $account = app(DueTargeting::class)->accountFor($unit, $periodStart, DueType::from($validated['due_type']));
                if ($account) {
                    $unitAccounts[] = ['unit' => $unit, 'account' => $account];
                }
            }

            if (empty($unitAccounts)) {
                return;
            }

            $distributionType = $validated['distribution_type'];
            $lastIndex = count($unitAccounts) - 1;
            $billedTotal = 0.0;

            if ($distributionType === DueBatch::DISTRIBUTION_EQUAL) {
                $amountPerUnit = $roundToInteger
                    ? (int) ceil($sourceAmount / count($unitAccounts))
                    : round($sourceAmount / count($unitAccounts), 2);
                $allocated = 0;
                foreach ($unitAccounts as $index => $item) {
                    $amount = $roundToInteger
                        ? $amountPerUnit
                        : ($index === $lastIndex ? round($sourceAmount - $allocated, 2) : $amountPerUnit);
                    if (! $roundToInteger) {
                        $allocated += $amount;
                    }
                    $billedTotal += $amount;
                    $this->createDue($batch, $item['unit'], $item['account'], $amount, $validated);
                }
            } else {
                // Ağırlıklı dağıtım (metrekare veya pay çarpanı)
                $totalWeight = collect($unitAccounts)->sum(function ($item) use ($distributionType) {
                    return $distributionType === DueBatch::DISTRIBUTION_SQUARE_METERS
                        ? (float) ($item['unit']->square_meters ?? 0)
                        : (float) ($item['unit']->share_coefficient ?? 0);
                });

                if ($totalWeight <= 0) {
                    // Ağırlık bilgisi yoksa eşit dağıt
                    $amountPerUnit = $roundToInteger
                        ? (int) ceil($sourceAmount / count($unitAccounts))
                        : round($sourceAmount / count($unitAccounts), 2);
                    $allocated = 0;
                    foreach ($unitAccounts as $index => $item) {
                        $amount = $roundToInteger
                            ? $amountPerUnit
                            : ($index === $lastIndex ? round($sourceAmount - $allocated, 2) : $amountPerUnit);
                        if (! $roundToInteger) {
                            $allocated += $amount;
                        }
                        $billedTotal += $amount;
                        $this->createDue($batch, $item['unit'], $item['account'], $amount, $validated);
                    }
                } else {
                    $allocated = 0;
                    foreach ($unitAccounts as $index => $item) {
                        $weight = $distributionType === DueBatch::DISTRIBUTION_SQUARE_METERS
                            ? (float) ($item['unit']->square_meters ?? 0)
                            : (float) ($item['unit']->share_coefficient ?? 0);
                        $amount = $roundToInteger
                            ? (int) ceil($sourceAmount * $weight / $totalWeight)
                            : ($index === $lastIndex ? round($sourceAmount - $allocated, 2) : round($sourceAmount * $weight / $totalWeight, 2));
                        if (! $roundToInteger) {
                            $allocated += $amount;
                        }
                        $billedTotal += $amount;
                        $this->createDue($batch, $item['unit'], $item['account'], $amount, $validated);
                    }
                }
            }

            if ($roundToInteger) {
                $batch->update(['source_amount' => $billedTotal]);
            }
        });

        return redirect()->route('dues.index')->with('status', 'Borçlandırma oluşturuldu.');
    }

    private function wholeLiraBatchShares(Apartment $apartment, array $input, int $total): array
    {
        $date = \Carbon\Carbon::parse($input['period'].'-01');
        $type = DueType::from($input['due_type']);
        $targeting = app(DueTargeting::class);
        $units = Unit::where('apartment_id', $apartment->id)->with(['ownerAccount', 'accounts'])
            ->orderBy('unit_no')->orderBy('id')->get();
        $rows = [];
        foreach ($units as $unit) {
            $account = $targeting->accountFor($unit, $date, $type);
            if ($account) {
                $rows[] = ['unit' => $unit, 'account' => $account, 'weight' => match ($input['distribution_type']) {
                    DueBatch::DISTRIBUTION_SQUARE_METERS => max(0, (float) $unit->square_meters),
                    DueBatch::DISTRIBUTION_SHARE_COEFFICIENT => max(0, (float) $unit->share_coefficient),
                    default => 1,
                }];
            }
        }

        if ($rows === []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['source_amount' => 'Borçlandırılacak uygun hesap bulunamadı.']);
        }

        $weights = array_column($rows, 'weight');
        $shares = WholeLiraDistribution::split($total, array_sum($weights) > 0 ? $weights : array_fill(0, count($rows), 1));
        $aidatCategory = $type === DueType::Aidat ? $this->aidatReconciliation->categoryFor($apartment) : null;
        $result = [];
        foreach ($rows as $index => $row) {
            if ($shares[$index] === 0) {
                continue;
            }
            if ($aidatCategory && (int) $input['category_id'] === $aidatCategory->id
                && $this->aidatReconciliation->hasExistingAidatDue($apartment, $row['account']->id, $input['period'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'category_id' => 'Dağıtıma dahil bir hesapta bu ay için Genel Aidat zaten var.',
                ]);
            }
            $result[] = [...$row, 'amount' => $shares[$index]];
        }

        return $result;
    }

    private function consumptionPreview(Request $request, Apartment $apartment, array $input, array $summary, bool $changed = false)
    {
        $token = (string) \Illuminate\Support\Str::uuid();
        $request->session()->put('consumption_confirmation', ['token' => $token, 'user_id' => auth()->id(),
            'apartment_id' => $apartment->id, 'input' => $input, 'fingerprint' => hash('sha256', json_encode($summary)), 'expires_at' => now()->addMinutes(30)->timestamp]);
        return view('dues.consumption-preview', compact('input', 'summary', 'token', 'changed'));
    }

    public function confirmConsumption(Request $request, CurrentApartment $currentApartment)
    {
        $apartment = $this->resolveApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) { return $apartment; }
        abort_unless($this->isOwnerOf($apartment), 403);
        $pending = $request->session()->get('consumption_confirmation');
        abort_unless($pending && is_string($request->input('confirmation_token')) && hash_equals($pending['token'], $request->input('confirmation_token'))
            && $pending['user_id'] === auth()->id() && $pending['apartment_id'] === $apartment->id && $pending['expires_at'] >= now()->timestamp, 419);
        if ($request->boolean('return_to_form')) {
            $request->session()->forget('consumption_confirmation');
            return redirect()->route('dues.batch.create', ['due_type' => $pending['input']['due_type'], 'source_type' => $pending['input']['source_type']])->withInput($pending['input']);
        }
        $request->replace([...$pending['input'], 'confirmation_token' => $pending['token']]);
        return $this->store($request, $currentApartment);
    }

    private function consumptionFlow(Request $request, Apartment $apartment, array $input, array $expenseIds, float $amount)
    {
        return DB::transaction(function () use ($request, $apartment, $input, $expenseIds, $amount) {
            $apartment = Apartment::whereKey($apartment->id)->lockForUpdate()->firstOrFail();
            $summary = app(\App\Services\ConsumptionDistribution::class)->summary($apartment, $input, $amount);
            $pending = $request->session()->get('consumption_confirmation');
            $confirming = $request->routeIs('dues.consumption.confirm');
            if (! $confirming || ! $summary['can_confirm'] || ! hash_equals($pending['fingerprint'], hash('sha256', json_encode($summary)))) {
                return $this->consumptionPreview($request, $apartment, $input, $summary, $confirming);
            }
            $batch = DueBatch::create(['apartment_id' => $apartment->id, 'due_type' => $input['due_type'], 'source_type' => $input['source_type'],
                'distribution_type' => DueBatch::DISTRIBUTION_CONSUMPTION, 'consumption_period_id' => $summary['period_id'],
                'assessment_date' => $input['created_at_manual'], 'source_period' => ! $summary['is_amount'] && isset($input['source_period']) ? $input['source_period'].'-01' : null,
                'source_period_end' => $input['source_type'] === DueBatch::SOURCE_EXPENSES ? ($input['source_period_end'] ?? $input['source_period']).'-01' : null,
                'source_amount' => $summary['billed_cents'] / 100, 'category_filter_ids' => $expenseIds, 'distribution_snapshot' => [...$summary, 'debt_fields' => [
                    'category_id' => $input['category_id'], 'due_date' => $input['due_date'],
                    'created_at_manual' => $input['created_at_manual'], 'description' => $input['description'] ?? null,
                ]],
                'description' => $input['description'] ?? null, 'created_by' => auth()->id()]);
            $expectedCount = 0;
            foreach ($summary['rows'] as $row) {
                if (! $row['amount_cents']) { continue; }
                $unit = Unit::where('apartment_id', $apartment->id)->findOrFail($row['unit_id']);
                $account = Account::where('apartment_id', $apartment->id)->findOrFail($row['account_id']);
                $this->createDue($batch, $unit, $account, $row['amount_cents'] / 100, $input);
                $expectedCount++;
            }
            if ($batch->dues()->count() !== $expectedCount || (int) round($batch->dues()->sum('amount') * 100) !== $summary['billed_cents']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['consumption_period_id' => 'Borçlandırma tutarları değişti. Önizlemeyi yeniden oluşturun.']);
            }
            $request->session()->forget('consumption_confirmation');
            $status = $summary['is_amount'] ? 'Kayıtlı gider paylaşım tutarları borçlandırıldı.' : 'Tüketime göre borçlandırma oluşturuldu.';
            return redirect()->route('dues.index', ['batch_id' => $batch->id])->with('status', $status);
        });
    }

    public function cancelConsumptionBatch(Request $request, CurrentApartment $currentApartment, string $batch)
    {
        $apartment = $this->resolveApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) { return $apartment; }
        abort_unless($this->isOwnerOf($apartment), 403);
        $periodId = DB::transaction(function () use ($apartment, $batch) {
            Apartment::whereKey($apartment->id)->lockForUpdate()->firstOrFail();
            $batch = DueBatch::where('apartment_id', $apartment->id)->whereNotNull('consumption_period_id')->lockForUpdate()->findOrFail($batch);
            abort_unless(\App\Models\ConsumptionSetting::enabledFor($batch->consumptionPeriod->consumption_type), 403);
            $dues = $batch->dues()->lockForUpdate()->get();
            foreach ($dues as $due) {
                if ($due->allocations()->exists() || in_array($due->status, ['paid', 'partial'], true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['batch' => 'Tahsilat bulunan borçlandırma iptal edilemez.']);
                }
            }
            foreach ($dues as $due) { $due->transactions()->delete(); $due->delete(); }
            $batch->update(['consumption_cancelled_at' => now()]);
            return $batch->consumption_period_id;
        });
        return redirect()->route('meters.history.detail', $periodId)->with('status', 'Borçlandırma iptal edildi. Okuma dönemi yeniden seçilebilir.');
    }

    public function show(CurrentApartment $currentApartment, Due $due)
    {
        if ($response = $this->authorizeDue($currentApartment, $due)) {
            return $response;
        }

        $due->load([
            'allocations.payment' => fn ($q) => $q->withCount('allocations'),
            'transactions',
            'batch' => fn ($query) => $query->where('apartment_id', $due->apartment_id),
            'batch.plan' => fn ($query) => $query->where('apartment_id', $due->apartment_id),
            'batch.assessmentPlan' => fn ($query) => $query->where('apartment_id', $due->apartment_id),
            'batch.assessmentInstallment',
            'batch.consumptionPeriod' => fn ($query) => $query->where('apartment_id', $due->apartment_id),
        ]);

        $unitId = $due->unit_id ?: $due->account?->unit_id;

        $transferableAccounts = ! $due->is_opening && $unitId
            ? Account::query()
                ->where('apartment_id', $due->apartment_id)
                ->where('unit_id', $unitId)
                ->where('id', '!=', $due->account_id)
                ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
                ->orderBy('name')
                ->get(['id', 'name', 'type'])
            : collect();

        $cashBoxes = CashBox::query()
            ->where('apartment_id', $due->apartment_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        app(\App\Services\LateCompensationBalances::class)->attach($due->apartment, [$due]);
        $lateCompensationWaivers = $due->late_compensation_applies && app(LateCompensationScope::class)->previewEnabled()
            ? DB::table('late_compensation_waivers')->where('due_id', $due->id)->latest('id')->get() : collect();

        return view('dues.show', compact('due', 'transferableAccounts', 'cashBoxes', 'lateCompensationWaivers'));
    }

    public function edit(CurrentApartment $currentApartment, Due $due)
    {
        if ($response = $this->authorizeDue($currentApartment, $due)) {
            return $response;
        }

        if ($due->is_opening) {
            return redirect()->route('accounts.edit', $due->account_id)->withFragment('opening-balance');
        }


        $due->load('allocations');
        $dueTypes = DueType::options();
        $categories = $this->selectableDueCategories($due->apartment_id, $due->category_id);
        $accounts = Account::where('accounts.apartment_id', $due->apartment_id)
            ->whereIn('accounts.type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
            ->with('unit')
            ->leftJoin('units', 'accounts.unit_id', '=', 'units.id')
            ->orderByRaw('units.unit_no IS NULL, CAST(units.unit_no AS UNSIGNED)')
            ->orderBy('accounts.name')
            ->select('accounts.*')
            ->get();

        return view('dues.edit', compact('due', 'dueTypes', 'categories', 'accounts'));
    }

    public function update(Request $request, CurrentApartment $currentApartment, Due $due)
    {
        if ($response = $this->authorizeDue($currentApartment, $due)) {
            return $response;
        }

        if ($due->is_opening) {
            return redirect()->route('accounts.edit', $due->account_id)->withFragment('opening-balance')->with('error', 'Açılış bakiyesini hesap düzenleme ekranından değiştirin.');
        }


        $request->mergeIfMissing(['due_type' => $due->due_type->value]);
        $validated = $request->validate([
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('apartment_id', $due->apartment_id)],
            'due_type' => ['sometimes', 'required', Rule::in([$due->due_type->value])],
            'category_id' => $this->categoryRules($request, $due->apartment_id, $due),
            'due_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'created_at_manual' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $validated['period'] = \Carbon\Carbon::parse($validated['created_at_manual'])->format('Y-m');

        // Daire bilgisi, seçilen hesabın dairesinden otomatik belirlenir
        if (isset($validated['account_id'])) {
            $account = Account::query()->where('apartment_id', $due->apartment_id)->findOrFail($validated['account_id']);
            $validated['unit_id'] = $account->unit_id;
        } else {
            $validated['unit_id'] = $due->unit_id;
        }
        // Eski borcu yalnız tutar/açıklama düzenlenirken yeniden hedeflemeyiz.
        // Hesap veya dönem değişikliği ise yeni bir hedefleme kararıdır.
        if (($validated['account_id'] ?? $due->account_id) != $due->account_id || $validated['period'] !== $due->period) {
            app(DueTargeting::class)->assertAccount(
                Account::where('apartment_id', $due->apartment_id)->findOrFail($validated['account_id'] ?? $due->account_id),
                $due->due_type, \Carbon\Carbon::parse($validated['period'].'-01'),
            );
        }

        // Aidat + Aidat tekillik kontrolü: hesap veya dönem değişiyorsa
        $apartment = Apartment::query()->findOrFail($due->apartment_id);
        $dueDueType = is_string($due->due_type) ? $due->due_type : $due->due_type->value;
        $aidatCategory = $dueDueType === DueType::Aidat->value
            ? $this->aidatReconciliation->categoryFor($apartment)
            : null;
        $validated['due_type'] = $validated['due_type'] ?? $dueDueType;
        $validated['category_id'] = $this->resolveDueCategoryId(
            $due->apartment_id,
            $validated['due_type'],
            $validated['category_id'] ?? null,
        );

        if (isset($validated['account_id']) && $validated['account_id'] != $due->account_id) {
            if ($aidatCategory && $due->category_id === $aidatCategory->id) {
                if ($this->aidatReconciliation->hasExistingAidatDue($apartment, $validated['account_id'], $validated['period'], $due->id)) {
                    return back()->withErrors(['account_id' => 'Bu hesap için seçilen dönemde zaten Aidat borcu bulunuyor.'])->withInput();
                }
            }
        }

        if (isset($validated['period']) && $validated['period'] != $due->period) {
            if ($aidatCategory && $due->category_id === $aidatCategory->id) {
                $targetAccountId = $validated['account_id'] ?? $due->account_id;
                if ($this->aidatReconciliation->hasExistingAidatDue($apartment, $targetAccountId, $validated['period'], $due->id)) {
                    return back()->withErrors(['created_at_manual' => 'Bu hesap için seçilen dönemde zaten Aidat borcu bulunuyor.'])->withInput();
                }
            }
        }

        DB::transaction(function () use ($due, $validated) {
            $guard = app(DueCollectionGuard::class);
            if ($due->account_id !== null) {
                $guard->lockAccount($due->apartment_id, $due->account_id);
            }
            $due = Due::whereKey($due->id)->lockForUpdate()->firstOrFail();
            $replay = app(DueCollectionReplay::class);
            if (array_key_exists('account_id', $validated) && $validated['account_id'] != $due->account_id
                && ($guard->tracked($due) || $replay->applies($due->apartment_id, $due->account_id)
                    || $replay->applies($due->apartment_id, $validated['account_id']))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'account_id' => 'Bu borcu taşımak için borç devir işlemini kullanın.',
                ]);
            }
            $datesLocked = $due->late_compensation_applies && ($due->status === 'paid' || $due->allocations()->exists());
            $dueDateChanged = $due->due_date?->toDateString() !== LateCompensationCalculator::day($validated['due_date'])->toDateString();
            $recordDate = $datesLocked ? $due->record_date : $due->created_at_manual;
            $recordDateChanged = $recordDate?->toDateString() !== LateCompensationCalculator::day($validated['created_at_manual'])->toDateString();

            if ($datesLocked && ($dueDateChanged || $recordDateChanged)) {
                $errors = [];
                if ($recordDateChanged) {
                    $errors['created_at_manual'] = 'Gecikme tazminatı kapsamındaki tahsisli borcun oluşturulma tarihi değiştirilemez.';
                }
                if ($dueDateChanged) {
                    $errors['due_date'] = 'Gecikme tazminatı kapsamındaki tahsisli borcun son ödeme tarihi değiştirilemez.';
                }
                throw \Illuminate\Validation\ValidationException::withMessages($errors);
            }

            $financialChange = LateCompensationCalculator::cents($due->amount) !== LateCompensationCalculator::cents($validated['amount'])
                || $dueDateChanged || $recordDateChanged;
            $change = function () use ($due, $validated, $datesLocked) {
                $due->refresh();
                $paid = LateCompensationCalculator::cents($due->amount) - LateCompensationCalculator::cents($due->remaining_amount);
                $remaining = max(0, LateCompensationCalculator::cents($validated['amount']) - $paid);
                $attributes = collect($validated)->except('period');
                if ($datesLocked) {
                    $attributes = $attributes->except(['due_date', 'created_at_manual']);
                }
                $due->update($attributes->all() + [
                    'remaining_amount' => LateCompensationCalculator::money($remaining),
                ]);
                $due->transactions()->first()?->update([
                    'amount' => $validated['amount'],
                    ...($datesLocked ? [] : ['transaction_date' => $validated['created_at_manual']]),
                    'description' => $validated['description'] ?? $due->category?->name.' borçlandırması',
                ]);
            };
            if ($financialChange && $replay->applies($due->apartment_id, $due->account_id)) {
                $firstPayment = \App\Models\Payment::whereHas('allocations', fn ($query) => $query->where('due_id', $due->id))
                    ->where('apartment_id', $due->apartment_id)->where('account_id', $due->account_id)->min('payment_date');
                $created = $due->created_at?->copy()->timezone('Europe/Istanbul')->toDateString() ?? $due->record_date->toDateString();
                $replay->run($due->apartment_id, $due->account_id, $firstPayment ? min($created, substr($firstPayment, 0, 10)) : $created, $change);
            } else {
                if ($financialChange) {
                    $guard->protectDue($due);
                }
                $change();
            }
        });

        return redirect()->route('dues.show', $due)->with('status', 'Aidat kaydı güncellendi.');
    }

    public function destroy(CurrentApartment $currentApartment, Due $due)
    {
        if ($response = $this->authorizeDue($currentApartment, $due)) {
            return $response;
        }

        if ($due->is_opening) {
            return redirect()->route('accounts.edit', $due->account_id)->withFragment('opening-balance')->with('error', 'Açılış bakiyesini hesap düzenleme ekranından değiştirin.');
        }


        $deleted = DB::transaction(function () use ($due) {
            app(DueCollectionGuard::class)->lockAccount($due->apartment_id, $due->account_id);
            $due = Due::whereKey($due->id)->lockForUpdate()->firstOrFail();
            if ($due->allocations()->exists()) {
                return false;
            }
            $due->transactions()->delete();
            $due->delete();

            return true;
        });
        if (! $deleted) {
            return redirect()->route('dues.show', $due)->with('error', 'Bu aidatı kapatan tahsilatlar olduğu için silinemez.');
        }

        return redirect()->to(session('due_return.'.auth()->id().'.'.$due->id, route('dues.index')))->with('status', 'Aidat kaydı silindi.');
    }

    public function bulkDestroy(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->resolveApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $ids = array_filter(explode(',', $request->input('ids', '')));

        if (empty($ids)) {
            return redirect()->route('dues.index')->with('error', 'Silinecek kayıt seçilmedi.');
        }

        $dues = Due::withoutOpening()
            ->whereIn('id', $ids)
            ->where('apartment_id', $apartment->id)
            ->whereNotIn('status', ['paid', 'partial'])
            ->where(fn ($query) => $query->where('late_compensation_applies', false)->orWhereDoesntHave('allocations'))
            ->get();

        $deleted = DB::transaction(function () use ($dues, $apartment) {
            $guard = app(DueCollectionGuard::class);
            foreach ($dues->pluck('account_id')->filter()->unique()->sort() as $accountId) {
                $guard->lockAccount($apartment->id, $accountId);
            }
            $count = 0;
            foreach (Due::where('apartment_id', $apartment->id)->whereIn('id', $dues->modelKeys())
                ->orderBy('id')->lockForUpdate()->get() as $due) {
                if (in_array($due->status, ['paid', 'partial'], true)
                    || ($due->late_compensation_applies && $due->allocations()->exists())) {
                    continue;
                }
                $due->transactions()->delete();
                $due->delete();
                $count++;
            }

            return $count;
        });
        $skipped = count($ids) - $deleted;

        $msg = "{$deleted} aidat kaydı silindi.";
        if ($skipped > 0) {
            $msg .= " {$skipped} ödenmiş/kısmen ödenmiş kayıt atlandı.";
        }

        return redirect()->back()->with('status', $msg);
    }

    public function createPayment(Request $request, CurrentApartment $currentApartment, Due $due)
    {
        if ($response = $this->authorizeDue($currentApartment, $due)) {
            return $response;
        }

        if (! $request->expectsJson()) {
            return redirect()->route('dues.show', $due);
        }

        $date = $request->validate(['payment_date' => ['nullable', 'date_format:Y-m-d']])['payment_date']
            ?? now('Europe/Istanbul')->toDateString();
        $tracked = app(DueCollectionGuard::class)->tracked($due);
        $quote = app(DueCollection::class)->quoteBreakdown($due, $date);
        return response()->json([
            'amount' => LateCompensationCalculator::money($quote['total']),
            'principal' => LateCompensationCalculator::money($quote['principal']),
            'compensation' => LateCompensationCalculator::money($quote['compensation']),
            'tracked' => $tracked,
        ]);
    }

    public function storePayment(Request $request, CurrentApartment $currentApartment, Due $due)
    {
        if ($response = $this->authorizeDue($currentApartment, $due)) {
            return $response;
        }

        $validated = $request->validate([
            'cash_box_id' => [
                'required',
                'integer',
                Rule::exists('cash_boxes', 'id')->where('apartment_id', $due->apartment_id)->where('is_active', true),
            ],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'full_payment' => ['sometimes', 'boolean'],
            'payment_date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        app(DueCollection::class)->collect(
            $due->apartment_id, $due->account_id, [$due->id], $validated, $validated['description'] ?? 'Aidat Tahsilatı',
        );

        return redirect()->back()->with('status', 'Aidat ödemesi kaydedildi.');
    }

    public function bulkPay(Request $request, CurrentApartment $currentApartment, Account $account)
    {
        $apartment = $this->resolveApartment($currentApartment);

        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        abort_unless($account->apartment_id === $apartment->id, 403);

        $validated = $request->validate([
            'due_ids'      => ['required', 'array', 'min:1'],
            'expected_amount' => ['nullable', 'numeric', 'min:0.01'],
            'due_ids.*'    => ['integer', Rule::exists('dues', 'id')->where('apartment_id', $apartment->id)],
            'cash_box_id'  => ['required', 'integer', Rule::exists('cash_boxes', 'id')->where('apartment_id', $apartment->id)->where('is_active', true)],
            'payment_date' => ['required', 'date'],
            'description'  => ['nullable', 'string', 'max:255'],
        ]);

        $count = app(DueCollection::class)->collect(
            $apartment->id, $account->id, $validated['due_ids'], $validated, ($validated['description'] ?? null) ?: 'Çoklu Aidat Tahsilatı',
        );

        return redirect()->route('accounts.show', $account)->with('status', $count . ' aidat tahsil edildi.');
    }

    private function authorizeDue(CurrentApartment $currentApartment, Due $due)
    {
        $apartment = $this->resolveApartment($currentApartment);

        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        if ($due->apartment_id !== $apartment->id) {
            abort(404);
        }
        if (! $this->isOwnerOf($apartment)) {
            abort_unless($due->account?->user_id === auth()->id() && ! $due->account->portalIsSuspended(), 403);

            return redirect()->route('residence.account', $due->account);
        }
    }

    private function selectableDueCategories(int $apartmentId, ?int $selectedId = null)
    {
        return app(\App\Support\DueCategorySelection::class)->options($apartmentId, $selectedId);
    }

    private function categoryRules(Request $request, int $apartmentId, ?Due $existing = null): array
    {
        $existingType = $existing?->due_type;
        if ($existingType instanceof DueType) {
            $existingType = $existingType->value;
        }
        return app(\App\Support\DueCategorySelection::class)->rules(
            $request->input('due_type'), $apartmentId, $existing?->category_id, $existingType,
        );
    }

    private function resolveDueCategoryId(int $apartmentId, string $dueType, ?int $submittedCategoryId): ?int
    {
        return app(\App\Support\DueCategorySelection::class)->resolve($apartmentId, $dueType, $submittedCategoryId);
    }

    private function resolveApartment(CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        if (! $apartment) {
            return redirect()->route('apartments.create');
        }

        return $apartment;
    }

    private function sourceAmount(int $apartmentId, array $validated, array $selectedExpenseIds): float
    {
        if ($validated['source_type'] === DueBatch::SOURCE_MANUAL) {
            return (float) $validated['source_amount'];
        }

        if ($validated['source_type'] === DueBatch::SOURCE_FIXED) {
            return (float) $validated['fixed_amount'];
        }

        if ($validated['source_type'] === DueBatch::SOURCE_INDIVIDUAL) {
            return (float) $validated['individual_amount'];
        }

        $start = \Carbon\Carbon::parse($validated['source_period'].'-01')->startOfMonth()->toDateString();
        $end = \Carbon\Carbon::parse(($validated['source_period_end'] ?? $validated['source_period']).'-01')->endOfMonth()->toDateString();
        $expenses = Expense::withoutOpening()->where('apartment_id', $apartmentId)
            ->whereDate('expense_date', '>=', $start)->whereDate('expense_date', '<=', $end);
        if (! empty($selectedExpenseIds)) {
            $expenses->whereIn('id', $selectedExpenseIds);
            if ((clone $expenses)->count() !== count(array_unique($selectedExpenseIds))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['selected_expense_ids' => 'Seçilen giderlerden bazıları bu apartmanda veya tarih aralığında değil. Giderleri yeniden getirin.']);
            }
        }
        return (float) $expenses->sum('amount');
    }

    private function createDue(DueBatch $batch, ?Unit $unit, Account $account, float $amount, array $validated): void
    {
        app(DueTargeting::class)->assertAccount($account, $batch->due_type, \Carbon\Carbon::parse($validated['period'].'-01'));
        $apartment = Apartment::query()->findOrFail($batch->apartment_id);
        $batchDueType = is_string($batch->due_type) ? $batch->due_type : $batch->due_type->value;
        $aidatCategory = $batchDueType === DueType::Aidat->value
            ? $this->aidatReconciliation->categoryFor($apartment)
            : null;

        if ($aidatCategory && (int) ($validated['category_id'] ?? 0) === (int) $aidatCategory->id) {
            if ($this->aidatReconciliation->hasExistingAidatDue($apartment, $account->id, $validated['period'])) {
                return;
            }
        }

        $due = Due::create([
            ...app(LateCompensationScope::class)->dueAttributes(
                $apartment, DueProductionSource::billing($validated['source_type'], $validated['distribution_type']),
                $validated['due_type'],
                $validated['category_id'],
            ),
            'apartment_id' => $batch->apartment_id,
            'due_batch_id' => $batch->id,
            'unit_id' => $unit?->id ?? $account->unit_id,
            'account_id' => $account->id,
            'due_type' => $batch->due_type,
            'category_id' => $validated['category_id'] ?? null,
            'amount' => $amount,
            'remaining_amount' => $amount,
            'due_date' => $validated['due_date'],
            'status' => 'unpaid',
            'description' => $validated['description'] ?? null,
            'created_at_manual' => $validated['created_at_manual'] ?? null,
        ]);

        AccountTransaction::create([
            'apartment_id' => $batch->apartment_id,
            'account_id' => $account->id,
            'transactionable_type' => Due::class,
            'transactionable_id' => $due->id,
            'type' => 'debit',
            'description' => $validated['description'] ?? $batch->due_type_label.' borçlandırması',
            'amount' => $amount,
            'transaction_date' => $validated['created_at_manual'] ?? $validated['due_date'],
        ]);
    }

    public function transfer(CurrentApartment $currentApartment, Due $due, Request $request)
    {
        if ($response = $this->authorizeDue($currentApartment, $due)) {
            return $response;
        }

        if ($due->is_opening) {
            return redirect()->route('accounts.edit', $due->account_id)->withFragment('opening-balance')
                ->with('error', 'Açılış borcu başka hesaba aktarılamaz. Açılış bakiyesini kendi hesabından yönetin.');
        }

        if (in_array($due->status, ['paid', 'partial'])) {
            return back()->with('error', 'Ödenmiş veya kısmen ödenmiş aidat devredilemez.');
        }

        if (! $due->unit_id) {
            return back()->with('error', 'Bu aidatın devri için bağlı ünite bilgisi bulunamadı.');
        }

        $validated = $request->validate([
            'target_account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')
                    ->where('apartment_id', $due->apartment_id)
                    ->where('unit_id', $due->unit_id)
                    ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
                    ->where('id', '!=', $due->account_id),
            ],
        ]);

        $targetAccount = Account::query()
            ->where('apartment_id', $due->apartment_id)
            ->where('id', $validated['target_account_id'])
            ->firstOrFail();

        app(DueTargeting::class)->assertAccount($targetAccount, $due->due_type,
            $due->record_date->copy()->startOfMonth());

        $apartment = Apartment::query()->findOrFail($due->apartment_id);
        // Aidat + Aidat tekillik kontrolü: devir hedef hesabında aynı dönemde Aidat borcu varsa engelle
        $dueDueType = is_string($due->due_type) ? $due->due_type : $due->due_type->value;
        $aidatCategory = $dueDueType === DueType::Aidat->value
            ? $this->aidatReconciliation->categoryFor($apartment)
            : null;
        if ($aidatCategory && $due->category_id === $aidatCategory->id) {
            if ($this->aidatReconciliation->hasExistingAidatDue($apartment, $targetAccount->id, $due->period, $due->id)) {
                return back()->with('error', 'Hedef hesap için bu dönemde zaten Aidat borcu bulunuyor. Devir yapılamaz.');
            }
        }

        $sourceAccount = $due->account;
        $fromAccountName = $sourceAccount->name;

        DB::transaction(function () use ($due, $targetAccount, $fromAccountName) {
            $guard = app(DueCollectionGuard::class);
            $sourceId = $due->account_id;
            foreach (collect([$sourceId, $targetAccount->id])->filter()->unique()->sort() as $accountId) {
                $guard->lockAccount($due->apartment_id, $accountId);
            }
            $locked = Due::whereKey($due->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['paid', 'partial']) || $locked->allocations()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['target_account_id' => 'Ödemesi veya ödeme tahsisi bulunan borç aktarılamaz.']);
            }
            app(DueTargeting::class)->assertAccount($targetAccount, $locked->due_type,
                $locked->record_date->copy()->startOfMonth());
            abort_unless($locked->account_id === $sourceId, 409);
            $replay = app(DueCollectionReplay::class);
            $date = now('Europe/Istanbul')->toDateString();
            $sourceReplays = $replay->applies($locked->apartment_id, $sourceId);
            $targetReplays = $replay->applies($locked->apartment_id, $targetAccount->id) || $sourceReplays;
            $locked->update([
                'account_id'  => $targetAccount->id,
                'unit_id'     => $targetAccount->unit_id,
                'description' => ($locked->description ? $locked->description . ' ' : '') . '[Devir: ' . $fromAccountName . ']',
            ] + ($targetReplays ? ['collection_account_since' => $date] : []));

            AccountTransaction::where('transactionable_type', Due::class)
                ->where('transactionable_id', $due->id)
                ->update(['account_id' => $targetAccount->id]);
            if ($sourceReplays) {
                $replay->run($locked->apartment_id, $sourceId, $date);
            }
            if ($targetReplays) {
                $replay->run($locked->apartment_id, $targetAccount->id, $date);
            }
        });

        return redirect()->route('accounts.show', $sourceAccount->id)
            ->with('status', 'Aidat "' . $targetAccount->name . '" hesabına devredildi.');
    }

    public function export(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        $request->validate([
            'due_type' => ['nullable', Rule::in([...DueType::values(), 'opening'])],
            'source' => ['nullable', Rule::in(['plan', 'assessment', 'batch', 'manual', 'import', 'opening'])],
            'plan' => ['nullable', 'regex:/^(aidat|assessment):[1-9][0-9]*$/'],
        ]);
        [$planType, $planId] = $request->query('plan') ? explode(':', $request->query('plan')) : [null, null];
        $sortBy        = in_array($request->query('sort_by'), ['created_at','unit_id','due_date','amount','status']) ? $request->query('sort_by') : 'created_at';
        $sortDirection = in_array($request->query('sort_direction'), ['asc','desc']) ? $request->query('sort_direction') : 'desc';
        $showImported  = $request->boolean('show_imported', false) || $request->query('source') === 'import';

        $dues = Due::query()
            ->with(['account', 'unit', 'category', 'batch.plan'])
            ->when($apartment, fn ($q) => $q->where('dues.apartment_id', $apartment->id))
            ->when($request->query('search'),       fn ($q) => $q->where(function ($s) use ($request) {
                $s->whereHas('account', fn ($a) => $a->where('name', 'like', '%'.$request->query('search').'%'))
                  ->orWhereHas('unit',  fn ($u) => $u->where('unit_no', 'like', '%'.$request->query('search').'%'))
                  ->orWhere('description', 'like', '%'.$request->query('search').'%');
            }))
            ->forListType($request->query('due_type'))
            ->when($planId, fn ($q) => $q->whereHas('batch', fn ($batch) => $batch->where($planType === 'aidat' ? 'due_plan_id' : 'assessment_plan_id', $planId)))
            ->when($request->query('period'),       fn ($q) => $q->forMonth($request->query('period')))
            ->when($request->query('status'),       fn ($q) => $this->applyStatusFilter($q, $request->query('status')))
            ->when($request->query('batch_id'),     fn ($q) => $q->where('due_batch_id', $request->query('batch_id')))
            ->when($request->query('unit_id'),      fn ($q) => $q->where('unit_id', $request->query('unit_id')))
            ->when($request->query('source') === 'plan',   fn ($q) => $q->whereHas('batch', fn ($b) => $b->whereNotNull('due_plan_id')))
            ->when($request->query('source') === 'batch',  fn ($q) => $q->whereHas('batch', fn ($b) => $b
                ->whereNull('due_plan_id')->whereNull('assessment_plan_id')
                ->where('source_type', '!=', DueBatch::SOURCE_INDIVIDUAL)))
            ->when($request->query('source') === 'opening', fn ($q) => $q->where('is_opening', true))
            ->when($request->query('source') === 'assessment', fn ($q) => $q->whereHas('batch', fn ($batch) => $batch->whereNotNull('assessment_plan_id')))
            ->when($request->query('source') === 'import', fn ($q) => $q->where('is_imported', true))
            ->when($request->query('source') === 'manual', fn ($q) => $q->withoutOpening()->where('is_imported', false)
                ->where(function ($manual) {
                    $manual->whereNull('due_batch_id')
                        ->orWhereHas('batch', fn ($batch) => $batch->where('source_type', DueBatch::SOURCE_INDIVIDUAL));
                }))
            ->when(! $showImported, fn ($q) => $q->where('is_imported', false));

        if ($sortBy === 'unit_id') {
            $dues->orderByRaw('unit_id IS NULL, unit_id '.$sortDirection);
        } elseif ($sortBy === 'created_at') {
            $dues->orderByRaw('DATE(COALESCE(created_at_manual, created_at)) '.$sortDirection)
                ->orderByRaw('unit_id IS NULL')
                ->orderByRaw('(SELECT CAST(units.unit_no AS UNSIGNED) FROM units WHERE units.id = dues.unit_id) ASC')
                ->orderBy('dues.id');
        } else {
            $dues->orderBy($sortBy, $sortDirection);
        }

        $dues = $dues->get();
        $balances = app(\App\Services\LateCompensationBalances::class)->forDues($apartment, $dues);
        $showCompensation = $balances->sum('remaining_compensation') > 0;

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('A1', 'Aidatlar');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', 'Oluşturulma Tarihi: '.now()->format('d.m.Y H:i'));
        $sheet->getStyle('A2')->getFont()->setBold(true);

        $headers = ['Daire', 'Hesap', 'Tip', 'Açıklama', 'Oluşturulma', 'Tutar (TL)', 'Kalan (TL)', 'Durum'];
        if ($showCompensation) {
            $headers = [...$headers, 'Gecikme Tazminatı (TL)', 'Toplam Ödenecek (TL)'];
        }
        $lastColumn = $showCompensation ? 'J' : 'H';
        foreach ($headers as $i => $h) {
            $sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1).'4', $h);
        }
        $sheet->getStyle('A4:'.$lastColumn.'4')->getFont()->setBold(true);
        $sheet->getStyle('A4:'.$lastColumn.'4')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE2E8F0');

        $statusMap = ['paid' => 'Ödendi', 'partial' => 'Kısmi', 'overdue' => 'Gecikti', 'pending' => 'Bekliyor'];
        $row = 5;
        foreach ($dues as $due) {
            $sheet->setCellValue('A'.$row, $due->unit ? str_pad($due->unit->unit_no, 2, '0', STR_PAD_LEFT) : '-');
            $sheet->setCellValue('B'.$row, $due->account?->name ?? '-');
            $sheet->setCellValue('C'.$row, $due->is_opening ? $due->due_type_label : ($due->category?->name ?? '-'));
            $sheet->setCellValue('D'.$row, $due->description ?? '-');
            $sheet->setCellValue('E'.$row, $due->created_at_manual
                ? \Carbon\Carbon::parse($due->created_at_manual)->format('d.m.Y')
                : $due->created_at->format('d.m.Y'));
            $sheet->setCellValue('F'.$row, $due->amount);
            $sheet->getStyle('F'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->setCellValue('G'.$row, $due->remaining_amount ?? $due->amount);
            $sheet->getStyle('G'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->setCellValue('H'.$row, $statusMap[$due->computed_status] ?? $due->computed_status);
            if ($showCompensation) {
                $entry = $balances[$due->id] ?? null;
                $sheet->setCellValue('I'.$row, ($entry['remaining_compensation'] ?? 0) / 100);
                $sheet->setCellValue('J'.$row, $entry ? $entry['total'] / 100 : (float) $due->remaining_amount);
            }
            $row++;
        }

        foreach (range('A', $lastColumn) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'aidatlar_'.now()->format('Ymd_Hi').'.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function applyStatusFilter($query, string $status)
    {
        return $query->where(function ($sub) use ($status) {
            switch ($status) {
                case 'open':
                    $sub->where('remaining_amount', '>', 0);
                    break;
                case 'paid':
                    $sub->where('remaining_amount', '<=', 0);
                    break;
                case 'partial':
                    $sub->where('remaining_amount', '>', 0)
                        ->whereColumn('remaining_amount', '<', 'amount');
                    break;
                case 'overdue':
                    $sub->where('remaining_amount', '>', 0)
                        ->whereColumn('remaining_amount', '>=', 'amount')
                        ->where('due_date', '<', now());
                    break;
                case 'unpaid':
                    $sub->where('remaining_amount', '>', 0)
                        ->whereColumn('remaining_amount', '>=', 'amount')
                        ->where(function ($s) {
                            $s->whereNull('due_date')->orWhere('due_date', '>=', now());
                        });
                    break;
                default:
                    $sub->where('status', $status);
                    break;
            }
        });
    }
}
