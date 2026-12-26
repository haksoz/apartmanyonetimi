<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = [
        'trial_package_id',
        'trial_duration_months',
        'fallback_package_id',
        'subscription_tax_rate',
        'multi_management_sales_enabled',
        'multi_management_monthly_price',
        'multi_management_yearly_price',
        'additional_apartment_monthly_price',
        'additional_apartment_yearly_price',
    ];

    protected $casts = [
        'subscription_tax_rate' => 'decimal:2',
        'multi_management_sales_enabled' => 'boolean',
        'multi_management_monthly_price' => 'decimal:2',
        'multi_management_yearly_price' => 'decimal:2',
        'additional_apartment_monthly_price' => 'decimal:2',
        'additional_apartment_yearly_price' => 'decimal:2',
        'registration_enabled' => 'boolean',
    ];

    public static function registrationEnabled(): bool
    {
        return (bool) (self::query()->first()?->registration_enabled ?? config('registration.enabled'));
    }

    public function trialPackage()
    {
        return $this->belongsTo(Package::class, 'trial_package_id');
    }

    public function fallbackPackage()
    {
        return $this->belongsTo(Package::class, 'fallback_package_id');
    }

    public static function getTrialPackage()
    {
        $setting = self::first();
        if (!$setting || !$setting->trial_package_id) {
            return Package::where('slug', 'standart')->first();
        }
        return $setting->trialPackage;
    }

    public static function getTrialDuration()
    {
        $setting = self::first();
        return $setting ? $setting->trial_duration_months : 2;
    }

    public static function getFallbackPackage()
    {
        $setting = self::first();
        if (!$setting || !$setting->fallback_package_id) {
            return Package::where('slug', 'baslangic')->first();
        }
        return $setting->fallbackPackage;
    }
}
