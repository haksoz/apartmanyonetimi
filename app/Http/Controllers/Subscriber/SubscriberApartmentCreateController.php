<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Apartment;
use App\Models\Category;
use App\Models\QuoteRequest;
use App\Models\Unit;
use App\Support\ApartmentCommercial;
use App\Support\ApartmentManagementHistory;
use App\Support\CurrentApartment;
use App\Support\SubscriptionCheckout;
use App\Support\UserApartmentQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriberApartmentCreateController extends Controller
{
    public function create(UserApartmentQuota $quota)
    {
        return view('apartments.create', [
            'quotaBlocked' => ! $quota->canCreate(auth()->user()),
        ]);
    }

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

        $user = auth()->user();
        if (! app(UserApartmentQuota::class)->canCreate($user)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => UserApartmentQuota::LIMIT_MESSAGE]);
        }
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

        // Set the newly created apartment as current
        $currentApartment->setFor($user, $apartment->id);

        return redirect()->route('apartments.wizard.manager', $apartment)
            ->with('status', 'Apartman oluşturuldu.');
    }
}
