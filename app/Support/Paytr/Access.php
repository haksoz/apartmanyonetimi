<?php

namespace App\Support\Paytr;

use App\Models\User;

class Access
{
    public function canSettleTest(): bool
    {
        return config('paytr.allow_test_settlement') && app()->environment(['local', 'testing', 'staging']);
    }

    public function canStart(?User $user): bool
    {
        return config('payments.card_enabled') && $user?->isActivated() && $user->deactivated_at === null && $user->card_payment_allowed
            && (! app()->environment('production') || ! config('paytr.test_mode'));
    }

    public function matchesPaymentMode(bool $isTest): bool
    {
        return $isTest === (bool) config('paytr.test_mode');
    }
}
