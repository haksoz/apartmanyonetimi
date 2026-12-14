<?php

namespace App\Support;

use App\Models\User;

class SubscriberMenu
{
    public function showsCommerce(User $user): bool
    {
        // Orders and billing profiles belong to the member, independently of buildings.
        return true;
    }
}
