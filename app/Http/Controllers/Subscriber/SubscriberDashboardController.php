<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountPortalAccessEvent;
use App\Models\ApartmentQuotaRequest;
use App\Models\QuoteRequest;
use App\Models\UserSubscription;
use App\Support\BuildingPlaces;
use App\Support\CurrentApartment;
use App\Support\LegalConsent;
use App\Support\MultiApartmentManagement;
use App\Support\PriceQuote;
use App\Support\SubscriberApartmentOverview;
use App\Support\UserApartmentQuota;
use Illuminate\Http\Request;

class SubscriberDashboardController extends Controller
{
    public function __invoke(Request $request, CurrentApartment $currentApartment, PriceQuote $prices, SubscriberApartmentOverview $overview, BuildingPlaces $places, LegalConsent $consent)
    {
        $user = auth()->user();
        $managedApartments = $places->grouped($user)['managed'];
        $currentApartmentModel = $currentApartment->getFor($user);

        $overview->decorate($managedApartments, $user, $prices);

        $residenceAccounts = Account::query()
            ->with(['apartment', 'unit', 'tenantAssignments'])
            ->where('user_id', $user->id)
            ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
            ->whereHas('apartment', function ($query) use ($user) {
                $query->where('is_active', true)
                    ->whereHas('members', function ($members) use ($user) {
                        $members->whereKey($user->id)->where('apartment_user.is_active', true);
                    });
            })
            ->orderBy('apartment_id')
            ->orderBy('id')
            ->get();

        $quota = app(UserApartmentQuota::class);
        $apartmentLimit = $quota->definedLimit($user);
        $apartmentCount = $quota->currentCount($user);
        $canCreateApartment = $quota->canCreate($user);
        $showApartmentCreate = $managedApartments->isNotEmpty()
            || ($residenceAccounts->isEmpty() && $canCreateApartment);
        $latestQuotaRequest = $managedApartments->isNotEmpty()
            ? ApartmentQuotaRequest::query()->where('user_id', $user->id)->latest('id')->first()
            : null;
        $multiApartmentOrders = MultiApartmentManagement::orders($user)->with('subscription')->latest('id')->get();
        $multiApartmentPending = $multiApartmentOrders->first(fn ($order) => $order->isPending() && ! $order->checkout_abandoned_at);
        $paidMultiApartmentOrders = $multiApartmentOrders->filter(fn ($order) => $order->is_active && $order->status === UserSubscription::STATUS_ACTIVE);
        $multiApartmentCoverage = $paidMultiApartmentOrders->filter(fn ($order) => $order->isCovering())->sortByDesc('expires_at')->first();
        $multiApartmentNext = $paidMultiApartmentOrders->filter(fn ($order) => $order->started_at?->isFuture())->sortBy('started_at')->first();
        $multiApartmentCoverageEnd = $paidMultiApartmentOrders->filter(fn ($order) => $order->expires_at?->isFuture())->sortByDesc('expires_at')->first()?->expires_at;
        $multiApartmentExpired = $paidMultiApartmentOrders->filter(fn ($order) => $order->expires_at && ! $order->expires_at->isFuture())->sortByDesc('expires_at')->first();

        $pendingQuoteRequests = QuoteRequest::where('user_id', $user->id)
            ->whereIn('status', [QuoteRequest::STATUS_PENDING, QuoteRequest::STATUS_CONTACTED])
            ->latest('id')->get();

        $hasPendingLegalConsent = ! $request->session()->has('impersonate_admin_id')
            && ($consent->needsMembership($user) || $consent->needsPrivacy($user));

        return view('subscriber.dashboard', [
            'hasPendingLegalConsent' => $hasPendingLegalConsent,
            'apartments' => $managedApartments,
            'pendingQuoteRequests' => $pendingQuoteRequests,
            'residenceAccounts' => $residenceAccounts,
            'removedPortalLinks' => AccountPortalAccessEvent::with('account.apartment')
                ->where('user_id', $user->id)->where('action', 'unlink')->latest('id')->get(),
            'currentApartmentModel' => $currentApartmentModel,
            'apartmentLimit' => $apartmentLimit,
            'apartmentCount' => $apartmentCount,
            'canCreateApartment' => $canCreateApartment,
            'showApartmentCreate' => $showApartmentCreate,
            'latestQuotaRequest' => $latestQuotaRequest,
            'multiApartmentPending' => $multiApartmentPending,
            'multiApartmentCoverage' => $multiApartmentCoverage,
            'multiApartmentNext' => $multiApartmentNext,
            'multiApartmentCoverageEnd' => $multiApartmentCoverageEnd,
            'multiApartmentExpired' => $multiApartmentExpired,
            'multiApartmentQuotes' => ['monthly' => MultiApartmentManagement::quote('monthly'), 'yearly' => MultiApartmentManagement::quote('yearly')],
            'canStartMultiApartmentCheckout' => MultiApartmentManagement::availableTo($user),
            'canBuyMultiApartment' => MultiApartmentManagement::availableTo($user),
        ]);
    }
}
