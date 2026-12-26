<?php

namespace App\Support;

use App\Models\User;

class SubscriberMenu
{
    public function showsCommerce(User $user): bool
    {
        $managesApartments = $user->apartments()
            ->wherePivot('role', 'owner')->wherePivot('is_active', true)->exists();

        $hasResidence = $user->accounts()->whereIn('type', [
            \App\Models\Account::TYPE_OWNER, \App\Models\Account::TYPE_TENANT,
        ])->exists();

        return $managesApartments || ! $hasResidence;
    }
}
