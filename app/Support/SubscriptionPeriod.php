<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class SubscriptionPeriod
{
    public static function endOfDay(Carbon $date): Carbon
    {
        return $date->copy()->timezone('Europe/Istanbul')->endOfDay()->startOfSecond()->utc();
    }
}
