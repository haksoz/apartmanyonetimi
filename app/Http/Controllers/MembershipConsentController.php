<?php

namespace App\Http\Controllers;

use App\Support\AccountEntry;
use App\Support\LegalConsent;
use Illuminate\Http\Request;

class MembershipConsentController extends Controller
{
    public function show(LegalConsent $consent)
    {
        $user = auth()->user();

        if ($consent->missingMembershipDocuments($user) === []) {
            return app(AccountEntry::class)->redirect($user);
        }

        return view('auth.membership-consent');
    }

    public function store(Request $request, LegalConsent $consent)
    {
        $user = $request->user();
        if ($consent->missingMembershipDocuments($user) === []) {
            return redirect()->back();
        }

        $documents = $consent->validateMembershipDocuments($request, $user);
        $consent->recordMembershipDocuments($user, $request, $documents);

        return redirect()
            ->back()
            ->with('status', 'Onayınız kaydedildi.');
    }
}
