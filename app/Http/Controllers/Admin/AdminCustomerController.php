<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Apartment;
use App\Models\ApartmentDataOperation;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\User;
use App\Models\UserQuotaOverride;
use App\Models\UserSubscription;
use App\Support\UserApartmentQuota;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AdminCustomerController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $filter = $request->query('filtre', 'muhataplar');
        if (! in_array($filter, ['muhataplar', 'uyeler', 'tumu'], true)) {
            $filter = 'muhataplar';
        }

        $customers = User::query()->tap([\App\Support\AdminTestData::class, 'apply'])
            ->whereNotIn('role', User::adminRoles())
            ->with('quotaOverride')
            ->withCount([
                'apartments as apartment_count' => function ($query) {
                    $query->where('apartment_user.is_active', true);
                },
                'apartments as managed_apartment_count' => function ($query) {
                    $query->where('apartments.is_active', true)
                        ->where('apartment_user.role', 'owner')
                        ->where('apartment_user.is_active', true);
                },
                'subscriptions as pending_order_count' => function ($query) {
                    $query->commercial()->where('status', UserSubscription::STATUS_PENDING);
                },
            ])
            ->withExists([
                'apartments as manages_building' => function ($query) {
                    $query->where('apartments.is_active', true)
                        ->where('apartment_user.role', 'owner')
                        ->where('apartment_user.is_active', true);
                },
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->tap(fn ($query) => $this->applyCustomerFilter($query, $filter))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $quota = app(UserApartmentQuota::class);
        foreach ($customers as $customer) {
            $customer->setAttribute('effective_management_limit', $quota->definedLimit($customer));
        }

        return view('admin.customers.index', compact('customers', 'search', 'filter'));
    }

    public function create()
    {
        return view('admin.customers.create');
    }

    public function store(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:100', 'regex:/^[\x00-\x7F]+$/', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'regex:/^[1-9][0-9]{9}$/D'],
            'address' => ['required', 'string', 'max:400'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'max_apartments' => ['required', 'integer', 'min:1', 'max:1000'],
            'is_test_customer' => ['sometimes', 'boolean'],
        ], [
            'password.confirmed' => 'Girdiğiniz parolalar eşleşmiyor. Lütfen her iki alana da aynı parolayı girin.',
            'phone.regex' => 'Telefonu başında 0 olmadan 10 hane girin. Örnek: 5551234567.',
            'email.unique' => 'Bu e-posta adresiyle kayıtlı bir hesap var. Mevcut müşteri kaydını kullanın.',
        ]);

        $customer = DB::transaction(function () use ($validated) {
            $customer = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'],
                'password' => $validated['password'],
                'role' => User::ROLE_MANAGER,
                'activated_at' => now(),
            ]);
            $customer->is_test_customer = (bool) ($validated['is_test_customer'] ?? false);
            $customer->save();
            $customer->quotaOverride()->create(['max_apartments' => (int) $validated['max_apartments']]);

            return $customer;
        });

        return redirect()->route('admin.customers.show', $customer)->with('status', 'Müşteri oluşturuldu. Hesap giriş yapmaya hazır.');
    }

    public function update(Request $request, User $customer)
    {
        $this->ensureCustomer($customer);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:100', 'regex:/^[\x00-\x7F]+$/', Rule::unique('users', 'email')->ignore($customer->id)],
            'phone' => ['required', 'string', 'regex:/^[1-9][0-9]{9}$/D'],
            'address' => ['required', 'string', 'max:400'],
        ]);

        $customer->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?: null,
            'address' => $validated['address'],
        ]);

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('status', 'Müşteri bilgileri güncellendi.');
    }

    public function updateTestStatus(Request $request, User $customer)
    {
        $this->ensureCustomer($customer);
        $validated = $request->validate(['is_test_customer' => ['required', 'boolean']]);
        $customer->is_test_customer = (bool) $validated['is_test_customer'];
        $customer->save();

        return redirect()->route('admin.customers.show', $customer)->with('status', 'Müşterinin test durumu güncellendi.');
    }

    public function updateQuota(Request $request, User $customer)
    {
        $this->ensureCustomer($customer);

        $validated = $request->validate([
            'max_apartments' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        DB::transaction(function () use ($customer, $validated) {
            $customer = User::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $this->ensureCustomer($customer);

            if ($validated['max_apartments'] === null || $validated['max_apartments'] === '') {
                $customer->quotaOverride()->delete();

                return;
            }

            UserQuotaOverride::query()->updateOrCreate(
                ['user_id' => $customer->id],
                ['max_apartments' => (int) $validated['max_apartments']],
            );
            $customer->update(['role' => User::ROLE_MANAGER]);
        });

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('status', 'Apartman oluşturma limiti güncellendi.');
    }

    public function updatePaymentSettings(Request $request, User $customer)
    {
        $this->ensureCustomer($customer);
        $validated = $request->validate([
            'card_payment_allowed' => ['sometimes', 'required', 'boolean'],
            'bank_transfer_allowed' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($customer, $validated) {
            $customer = User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $customer->bank_transfer_allowed = (bool) $validated['bank_transfer_allowed'];
            if (array_key_exists('card_payment_allowed', $validated)) {
                $customer->card_payment_allowed = (bool) $validated['card_payment_allowed'];
            }
            $customer->save();
        });

        return redirect()->route('admin.customers.show', $customer)->with('status', 'Ödeme yöntemi izni güncellendi.');
    }

    public function updatePassword(Request $request, User $customer)
    {
        $this->ensureCustomer($customer);

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $customer->update([
            'password' => $validated['password'],
        ]);

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('status', 'Parola güncellendi.');
    }

    public function deactivate(User $customer)
    {
        $this->ensureCustomer($customer);

        $customer->update(['deactivated_at' => now()]);

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('status', 'Müşteri pasife alındı.');
    }

    public function activate(User $customer)
    {
        $this->ensureCustomer($customer);

        $customer->update(['deactivated_at' => null]);

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('status', 'Müşteri tekrar aktifleştirildi.');
    }

    public function destroy(Request $request, User $customer)
    {
        $this->ensureCustomer($customer);

        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $name = $customer->name;

        DB::transaction(function () use ($customer, $request) {
            $customer = User::query()->lockForUpdate()->findOrFail($customer->id);
            if ($reason = $this->customerDeletionBlockReason($customer)) {
                throw ValidationException::withMessages(['customer_deletion' => $reason]);
            }

            if ($this->memberDeletionNeedsConfirmation($customer)) {
                $request->validate(['confirm_member_deletion' => ['accepted']], [
                    'confirm_member_deletion.accepted' => 'Kullanıcının tüm apartman erişimlerinin ve hesap bağlantılarının kaldırılacağını onaylayın.',
                ]);
            }
            $customer->accounts()->withTrashed()->update([
                'user_id' => null, 'portal_suspended_until' => null, 'portal_suspension_reason' => null,
            ]);
            DB::table('sessions')->where('user_id', $customer->id)->delete();
            $customer->delete();
        });

        return redirect()
            ->route('admin.customers.index')
            ->with('status', $name.' kullanıcısı silindi.');
    }

    public function destroyApartment(Request $request, User $customer, Apartment $apartment)
    {
        $this->ensureCustomer($customer);

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'purge_apartment_id' => ['nullable', 'integer'],
        ]);

        $isMember = $apartment->members()
            ->whereKey($customer->id)
            ->where('apartment_user.is_active', true)
            ->exists();

        if (! $isMember || $apartment->is_active) {
            throw ValidationException::withMessages([
                'apartment' => 'Yalnızca bu müşteriye bağlı pasif apartman silinebilir.',
            ]);
        }

        DB::transaction(function () use ($customer, $apartment) {
            $this->endSubscriptions($apartment, $customer->id);
            $apartment->forceDelete();
        });

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('status', 'Pasif apartman ve işletme kayıtları silindi. Sipariş ve ödemeler duruyor.');
    }

    public function show(User $customer)
    {
        $this->ensureCustomer($customer);

        $customer->load([
            'quotaOverride',
            'apartments' => function ($query) {
                $query->where('apartment_user.is_active', true)
                    ->orderBy('apartments.name');
            },
        ]);

        $activeApartmentCount = app(UserApartmentQuota::class)->currentCount($customer);
        $apartmentLimit = app(UserApartmentQuota::class)->definedLimit($customer);
        $deletionBlockReason = $this->customerDeletionBlockReason($customer);
        $memberDeletionNeedsConfirmation = $this->memberDeletionNeedsConfirmation($customer);
        $isManagementCustomer = User::query()->whereKey($customer->id)
            ->where(fn (Builder $query) => $this->constrainManagementCustomers($query))
            ->exists();

        if (! $isManagementCustomer) {
            $portalAccounts = $customer->accounts()
                ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
                ->with(['apartment:id,name', 'unit:id,unit_no'])
                ->orderBy('name')
                ->get();

            return view('admin.customers.show', compact(
                'customer', 'isManagementCustomer', 'portalAccounts', 'activeApartmentCount', 'apartmentLimit',
                'deletionBlockReason', 'memberDeletionNeedsConfirmation',
            ));
        }

        $managementPeriods = $customer->managementPeriods()->with('apartment')
            ->orderByDesc('started_at')->orderByDesc('id')->get();
        $managementByApartment = $managementPeriods->groupBy('original_apartment_id');

        $subscriptions = $this->subscriptionsFor($customer)
            ->with([
                'apartment' => fn ($query) => $query->withTrashed(),
                'items.subscription',
            ])
            ->orderBy('subscription_no')
            ->orderBy('id')
            ->get()
            ->unique('id')
            ->values();

        $memberships = $customer->apartments->keyBy('id');
        $makeRow = function (?Apartment $apartment, ?Subscription $record) use ($memberships, $managementByApartment): array {
            $membership = $apartment ? $memberships->get($apartment->id) : null;

            return [
                'apartment' => $apartment,
                'subscription' => $record,
                'name' => $apartment?->name ?: $record?->displayApartmentName() ?: '—',
                'role' => $membership?->pivot->role,
                'management_history' => $managementByApartment->get($apartment?->id ?? $record?->apartment_id, collect()),
                'period' => $record?->displayItem(),
                'can_delete' => $membership && ! $apartment->is_active && ! $apartment->trashed(),
            ];
        };
        $apartmentSubscriptions = $subscriptions->map(fn (Subscription $record) => $makeRow(
            $memberships->get($record->apartment_id) ?? $record->apartment,
            $record,
        ));
        foreach ($customer->apartments as $apartment) {
            if (! $subscriptions->contains('apartment_id', $apartment->id)) {
                $apartmentSubscriptions->push($makeRow($apartment, null));
            }
        }
        foreach ($managementByApartment as $apartmentId => $periods) {
            if (! $apartmentSubscriptions->contains(fn ($row) => (int) $row['apartment']?->id === (int) $apartmentId)) {
                $latest = $periods->first();
                $row = $makeRow($latest->apartment, null);
                $row['name'] = $latest->apartment?->name ?: $latest->apartment_name;
                $row['management_history'] = $periods;
                $apartmentSubscriptions->push($row);
            }
        }
        $apartmentSubscriptions = $apartmentSubscriptions->map(function (array $row): array {
            $row['is_former_manager'] = $row['role'] !== 'owner'
                && $row['management_history']->isNotEmpty()
                && ! $row['management_history']->contains('is_current', true);

            return $row;
        })->sortBy('name')->values();

        $orders = UserSubscription::query()
            ->commercial()
            ->where('user_id', $customer->id)
            ->with([
                'subscription',
                'items.apartment',
                'items.apartmentSubscription',
                'payments',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $multiApartmentOrders = $orders->where('product_code', UserSubscription::PRODUCT_MULTI_APARTMENT);
        $multiApartmentPaidOrders = $multiApartmentOrders
            ->where('status', UserSubscription::STATUS_ACTIVE)->where('is_active', true);
        $multiApartmentCurrent = $multiApartmentPaidOrders
            ->filter(fn (UserSubscription $order) => $order->isCovering())
            ->sortByDesc('expires_at')->first();
        $multiApartmentNext = $multiApartmentPaidOrders
            ->filter(fn (UserSubscription $order) => $order->started_at?->isFuture())
            ->sortBy('started_at')->first();
        $multiApartmentPending = $multiApartmentOrders->where('checkout_abandoned_at', null)
            ->first(fn (UserSubscription $order) => $order->isPending());
        $multiApartmentLastPaid = $multiApartmentPaidOrders
            ->filter(fn (UserSubscription $order) => $order->expires_at && ! $order->expires_at->isFuture())
            ->sortByDesc('expires_at')->first();

        $payments = $orders
            ->flatMap(fn (UserSubscription $order) => $order->payments->map(fn ($payment) => [
                'payment' => $payment,
                'order' => $order,
            ]))
            ->sortByDesc(fn (array $row) => sprintf(
                '%010d-%010d',
                $row['payment']->payment_date?->getTimestamp() ?? 0,
                $row['payment']->id
            ))
            ->values();

        $renewalPassives = ApartmentDataOperation::query()
            ->where('action', ApartmentDataOperation::ACTION_NEW_APARTMENT)
            ->where('result', ApartmentDataOperation::RESULT_COMPLETED)
            ->whereIn('source_apartment_id', $apartmentSubscriptions->pluck('apartment.id')->filter())
            ->orderByDesc('id')
            ->get()
            ->unique('source_apartment_id')
            ->keyBy('source_apartment_id');

        $managedApartmentIds = $customer->apartments
            ->filter(fn (Apartment $apartment) => $apartment->is_active && $apartment->pivot->role === 'owner')
            ->pluck('id');
        $summary = [
            'apartments' => $customer->apartments->count(),
            'active_subscriptions' => $subscriptions->filter(fn (Subscription $record) => $record->status === Subscription::STATUS_ACTIVE
                && $managedApartmentIds->contains($record->apartment_id))->count(),
            'pending_orders' => $orders->where('status', UserSubscription::STATUS_PENDING)->count(),
            'orders' => $orders->count(),
        ];

        return view('admin.customers.show', compact(
            'customer',
            'isManagementCustomer',
            'subscriptions',
            'apartmentSubscriptions',
            'orders',
            'multiApartmentCurrent',
            'multiApartmentNext',
            'multiApartmentPending',
            'multiApartmentLastPaid',
            'payments',
            'renewalPassives',
            'summary',
            'activeApartmentCount',
            'apartmentLimit',
            'deletionBlockReason',
            'memberDeletionNeedsConfirmation',
        ));
    }

    private function customerDeletionBlockReason(User $customer): ?string
    {
        if (Apartment::withTrashed()->where('user_id', $customer->id)->exists()) {
            return 'Bu kullanıcı bir apartmanın kurucusu olduğu için kalıcı olarak silinemez. Yöneticiliğin devredilmesi kurucu kaydını kaldırmaz. Hesabına girişini engellemek için Pasife al işlemini kullanabilirsiniz. Apartman ve geçmiş kayıtlar korunur.';
        }

        if ($customer->subscriptions()->withTrashed()->commercial()->exists()) {
            return 'Bu kullanıcının kendi adına ticari sipariş veya ödeme geçmişi bulunduğu için kalıcı olarak silinemez. Ticari kayıtları korumak için Pasife al işlemini kullanabilirsiniz.';
        }

        return null;
    }

    private function memberDeletionNeedsConfirmation(User $customer): bool
    {
        return $customer->accounts()->withTrashed()->exists()
            || DB::table('apartment_user')->where('user_id', $customer->id)->exists()
            || $customer->billingProfiles()->exists()
            || DB::table('legal_acceptances')->where('user_id', $customer->id)->exists()
            || DB::table('management_offers')->where('user_id', $customer->id)->exists()
            || DB::table('account_portal_offers')->where('user_id', $customer->id)->exists()
            || DB::table('account_portal_access_events')->where('user_id', $customer->id)->orWhere('performed_by', $customer->id)->exists();
    }

    private function endSubscriptions(Apartment $apartment, ?int $retainedUserId): void
    {
        Subscription::query()
            ->where('apartment_id', $apartment->id)
            ->get()
            ->each(function (Subscription $subscription) use ($apartment, $retainedUserId) {
                $subscription->update([
                    'apartment_name' => $apartment->name,
                    'retained_user_id' => $retainedUserId,
                    'status' => Subscription::STATUS_ENDED,
                    'ended_at' => now(),
                ]);

                $subscription->items()
                    ->whereIn('status', [SubscriptionItem::STATUS_ACTIVE, SubscriptionItem::STATUS_PENDING])
                    ->update([
                        'status' => SubscriptionItem::STATUS_CANCELLED,
                        'ended_at' => now(),
                    ]);
            });
    }

    private function applyCustomerFilter(Builder $query, string $filter): void
    {
        if ($filter === 'uyeler') {
            $query->whereNotNull('activated_at')
                ->whereNot(fn (Builder $query) => $this->constrainManagementCustomers($query));

            return;
        }

        if ($filter === 'tumu') {
            return;
        }

        $query->whereNotNull('activated_at')
            ->where(fn (Builder $query) => $this->constrainManagementCustomers($query));
    }

    private function constrainManagementCustomers(Builder $query): void
    {
        $query->where('role', User::ROLE_MANAGER)
            ->orWhereHas('quotaOverride', fn ($query) => $query->where('max_apartments', '>', 0))
            ->orWhereHas('ownedApartments', fn ($query) => $query->withTrashed())
            ->orWhereHas('managementPeriods')
            ->orWhereHas('subscriptions', fn ($query) => $query->withTrashed()->commercial())
            ->orWhereHas('apartments', function ($query) {
                $query->where('apartments.is_active', true)
                    ->where('apartment_user.role', 'owner')
                    ->where('apartment_user.is_active', true);
            });
    }

    private function ensureCustomer(User $customer): void
    {
        abort_if($customer->isAdminPanelUser(), 404);
    }

    private function subscriptionsFor(User $customer): Builder
    {
        return Subscription::query()
            ->where(fn ($query) => $this->constrainToCustomer($query, $customer->id));
    }

    /**
     * Kalıcı abonelik, müşterinin aktif apartment_user kaydından
     * veya müşterinin siparişindeki gerçek abonelik bağından gelir.
     */
    private function constrainToCustomer($query, int|string $user): void
    {
        $matchUser = function ($query, string $column) use ($user): void {
            if (is_int($user)) {
                $query->where($column, $user);

                return;
            }

            $query->whereColumn($column, $user);
        };

        $query->whereExists(function ($query) use ($matchUser) {
            $query->selectRaw('1')
                ->from('apartment_user')
                ->whereColumn('apartment_user.apartment_id', 'subscriptions.apartment_id')
                ->where('apartment_user.is_active', true);
            $matchUser($query, 'apartment_user.user_id');
        })->orWhereExists(function ($query) use ($matchUser) {
            $query->selectRaw('1')
                ->from('user_subscriptions')
                ->whereColumn('user_subscriptions.subscription_id', 'subscriptions.id');
            $matchUser($query, 'user_subscriptions.user_id');
        })->orWhereExists(function ($query) use ($matchUser) {
            $query->selectRaw('1')
                ->from('subscription_items')
                ->join('user_subscriptions as customer_orders', 'customer_orders.id', '=', 'subscription_items.subscription_id')
                ->whereColumn('subscription_items.apartment_subscription_id', 'subscriptions.id');
            $matchUser($query, 'customer_orders.user_id');
        })->orWhereExists(function ($query) use ($matchUser) {
            $query->selectRaw('1')->from('apartment_management_periods')
                ->whereColumn('apartment_management_periods.original_apartment_id', 'subscriptions.apartment_id');
            $matchUser($query, 'apartment_management_periods.user_id');
        })->orWhere(function ($query) use ($matchUser) {
            $matchUser($query, 'subscriptions.retained_user_id');
        });
    }
}
