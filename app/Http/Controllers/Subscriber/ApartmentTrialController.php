<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Models\Apartment;
use App\Support\ApartmentPlus;
use Illuminate\Http\Request;

class ApartmentTrialController extends Controller
{
    public function store(Request $request, Apartment $apartment, ApartmentPlus $plus)
    {
        $request->validate([
            'confirm_trial' => ['accepted'],
            'add_apartment' => ['sometimes', 'boolean'],
        ]);
        $plus->startTrial($request->user(), $apartment);

        $destination = $request->boolean('add_apartment')
            ? ($request->user()->isSubscriber() ? 'subscriber.apartments.create' : 'apartments.create')
            : 'subscriber.dashboard';

        return redirect()->route($destination)->with('status', 'Bir aylık Plus denemeniz başlatıldı. Ödeme veya satış siparişi oluşturulmadı.');
    }
}
