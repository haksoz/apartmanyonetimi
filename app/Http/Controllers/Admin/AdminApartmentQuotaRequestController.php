<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApartmentQuotaRequest;
use App\Support\AdminTestData;

class AdminApartmentQuotaRequestController extends Controller
{
    public function index()
    {
        $requests = ApartmentQuotaRequest::query()->tap([AdminTestData::class, 'apply'])
            ->with('user:id,name,email')
            ->orderByRaw('resolved_at IS NOT NULL')
            ->latest('id')
            ->paginate(30);

        return view('admin.apartment-quota-requests.index', compact('requests'));
    }

    public function resolve(ApartmentQuotaRequest $quotaRequest)
    {
        ApartmentQuotaRequest::query()->whereKey($quotaRequest->id)->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);

        return back()->with('status', 'Apartman hakkı talebi sonuçlandırıldı.');
    }
}
