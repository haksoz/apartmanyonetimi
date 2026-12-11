<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Models\ApartmentQuotaRequest;
use App\Models\User;
use App\Support\UserApartmentQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriberApartmentQuotaRequestController extends Controller
{
    public function store(Request $request, UserApartmentQuota $quota)
    {
        $validated = $request->validate([
            'additional_apartments' => ['required', 'integer', 'between:1,1000'],
            'quota_message' => ['required', 'string', 'max:1000'],
        ], [
            'additional_apartments.required' => 'İstediğiniz ek apartman sayısını girin.',
            'additional_apartments.integer' => 'Ek apartman sayısı bir tam sayı olmalıdır.',
            'additional_apartments.between' => 'Ek apartman sayısı 1 ile 1000 arasında olmalıdır.',
            'quota_message.required' => 'Talebinizi kısaca açıklayın.',
            'quota_message.max' => 'Mesajınız en fazla 1000 karakter olabilir.',
        ]);

        $created = DB::transaction(function () use ($request, $quota, $validated) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->managesBuilding() && ! $quota->canCreate($user), 403);

            if (ApartmentQuotaRequest::query()->where('user_id', $user->id)->whereNull('resolved_at')->exists()) {
                return false;
            }

            ApartmentQuotaRequest::query()->create([
                'user_id' => $user->id,
                'additional_apartments' => $validated['additional_apartments'],
                'message' => $validated['quota_message'],
            ]);

            return true;
        });

        return redirect()->route('subscriber.dashboard')->with('status', $created
            ? 'Ek apartman hakkı talebiniz AidatCep ekibine iletildi.'
            : 'İncelenmeyi bekleyen bir apartman hakkı talebiniz var.');
    }
}
