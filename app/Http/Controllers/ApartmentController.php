<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Apartment;
use App\Models\ApartmentDataOperation;
use App\Models\Category;
use App\Models\QuoteRequest;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\Unit;
use App\Services\LateCompensationEnrollment;
use App\Support\ApartmentCommercial;
use App\Support\ApartmentManagementHistory;
use App\Support\ApartmentReset\ApartmentReset;
use App\Support\ApartmentReset\ResetPolicy;
use App\Support\BulkImportGuard;
use App\Support\CurrentApartment;
use App\Support\LateCompensationScope;
use App\Support\LateCompensationSettings;
use App\Support\SubscriptionCheckout;
use App\Support\UserApartmentQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApartmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $currentApartment = session('current_apartment_id')
            ? Apartment::with(['units', 'accounts.unit', 'managerUnit', 'managers'])->findOrFail(session('current_apartment_id'))
            : null;

        if (! $currentApartment) {
            return redirect()->route('subscriber.dashboard');
        }

        $isOwner = $this->isOwnerOf($currentApartment);

        $serviceHistory = collect();
        if ($isOwner) {
            $serviceHistory = SubscriptionItem::query()
                ->where('apartment_id', $currentApartment->id)
                ->with('subscription.user')
                ->get()
                ->sortByDesc(fn (SubscriptionItem $item) => $item->subscription?->started_at?->timestamp ?? $item->id);
        }

        return view('apartments.show', [
            'apartment' => $currentApartment,
            'isOwner' => $isOwner,
            ...$this->headerData($currentApartment, $isOwner),
            'serviceHistory' => $serviceHistory,
            'canManageLateCompensation' => $this->canManageLateCompensation($currentApartment),
        ]);
    }

    public function lateCompensation(CurrentApartment $selection)
    {
        $currentApartment = $selection->getFor(auth()->user());
        if (! $currentApartment) {
            return redirect()->route('subscriber.dashboard');
        }

        abort_unless($this->canManageLateCompensation($currentApartment), 403);

        $lateCompensationPolicies = $currentApartment->lateCompensationPolicies()->latest('effective_from')->get();

        $pending = session('late_compensation_enrollment');
        $lateCompensationPreview = ($pending['apartment'] ?? null) === $currentApartment->id
            && ($pending['user'] ?? null) === auth()->id() ? $pending['preview'] : null;
        $lateCompensationEnrollments = DB::table('late_compensation_enrollments')
            ->where('apartment_id', $currentApartment->id)->latest('id')->get();
        $enrollment = app(LateCompensationEnrollment::class);
        $initialBoundary = $enrollment->firstActivation($currentApartment)
            ? $enrollment->initialBoundary($currentApartment)['earliest'] : null;

        $isOwner = $this->isOwnerOf($currentApartment);

        return view('apartments.late-compensation', [
            'apartment' => $currentApartment,
            'isOwner' => $isOwner,
            ...$this->headerData($currentApartment, $isOwner),
            'canManageLateCompensation' => true,
            'lateCompensationPolicies' => $lateCompensationPolicies,
            'lateCompensationPreview' => $lateCompensationPreview,
            'lateCompensationPreviewToken' => $lateCompensationPreview !== null ? ($pending['token'] ?? null) : null,
            'lateCompensationInitialBoundary' => $initialBoundary,
            'lateCompensationInitialPolicyFloor' => $initialBoundary === null ? null : $enrollment->initialPolicyFloor($currentApartment),
            'lateCompensationEnrollments' => $lateCompensationEnrollments,
            'lateCompensationPolicySwitches' => DB::table('late_compensation_policy_switches')
                ->where('apartment_id', $currentApartment->id)->latest('id')->get(),
            'lateCompensationEnrollmentItems' => $lateCompensationEnrollments->isEmpty() ? collect() : DB::table('late_compensation_enrollment_items')
                ->whereIn('enrollment_id', $lateCompensationEnrollments->pluck('id'))->orderBy('due_id')->get()->groupBy('enrollment_id'),
        ]);
    }

    public function dataAndSetup(CurrentApartment $selection, BulkImportGuard $guard)
    {
        $apartment = $selection->getFor(auth()->user());
        if (! $apartment) {
            return redirect()->route('subscriber.dashboard');
        }

        abort_unless($this->isOwnerOf($apartment), 403);

        return view('apartments.data-and-setup', [
            'apartment' => $apartment,
            'isOwner' => true,
            ...$this->headerData($apartment, true),
            'canManageLateCompensation' => $this->canManageLateCompensation($apartment),
            'hasImported' => AccountTransaction::where('apartment_id', $apartment->id)->where('is_imported', true)->exists(),
            'importBlockReasons' => $guard->findings($apartment),
            'importDeleteReason' => $guard->deleteReason($apartment),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(UserApartmentQuota $quota)
    {
        return view('apartments.create', [
            'quotaBlocked' => ! $quota->canCreate(auth()->user()),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, CurrentApartment $currentApartment)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string'],
            'province' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'unit_count' => ['required', 'integer', 'min:1', 'max:500'],
            'account_opening_date' => ['required', 'date'],
        ]);

        if (! app(UserApartmentQuota::class)->canCreate($request->user())) {
            return back()->withErrors(['name' => UserApartmentQuota::LIMIT_MESSAGE])->withInput();
        }

        $user = auth()->user();
        $decision = app(ApartmentCommercial::class)->assess((int) $validated['unit_count']);

        if ($decision['quote']) {
            QuoteRequest::record($user, $validated['name'], (int) $validated['unit_count']);

            return redirect()->route('subscriber.dashboard')->with('status', ApartmentCommercial::QUOTE_MESSAGE);
        }

        $acquisition = app(\App\Support\PortfolioAcquisition::class);
        $preview = $acquisition->preview($user, $validated);
        if (! $acquisition->creationAlreadyCovered($preview) && ($response = $acquisition->response($request, $preview, $validated))) return $response;

        $apartment = DB::transaction(function () use ($validated, $user, $decision, $request, $acquisition) {
            app(UserApartmentQuota::class)->assertCanCreate($user);
            $preview = $acquisition->preview($user, $validated);
            if (! $acquisition->creationAlreadyCovered($preview)) $acquisition->assertConfirmed($request, $preview);

            $apartment = Apartment::create([
                'user_id' => $user->id,
                'name' => $validated['name'],
                'address' => $validated['address'] ?? null,
                'province' => $validated['province'] ?? null,
                'district' => $validated['district'] ?? null,
                'unit_count' => $validated['unit_count'],
                'account_opening_date' => $validated['account_opening_date'],
                'billing_plan' => $decision['plan'],
            ]);

            $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
            app(ApartmentManagementHistory::class)->startInitial($apartment, $user);
            app(SubscriptionCheckout::class)->openFree($user, $apartment);
            $acquisition->apply($user, $apartment, $preview);
            Category::createDefaultsFor($apartment->id);

            for ($i = 1; $i <= $validated['unit_count']; $i++) {
                $unitNo = str_pad((string) $i, 2, '0', STR_PAD_LEFT);

                $unit = Unit::create([
                    'apartment_id' => $apartment->id,
                    'unit_no' => $unitNo,
                ]);

                $ownerAccount = Account::create([
                    'apartment_id' => $apartment->id,
                    'unit_id' => $unit->id,
                    'type' => Account::TYPE_OWNER,
                    'name' => $unitNo.'. Daire Kat Maliki',
                    'account_opening_date' => $validated['account_opening_date'],
                ]);

                $unit->update([
                    'owner_account_id' => $ownerAccount->id,
                    'occupant_account_id' => $ownerAccount->id,
                ]);
            }

            return $apartment;
        });

        $currentApartment->setFor($user, $apartment->id);
        $request->session()->forget('open_apartment_requested');

        return redirect()->route('apartments.wizard.manager', $apartment)
            ->with('status', 'Apartman oluşturuldu.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $apartment = Apartment::query()
            ->with(['units', 'accounts.unit', 'managerUnit', 'managers'])
            ->when(! auth()->user()->isAdmin(), function ($query) {
                $query->whereHas('members', function ($query) {
                    $query->whereKey(auth()->id());
                });
            })
            ->findOrFail($id);

        $isOwner = $this->isOwnerOf($apartment);

        $serviceHistory = collect();
        if ($isOwner) {
            $serviceHistory = SubscriptionItem::query()
                ->where('apartment_id', $apartment->id)
                ->with('subscription.user')
                ->get()
                ->sortByDesc(fn (SubscriptionItem $item) => $item->subscription?->started_at?->timestamp ?? $item->id);
        }

        return view('apartments.show', [
            'apartment' => $apartment,
            'isOwner' => $isOwner,
            ...$this->headerData($apartment, $isOwner),
            'serviceHistory' => $serviceHistory,
            'canManageLateCompensation' => $this->canManageLateCompensation($apartment),
        ]);
    }

    private function headerData(Apartment $apartment, bool $isOwner): array
    {
        $apartment->loadMissing(['accounts.unit', 'managerUnit', 'managers']);

        return [
            'subscriptionNumber' => $isOwner ? $this->subscriptionNumber($apartment) : null,
            'management' => $this->management($apartment),
        ];
    }

    private function subscriptionNumber(Apartment $apartment): ?string
    {
        return $apartment->subscriptions()
            ->orderByRaw('case when status = ? then 0 else 1 end', [Subscription::STATUS_ACTIVE])
            ->orderByDesc('id')
            ->value('subscription_no');
    }

    private function management(Apartment $apartment): array
    {
        $residentsByUser = $apartment->accounts
            ->whereNotNull('user_id')
            ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
            ->groupBy('user_id');

        return $apartment->managers->map(function ($manager) use ($apartment, $residentsByUser) {
            $linkedAccounts = $residentsByUser->get($manager->id, collect());
            $activeAccounts = $linkedAccounts->filter(fn (Account $account) => $account->unit && ! $account->residenceHasEnded());
            $account = $activeAccounts->firstWhere('unit_id', $apartment->manager_unit_id)
                ?? ($activeAccounts->pluck('unit_id')->unique()->count() === 1 ? $activeAccounts->first() : null);
            $legacyUnit = $linkedAccounts->isEmpty() && (int) $apartment->user_id === $manager->id
                ? $apartment->managerUnit : null;

            return [
                'name' => $manager->name,
                'unitNo' => $account?->unit->unit_no ?? $legacyUnit?->unit_no,
                'role' => $account?->type_label,
            ];
        })->all();
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $apartment = Apartment::query()
            ->when(! auth()->user()->isAdmin(), function ($query) {
                $query->whereHas('members', function ($query) {
                    $query->whereKey(auth()->id());
                });
            })
            ->findOrFail($id);

        if (request()->routeIs('subscriber.apartments.edit')) {
            return redirect()->route('subscriber.apartments.show', ['apartment' => $apartment, 'edit' => 1]);
        }

        $apartment->load(['user', 'managerUnit']);

        return view('apartments.edit', compact('apartment'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $apartment = Apartment::query()
            ->when(! auth()->user()->isAdmin(), function ($query) {
                $query->whereHas('members', function ($query) {
                    $query->whereKey(auth()->id());
                });
            })
            ->findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string'],
            'province' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
        ]);

        $details = [
            'name' => $validated['name'],
            'address' => $validated['address'],
            'province' => $validated['province'] ?: null,
            'district' => $validated['district'] ?: null,
        ];

        $apartment->update($details);

        $redirectRoute = auth()->user()->isSubscriber() ? 'subscriber.apartments.show' : 'apartments.show';

        return redirect()->route($redirectRoute, $apartment)->with('status', 'Apartman bilgileri güncellendi.');
    }

    public function updateLateCompensation(Request $request, Apartment $apartment)
    {
        abort_unless((int) $request->session()->get(CurrentApartment::SESSION_KEY) === $apartment->id, 404);
        abort_unless($this->canManageLateCompensation($apartment), 403);

        $policyInput = $request->validate([
            'late_compensation' => ['required', 'array:is_active,monthly_rate,starts_on,effective_from,include_open'],
            'late_compensation.is_active' => ['required', 'boolean'],
            'late_compensation.monthly_rate' => ['nullable', 'numeric', 'decimal:0,6', 'min:0', 'max:9999.999999'],
            'late_compensation.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'late_compensation.effective_from' => ['nullable', 'date_format:Y-m-d'],
            'late_compensation.include_open' => ['sometimes', 'boolean'],
        ])['late_compensation'];
        $form = $request->validate([
            'late_compensation_preview_confirmation' => ['nullable', 'string', 'size:64'],
            'late_compensation_action' => ['nullable', 'in:activate,rate,deactivate,enroll'],
        ]);
        $confirmation = $form['late_compensation_preview_confirmation'] ?? null;
        $action = $form['late_compensation_action'] ?? null;
        if ($action !== null) {
            $policyInput['is_active'] = $action !== 'deactivate';
            $policyInput['include_open'] = $action === 'enroll' || ($action === 'activate' && ! empty($policyInput['include_open']));
        }

        $include = ! empty($policyInput['include_open']);
        $enrollment = app(LateCompensationEnrollment::class);
        $refresh = $request->input('preview_late_compensation') === 'refresh';
        if ($refresh) {
            $field = $enrollment->firstActivation($apartment) || $apartment->late_compensation_starts_on === null ? 'starts_on' : 'effective_from';
            $policyInput[$field] = $request->validate(['preview_date' => ['required', 'date_format:Y-m-d']])['preview_date'];
        }
        if ($request->boolean('preview_late_compensation') || $refresh) {
            if (! $include) {
                throw ValidationException::withMessages([
                    'late_compensation.include_open' => 'Önizleme için mevcut açık borçları kapsama alma seçeneğini işaretleyin.',
                ]);
            }
            $preview = $enrollment->preview($apartment, $policyInput);
            $request->session()->put('late_compensation_enrollment', [
                'apartment' => $apartment->id, 'user' => auth()->id(), 'preview' => $preview,
                'token' => Str::random(64),
            ]);

            return redirect()->route('apartments.late-compensation')->with('show_late_compensation_preview', true)->withInput();
        }

        DB::transaction(function () use ($apartment, $policyInput, $include, $enrollment, $request, $confirmation, $action) {
            $locked = Apartment::query()->lockForUpdate()->findOrFail($apartment->id);
            if ($include || ! empty($policyInput['is_active'])) {
                $locked->accounts()->withTrashed()->orderBy('id')->lockForUpdate()->get(['id']);
            }
            $firstActivation = ! empty($policyInput['is_active']) && $enrollment->firstActivation($locked);
            $initial = $firstActivation && $include ? $enrollment->initialBoundary($locked) : null;
            $initialStart = $firstActivation
                ? $enrollment->initialStart($policyInput, $initial['earliest'] ?? $enrollment->initialPolicyFloor($locked))
                : null;
            if (in_array($action, ['rate', 'deactivate', 'enroll'], true)) {
                $current = $locked->lateCompensationPolicies()->whereDate('effective_from', '<=', now('Europe/Istanbul')->toDateString())
                    ->latest('effective_from')->first();
                if (! $current?->is_active) {
                    $field = $action === 'enroll' ? 'include_open' : 'effective_from';
                    throw ValidationException::withMessages([
                        'late_compensation.'.$field => 'Bu işlem için Gecikme Tazminatı aktif olmalıdır.',
                    ]);
                }
                if ($action === 'deactivate') {
                    $policyInput['monthly_rate'] = $current->monthly_rate;
                }
                if ($action === 'rate' && (empty($policyInput['effective_from']) ||
                    ! $locked->lateCompensationPolicies()->whereDate('effective_from', '<=', $policyInput['effective_from'])
                        ->latest('effective_from')->value('is_active'))) {
                    throw ValidationException::withMessages([
                        'late_compensation.effective_from' => 'Oran değişikliği için politikanın aktif olduğu bir geçerlilik tarihi seçin.',
                    ]);
                }
            }
            $preview = null;
            if ($include) {
                $pending = $request->session()->get('late_compensation_enrollment');
                $preview = $enrollment->preview($locked, $policyInput, $initial);
                if (($pending['apartment'] ?? null) !== $locked->id || ($pending['user'] ?? null) !== auth()->id()
                    || ($pending['preview'] ?? null) !== $preview) {
                    throw ValidationException::withMessages([
                        'late_compensation.include_open' => 'Kapsama alınacak açık borçları yeniden önizleyin.',
                    ]);
                }
                if ($confirmation === null || ! hash_equals($pending['token'] ?? '', $confirmation)) {
                    throw ValidationException::withMessages([
                        'late_compensation.include_open' => 'Açık borçları kapsama almak için önizlemede Bu tarihi kullan düğmesine basın.',
                    ]);
                }
                if ($initial !== null) {
                    $enrollment->protectInitialHistory($locked, $preview);
                }
            }
            if ($action !== 'enroll') {
                app(LateCompensationSettings::class)->save($locked, $policyInput, auth()->id(), $initialStart);
            }
            if ($preview !== null) {
                if (! $locked->lateCompensationPolicies()->whereDate('effective_from', '<=', $preview['start'])
                    ->latest('effective_from')->value('is_active')) {
                    throw ValidationException::withMessages([
                        'late_compensation.include_open' => 'Kapsama alma tarihinde gecikme tazminatı politikası aktif olmalıdır.',
                    ]);
                }
                $enrollment->enroll($locked, $preview, auth()->id(), $initial !== null);
            }
        });
        $request->session()->forget('late_compensation_enrollment');

        return redirect()->route('apartments.late-compensation')->with('status', 'Gecikme Tazminatı ayarları güncellendi.');
    }

    public function cancelLateCompensationEnrollment(Request $request, Apartment $apartment, int $enrollment)
    {
        abort_unless((int) $request->session()->get(CurrentApartment::SESSION_KEY) === $apartment->id, 404);
        abort_unless($this->canManageLateCompensation($apartment), 403);
        app(LateCompensationEnrollment::class)->cancel($apartment, $enrollment, $request->user()->id);
        $request->session()->forget('late_compensation_enrollment');

        return redirect()->route('apartments.late-compensation')->with('status', 'Açık borçları kapsama alma işlemi iptal edildi.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $apartment = Apartment::findOrFail($id);
        $apartment->delete();

        return redirect()->route('apartments.index')->with('status', 'Apartman silindi.');
    }

    /**
     * Aidat, gider, tahsilat ve kasa hareketini siler. Apartman ve abonelik durur.
     */
    public function destroyAll(Request $request, string $id, ApartmentReset $reset)
    {
        $apartment = $this->managedApartment($id);
        abort_unless($this->isOwnerOf($apartment), 403);

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'confirmation' => ['required', 'string', 'in:tüm verilerin silinmesini kabul ediyorum'],
            'skip_archive_check' => ['accepted'],
        ], [
            'confirmation.in' => 'Onay metni hatalı. Lütfen "tüm verilerin silinmesini kabul ediyorum" yazın.',
            'skip_archive_check.accepted' => 'Silmek için yedekleme altyapısı kontrolünü atlamayı onaylayın.',
        ]);

        $operation = $reset->wipe($request->user(), $apartment, true);

        if ($operation->result === ApartmentDataOperation::RESULT_ARCHIVE_FAILED) {
            return back()->withErrors([
                'confirmation' => 'Silme başlatılmadı. Yedekleme altyapısı henüz hazır değil.',
            ]);
        }

        return redirect()->route('apartments.data-and-setup')->with('status', 'İşlem verileri silindi. Apartman, daire sayısı, hesaplar ve abonelik duruyor. Silinen verilerin yedeği alınmadı.');
    }

    public function renewForm(string $id)
    {
        $apartment = $this->managedApartment($id);
        abort_unless($this->isOwnerOf($apartment), 403);

        return view('apartments.renew-setup', compact('apartment'));
    }

    /**
     * Daire sayısı kuralına göre aynı apartmanda kurulumu yeniler veya ayrı ücretsiz apartman açar.
     */
    public function renewSetup(Request $request, string $id, ApartmentReset $reset)
    {
        $apartment = $this->managedApartment($id);
        abort_unless($this->isOwnerOf($apartment), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string'],
            'province' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'account_opening_date' => ['required', 'date'],
            'current_password' => ['required', 'current_password'],
            'unit_count' => ['required', 'integer', 'min:1', 'max:500'],
            'confirmation' => ['required', 'string', 'in:kurulumun yenilenmesini kabul ediyorum'],
            'accept_new_free_apartment' => ['nullable', 'boolean'],
        ], [
            'confirmation.in' => 'Onay metni hatalı. Lütfen "kurulumun yenilenmesini kabul ediyorum" yazın.',
        ]);

        $unitCount = (int) $validated['unit_count'];
        $profile = [
            'name' => $validated['name'],
            'address' => $validated['address'],
            'province' => $validated['province'] ?? null,
            'district' => $validated['district'] ?? null,
            'account_opening_date' => $validated['account_opening_date'],
        ];
        $decision = $reset->policy()->decide($apartment, $unitCount);

        if ($decision['decision'] === ResetPolicy::QUOTE) {
            QuoteRequest::record($request->user(), $validated['name'], $unitCount);
            $reset->renew($request->user(), $apartment, $unitCount, $decision, $request);

            return back()->with('status', ApartmentCommercial::QUOTE_MESSAGE)->withInput();
        }

        if ($decision['decision'] === ResetPolicy::BLOCKED_DECREASE) {
            $reset->renew($request->user(), $apartment, $unitCount, $decision, $request);

            $message = $decision['active']
                ? 'Ücretli dönem devam ederken daire sayısı, satın alınan sayıdan aşağı indirilemez.'
                : 'Daire sayısı, son ücretli bandın altına indirilemez.';

            return back()->withErrors([
                'unit_count' => $message,
            ])->withInput();
        }

        if ($decision['decision'] === ResetPolicy::NEW_FREE_APARTMENT && ! $request->boolean('accept_new_free_apartment')) {
            ApartmentDataOperation::query()->create([
                ...ApartmentDataOperation::context($request->user(), $apartment),
                'action' => ApartmentDataOperation::ACTION_NEW_APARTMENT,
                'result' => ApartmentDataOperation::RESULT_AWAITING,
                'archive_status' => ApartmentDataOperation::ARCHIVE_SKIPPED,
                'requested_unit_count' => $unitCount,
                'scope' => 'Yeni ücretsiz apartman onayı bekleniyor',
            ]);

            return back()->withErrors([
                'accept_new_free_apartment' => ResetPolicy::NEW_APARTMENT_WARNING,
            ])->withInput();
        }

        if ($decision['decision'] === ResetPolicy::SAME_APARTMENT && ! $request->boolean('skip_archive_check')) {
            return back()->withErrors([
                'skip_archive_check' => 'Silmek için yedekleme altyapısı kontrolünü atlamayı onaylayın.',
            ])->withInput();
        }

        $outcome = $reset->renew($request->user(), $apartment, $unitCount, $decision, $request, $request->boolean('skip_archive_check'), $profile);

        if ($outcome instanceof ApartmentDataOperation && $outcome->result === ApartmentDataOperation::RESULT_ARCHIVE_FAILED) {
            return back()->withErrors([
                'confirmation' => 'Silme başlatılmadı. Yedekleme altyapısı henüz hazır değil.',
            ])->withInput();
        }

        if ($outcome instanceof Apartment) {
            app(CurrentApartment::class)->setFor($request->user(), $outcome->id);

            return redirect()->route('apartments.wizard.cash-box', $outcome)
                ->with('status', 'Yeni ücretsiz apartman açıldı. Eski apartman pasife alındı. Ücretli kullanım hakkı eski apartmanda duruyor.');
        }

        return redirect()->route('apartments.wizard.cash-box', $apartment)
            ->with('status', 'Kurulum yenilendi. Abonelik bu apartmanda duruyor. Silinen verilerin yedeği alınmadı.');
    }

    private function canManageLateCompensation(Apartment $apartment): bool
    {
        return app(LateCompensationScope::class)->previewEnabled()
            && (auth()->user()->isAdmin() || $apartment->managers()->whereKey(auth()->id())->exists());
    }

    private function managedApartment(string $id): Apartment
    {
        return Apartment::query()
            ->when(! auth()->user()->isAdmin(), function ($query) {
                $query->whereHas('members', function ($query) {
                    $query->whereKey(auth()->id());
                });
            })
            ->findOrFail($id);
    }
}
