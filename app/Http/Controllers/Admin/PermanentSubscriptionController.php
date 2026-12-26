<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\UserSubscription;
use App\Support\AdminTestData;
use App\Support\PermanentSubscriptionOverview;
use Illuminate\Http\Request;

class PermanentSubscriptionController extends Controller
{
    public function index(Request $request, PermanentSubscriptionOverview $overview)
    {
        $search = trim((string) $request->query('search', ''));
        $product = (string) $request->query('product', '');
        $state = (string) $request->query('state', '');
        $query = Subscription::query()->tap([AdminTestData::class, 'apply'])
            ->with(['user', 'apartment.members' => fn ($q) => $q->where('apartment_user.role', 'owner')->where('apartment_user.is_active', true), 'items.subscription'])
            ->when(isset(UserSubscription::PRODUCT_LABELS[$product]), fn ($q) => $q->where('product_code', $product))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('subscription_no', 'like', "%{$search}%")
                ->orWhere('apartment_name', 'like', "%{$search}%")
                ->orWhereHas('apartment', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                ->orWhereHas('items', fn ($q) => $q->where('status', '!=', 'cancelled')->whereHas('subscription.user', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
                ->orWhereHas('apartment.members', fn ($q) => $q->where('apartment_user.role', 'owner')->where('apartment_user.is_active', true)
                    ->where(fn ($q) => $q->where('users.name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))));
        $paid = fn ($q) => $q->plusPeriod();
        $active = fn ($q) => $paid($q)->where('started_at', '<=', now())->where('expires_at', '>', now());
        $future = fn ($q) => $paid($q)->where('started_at', '>', now());
        $pending = fn ($q) => $q->where('status', 'pending')->whereHas('subscription', fn ($q) => $q->where('status', 'pending')->whereNull('checkout_abandoned_at'));
        $multipleOwners = fn ($q) => $q->whereHas('apartment.members', fn ($members) => $members
            ->where('apartment_user.role', 'owner')->where('apartment_user.is_active', true)
            ->whereNotIn('users.role', \App\Models\User::adminRoles())
            ->whereHas('apartments', fn ($owned) => $owned->where('apartments.is_active', true)
                ->where('apartment_user.role', 'owner')->where('apartment_user.is_active', true), '>', 1));
        if ($state === 'restricted') {
            $query->whereDoesntHave('items', $active)->where($multipleOwners);
        }
        if ($state !== 'restricted' && isset(PermanentSubscriptionOverview::STATES[$state])) {
            if ($state === 'active') {
                $query->whereHas('items', $active);
            } else {
                $query->whereDoesntHave('items', $active);
                if ($state === 'scheduled') {
                    $query->whereHas('items', $future);
                } else {
                    $query->whereDoesntHave('items', $future);
                    if ($state === 'pending') {
                        $query->whereHas('items', $pending);
                    } else {
                        $query->whereDoesntHave('items', $pending);
                        $state === 'free'
                            ? $query->whereNot($multipleOwners)->where('product_code', UserSubscription::PRODUCT_APARTMENT)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', Subscription::STATUS_ENDED))
                            : $query->where(fn ($q) => $q->where('product_code', UserSubscription::PRODUCT_MULTI_APARTMENT)->orWhere('status', Subscription::STATUS_ENDED));
                    }
                }
            }
        }
        $subscriptions = $query->orderByDesc('id')->paginate(20)->withQueryString();
        $subscriptions->setCollection($subscriptions->getCollection()->map(fn ($record) => ['record' => $record, 'overview' => $overview->describe($record)]));
        $legacyItems = \App\Models\SubscriptionItem::query()->tap([AdminTestData::class, 'apply'])
            ->whereNull('apartment_subscription_id')->visibleSubscriptionPeriod()
            ->where(fn ($q) => $q->whereDoesntHave('subscription')->orWhereHas('subscription', fn ($q) => $q->where('product_code', UserSubscription::PRODUCT_APARTMENT)))
            ->when($product === UserSubscription::PRODUCT_MULTI_APARTMENT || $state !== '', fn ($q) => $q->whereRaw('1 = 0'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('apartment_name', 'like', "%{$search}%")
                ->orWhereHas('apartment', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('apartment.members', fn ($q) => $q->where('apartment_user.role', 'owner')->where('apartment_user.is_active', true)
                    ->where(fn ($q) => $q->where('users.name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
                ->orWhereHas('subscription', fn ($q) => $q->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))))
            ->with(['subscription.user', 'apartment.members' => fn ($q) => $q->where('apartment_user.role', 'owner')->where('apartment_user.is_active', true)])
            ->orderByRaw('CASE WHEN started_at IS NULL THEN 1 ELSE 0 END')->orderByDesc('started_at')->orderByDesc('id')
            ->paginate(20, ['*'], 'legacy_page')->withQueryString();
        return view('admin.subscriptions.index', compact('subscriptions', 'search', 'product', 'state', 'legacyItems'));
    }

    public function show(Subscription $subscription, PermanentSubscriptionOverview $overview)
    {
        $subscription->load(['user', 'apartment.members' => fn ($q) => $q->where('apartment_user.role', 'owner')->where('apartment_user.is_active', true),
            'items.subscription' => fn ($q) => $q->withTrashed(), 'userSubscriptions' => fn ($q) => $q->withTrashed()->with('user')->latest('id')]);
        $summary = $overview->describe($subscription);
        $orders = $subscription->items->pluck('subscription')->filter()->merge($subscription->userSubscriptions)->unique('id')->sortByDesc('id');
        return view('admin.subscriptions.show', compact('subscription', 'summary', 'orders'));
    }
}
