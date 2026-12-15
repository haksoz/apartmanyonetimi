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
        $request->validate(['confirm_trial' => ['accepted']]);
        $plus->startTrial($request->user(), $apartment);
        return redirect()->route('subscriber.dashboard')->with('status', 'Bir aylık Plus denemeniz başlatıldı. Ödeme veya satış siparişi oluşturulmadı.');
    }
}
