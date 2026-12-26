<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountPortalAccessEvent;
use App\Models\QuoteRequest;
use App\Support\BuildingPlaces;
use App\Support\CurrentApartment;
use App\Support\LegalConsent;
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

        foreach ($residenceAccounts as $account) {
            if ($account->portalIsSuspended()) {
                continue;
            }

            $totals = \App\Support\ResidentAccountVisibility::transactions($account->transactions(), $account)
                ->selectRaw('type, SUM(amount) as total')->groupBy('type')->pluck('total', 'type');
            $account->setAttribute('status_debit', (float) ($totals['debit'] ?? 0));
            $account->setAttribute('status_credit', (float) ($totals['credit'] ?? 0));
            $account->setAttribute('status_balance', (float) ($totals['credit'] ?? 0) - (float) ($totals['debit'] ?? 0));
        }

        $quota = app(UserApartmentQuota::class);
        $apartmentLimit = $quota->definedLimit($user);
        $apartmentCount = $quota->currentCount($user);
        $canCreateApartment = $quota->canCreate($user);
        $showApartmentCreate = $managedApartments->isNotEmpty()
            || ($residenceAccounts->isEmpty() && $canCreateApartment);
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

        ]);
    }
}
