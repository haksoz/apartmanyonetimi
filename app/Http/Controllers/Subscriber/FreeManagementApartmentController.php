<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Support\ManagementCapacity;
use Illuminate\Http\Request;

class FreeManagementApartmentController extends Controller
{
    public function store(Request $request, ManagementCapacity $capacity)
    {
        $data = $request->validate(['apartment_id' => ['required', 'integer']]);
        $capacity->choose($request->user(), (int) $data['apartment_id']);
        return redirect()->route('subscriber.dashboard')->with('status', 'Ücretsiz yönetim apartmanınız seçildi.');
    }
}
