<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserSubscription;
use App\Support\Paytr\Access;
use Illuminate\Database\Eloquent\Builder;

class MultiApartmentManagement
{
    public const LIMIT = 5;

    public static function availableTo(User $user): bool
    {
        return self::paymentMethods($user) !== [];
    }

    public static function paymentMethods(User $user): array
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            return [];
        }

        $methods = app(CheckoutPaymentMethods::class)->forUser($user);
        if (! config('paytr.test_mode') || ! app(Access::class)->canSettleTest()) {
            return array_values(array_diff($methods, ['kredi_kartı']));
        }

        return $methods;
    }

    public static function orders(User $user): Builder
    {
        return UserSubscription::query()->where('user_id', $user->id)
            ->where('product_code', UserSubscription::PRODUCT_MULTI_APARTMENT);
    }

    public static function quote(string $period): array
    {
        $gross = $period === UserSubscription::PERIOD_YEARLY ? 5000 : 500;
        $rate = app(SubscriptionTax::class)->rate();
        $net = round($gross / (1 + $rate / 100), 2);

        return [
            'amount' => $gross,
            'net_amount' => $net,
            'tax_amount' => round($gross - $net, 2),
            'tax_rate' => $rate,
            'list_amount' => $gross,
        ];
    }
}
