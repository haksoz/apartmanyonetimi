<?php

namespace App\Http\Controllers;

use App\Models\Apartment;
use App\Models\ManagementOffer;
use App\Models\User;
use App\Support\CurrentApartment;
use App\Support\ManagementTransfer;
use App\Support\UserApartmentQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagementOfferController extends Controller
{
    public function show(ManagementOffer $offer)
    {
        $this->authorizeOffer($offer);

        return view('management-offers.show', [
            'offer' => $offer->load(['apartment', 'offerer']),
        ]);
    }

    public function accept(Request $request, ManagementOffer $offer, UserApartmentQuota $quota)
    {
        $this->authorizeOffer($offer);

        $user = $request->user();
        $apartment = $offer->apartment;

        $blocked = false;

        DB::transaction(function () use ($offer, $user, $apartment, $quota, &$blocked) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $apartment = Apartment::whereKey($offer->apartment_id)->lockForUpdate()->firstOrFail();
            abort_unless($apartment->is_active, 403);
            $locked = ManagementOffer::query()->whereKey($offer->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isOpen()) {
                abort(404);
            }

            $membership = $apartment->members()->whereKey($user->id)->first();
            $sender = $locked->offerer;
            abort_unless($membership && $membership->pivot->is_active, 403);
            abort_unless($sender && ($sender->isAdmin() || $apartment->managers()->whereKey($sender->id)->exists()), 403);
            abort_unless(app(\App\Support\ManagementCapacity::class)->allows($sender, $apartment), 403,
                'Bu apartmanın yönetim devri için mevcut yöneticinin Çoklu Apartman Yönetimi aboneliğini yeniden başlatması gerekir.');

            if (! $quota->hasRoomForManagement($user)) {
                $locked->update([
                    'status' => ManagementOffer::STATUS_BLOCKED,
                    'expires_at' => null,
                ]);
                $blocked = true;

                return;
            }

            app(ManagementTransfer::class)->complete($apartment, $user, $locked);
        });

        if ($blocked) {
            return back()->withErrors(['accept' => UserApartmentQuota::CONTACT_MESSAGE]);
        }

        return redirect()
            ->route('subscriber.dashboard')
            ->with('status', 'Yöneticilik devri tamamlandı. Apartmanın yönetimi artık sizde.');
    }

    public function reject(ManagementOffer $offer)
    {
        $this->authorizeOffer($offer);

        DB::transaction(function () use ($offer) {
            Apartment::whereKey($offer->apartment_id)->lockForUpdate()->firstOrFail();
            $locked = ManagementOffer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->isOpen(), 404);
            $locked->update(['status' => ManagementOffer::STATUS_REJECTED, 'rejected_at' => now()]);
        });

        app(CurrentApartment::class)->setFor($offer->user, $offer->apartment_id);

        return redirect()
            ->route('residence.home')
            ->with('status', 'Yöneticilik teklifi reddedildi. Daire üyeliğiniz duruyor.');
    }

    private function authorizeOffer(ManagementOffer $offer): void
    {
        abort_unless($offer->isOpen(), 404);
        abort_unless((int) auth()->id() === (int) $offer->user_id, 403);
    }
}
