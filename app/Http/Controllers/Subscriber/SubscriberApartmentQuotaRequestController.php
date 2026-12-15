<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Support\UserApartmentQuota;
use Illuminate\Http\Request;

class SubscriberApartmentQuotaRequestController extends Controller
{
    public function store(Request $request, UserApartmentQuota $quota)
    {
        abort(410, 'Kapasite talebi kaldırıldı. Her apartmanın Plus kullanım hakkı esas alınır.');
    }
}
