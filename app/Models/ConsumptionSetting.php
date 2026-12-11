<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsumptionSetting extends Model
{
    public const TYPES = ['cold_water' => 'Soğuk Su', 'hot_water' => 'Sıcak Su', 'heating' => 'Isınma', 'electricity' => 'Elektrik'];

    public const EXPENSE_AMOUNT = 'amount';

    public const METHODS = ['index' => 'Endeks farkı', 'direct' => 'Doğrudan dönemsel tüketim girişi', self::EXPENSE_AMOUNT => 'Hazır Gider Paylaşım Tutarı (TL)'];

    public const UNITS = ['cold_water' => 'm³', 'hot_water' => 'm³', 'heating' => 'Pay birimi', 'electricity' => 'kWh'];

    protected $fillable = ['apartment_id', 'consumption_type', 'measurement_unit', 'method', 'name', 'name_key', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public static function enabledFor(string $type): bool
    {
        return $type !== 'heating' || config('meters.heating_enabled');
    }

    public static function methodsFor(string $type): array
    {
        return $type === 'heating' ? self::METHODS : array_diff_key(self::METHODS, [self::EXPENSE_AMOUNT => true]);
    }

    public static function customTypes(int $apartmentId)
    {
        return static::where('apartment_id', $apartmentId)->whereNotNull('name_key');
    }

    public static function labelsFor(int $apartmentId): array
    {
        return self::TYPES + self::customTypes($apartmentId)->orderBy('name')->pluck('name', 'consumption_type')->all();
    }

    public static function labelFor(int $apartmentId, string $type): string
    {
        return self::TYPES[$type] ?? self::customTypes($apartmentId)->where('consumption_type', $type)->value('name') ?? $type;
    }

    public static function allowsReadings(int $apartmentId, string $type): bool
    {
        if (isset(self::TYPES[$type])) {
            return $type !== 'electricity' && self::enabledFor($type);
        }

        return self::customTypes($apartmentId)->where('consumption_type', $type)->where('is_active', true)->exists();
    }

    public static function forType(int $apartmentId, string $type): self
    {
        return static::where('apartment_id', $apartmentId)->where('consumption_type', $type)->first()
            ?? new static(['apartment_id' => $apartmentId, 'consumption_type' => $type,
                'measurement_unit' => $type === 'heating' ? 'TL' : self::UNITS[$type], 'method' => $type === 'heating' ? self::EXPENSE_AMOUNT : 'index']);
    }
}
