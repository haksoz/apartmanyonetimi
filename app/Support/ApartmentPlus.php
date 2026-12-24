<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApartmentPlus
{
    public const EXPIRY_WARNING_DAYS = 5;

    public static function daysUntilExpiry(?Carbon $end): ?int
    {
        return $end ? max(0, (int) now('Europe/Istanbul')->startOfDay()
            ->diffInDays($end->copy()->timezone('Europe/Istanbul')->startOfDay(), false)) : null;
    }

    public function current(Apartment $apartment): ?SubscriptionItem
    {
        return $apartment->subscriptionItems()->covering()->orderByDesc('expires_at')->first();
    }

    public function hasUsed(Apartment $apartment): bool
    {
        return $apartment->plus_first_used_at !== null || $apartment->subscriptionItems()
            ->where(function ($q) {
                $q->whereIn('plan', [SubscriptionItem::PLAN_TRIAL, SubscriptionItem::PLAN_TRANSITION])
                    ->orWhere(fn ($q) => $q->where('plan', SubscriptionItem::PLAN_PAID)->whereNotNull('started_at'));
            })->exists();
    }

    // The caller owns the user/apartment locks. No order, invoice or sale acceptance is created.
    public function grant(Apartment $apartment, string $kind): SubscriptionItem
    {
        if (! in_array($kind, [SubscriptionItem::PLAN_TRIAL, SubscriptionItem::PLAN_TRANSITION], true)) throw new \InvalidArgumentException('Invalid grant');
        if ($this->current($apartment) || ($kind === SubscriptionItem::PLAN_TRIAL && $this->hasUsed($apartment))) {
            throw ValidationException::withMessages(['apartment' => 'Bu apartmana yeniden deneme süresi verilemez.']);
        }
        $record = Subscription::query()->firstOrCreate(['apartment_id' => $apartment->id, 'status' => Subscription::STATUS_ACTIVE], ['started_at' => now()]);
        $start = now();
        $localStart = $start->copy()->timezone('Europe/Istanbul');
        $end = SubscriptionPeriod::endOfDay($kind === SubscriptionItem::PLAN_TRIAL ? $localStart->addMonth() : $localStart->addDays(3));
        $item = $record->items()->create(['apartment_id' => $apartment->id, 'subscription_id' => null,
            'apartment_name' => $apartment->name, 'unit_count' => $apartment->unit_count,
            'band_label' => $kind === SubscriptionItem::PLAN_TRIAL ? 'Plus deneme' : 'Plus geçiş süresi',
            'band_min_units' => 0, 'amount' => 0, 'net_amount' => 0, 'tax_amount' => 0, 'tax_rate' => 0, 'currency' => 'TRY',
            'plan' => $kind, 'status' => SubscriptionItem::STATUS_ACTIVE, 'started_at' => $start,
            'expires_at' => $end]);
        if (! $apartment->plus_first_used_at) $apartment->forceFill(['plus_first_used_at' => $start])->save();
        ApartmentCoverage::sync([$apartment->id]);
        return $item;
    }

    public function startTrial(User $user, Apartment $apartment): SubscriptionItem
    {
        return DB::transaction(function () use ($user, $apartment) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $apartment = Apartment::whereKey($apartment->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->apartments()->whereKey($apartment->id)->wherePivot('role', 'owner')->wherePivot('is_active', true)->exists(), 403);
            abort_unless($apartment->is_active, 403);
            return $this->grant($apartment, SubscriptionItem::PLAN_TRIAL);
        });
    }
}
