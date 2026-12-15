<?php

namespace App\Support;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\Paytr\Access;
use Illuminate\Database\Eloquent\Builder;

class MultiApartmentManagement
{
    public const LIMIT = 5;

    public static function availableTo(User $user): bool
    {
        return self::salesEnabled() && self::paymentMethods($user) !== [];
    }

    public static function salesEnabled(): bool
    {
        return (bool) (SystemSetting::query()->value('multi_management_sales_enabled') ?? true);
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
        $column = $period === UserSubscription::PERIOD_YEARLY
            ? 'multi_management_yearly_price' : 'multi_management_monthly_price';
        $net = round((float) (SystemSetting::query()->value($column)
            ?? ($period === UserSubscription::PERIOD_YEARLY ? 4166.67 : 416.67)), 2);
        $quote = app(SubscriptionTax::class)->calculate($net);

        return [...$quote, 'list_amount' => $quote['amount']];
    }
}
