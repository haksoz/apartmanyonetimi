<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\User;
use App\Models\UserSubscription;

class SubscriptionOrderLock
{
    // Lock the account or apartments before locking the order.
    public static function acquire(UserSubscription $order): UserSubscription
    {
        if ($order->product_code === UserSubscription::PRODUCT_MULTI_APARTMENT) {
            User::whereKey($order->user_id)->lockForUpdate()->firstOrFail();
        }
        $ids = $order->items()->pluck('apartment_id')->filter()->unique()->sort()->values();
        Apartment::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

        return UserSubscription::withTrashed()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }
}
