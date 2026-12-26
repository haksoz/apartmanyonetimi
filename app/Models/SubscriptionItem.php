<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kalıcı aboneliğin bir dönemi.
 *
 * Ücretsiz temel kullanımın siparişi yoktur; subscription_id boş kalabilir.
 * Ücretli satın almada subscription() sipariş başlığıdır.
 * Kalıcı abonelik apartmentSubscription() ilişkisindedir.
 * plan, started_at, expires_at, status ve ended_at bu dönemin kendi tarihleridir.
 * Ücretli özellik kapsamı bu alanlardan okunur. Sipariş başlığının tarihi kapsamı belirlemez.
 * Başlık yalnızca siparişin yürürlükte olup olmadığını doğrular.
 */
class SubscriptionItem extends Model
{
    public const PLAN_FREE = 'free';

    public const PLAN_PAID = 'paid';

    public const PLAN_TRIAL = 'trial';

    public const PLAN_TRANSITION = 'transition';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'apartment_subscription_id',
        'subscription_id',
        'apartment_id',
        'apartment_name',
        'unit_count',
        'price_band_id',
        'band_label',
        'band_min_units',
        'band_max_units',
        'amount',
        'net_amount',
        'tax_rate',
        'tax_amount',
        'list_amount',
        'campaign_name',
        'discount_amount',
        'currency',
        'plan',
        'started_at',
        'expires_at',
        'status',
        'ended_at',
    ];

    protected $casts = [
        'unit_count' => 'integer',
        'band_min_units' => 'integer',
        'band_max_units' => 'integer',
        'amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'list_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'started_at' => 'datetime',
        'expires_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function scopePlusPeriod(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE)->whereNull('ended_at')
            ->where(function (Builder $query) {
                $query->where(fn ($q) => $q->where('plan', self::PLAN_PAID)
                    ->whereHas('subscription', fn ($order) => $order->where('is_active', true)->where('status', UserSubscription::STATUS_ACTIVE)))
                    ->orWhere(fn ($q) => $q->whereIn('plan', [self::PLAN_TRIAL, self::PLAN_TRANSITION])->whereNull('subscription_id'));
            });
    }

    public function scopeCovering(Builder $query): Builder
    {
        return $query->plusPeriod()->whereNotNull('started_at')->where('started_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isPlusPeriod(): bool
    {
        if ($this->status !== self::STATUS_ACTIVE || $this->ended_at !== null) return false;
        if (in_array($this->plan, [self::PLAN_TRIAL, self::PLAN_TRANSITION], true)) return $this->subscription_id === null;
        $order = $this->subscription;
        return $this->plan === self::PLAN_PAID && $order !== null && ! $order->trashed() && $order->is_active && $order->status === UserSubscription::STATUS_ACTIVE;
    }

    public function isCovering(): bool
    {
        return $this->isPlusPeriod() && $this->started_at !== null && $this->started_at->lte(now())
            && ($this->expires_at === null || $this->expires_at->gt(now()));
    }

    public function usageLabel(): string
    {
        return match ($this->plan) {
            self::PLAN_TRIAL => 'Plus deneme', self::PLAN_TRANSITION => 'Plus geçiş süresi',
            self::PLAN_PAID => 'Ücretli Plus', default => 'AidatCep Temel',
        };
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(UserSubscription::class, 'subscription_id');
    }

    public function isPendingOrder(): bool
    {
        $order = $this->subscription;

        return $this->status === self::STATUS_PENDING && $this->ended_at === null
            && $order?->status === UserSubscription::STATUS_PENDING
            && ! $order->checkout_abandoned_at && $order->payment_method !== 'kredi_kartı';
    }

    public function scopeVisibleSubscriptionPeriod(Builder $query): Builder
    {
        // Unsettled card attempts belong to card transaction history, not subscription periods.
        return $query->where(fn (Builder $query) => $query->where('status', '!=', self::STATUS_PENDING)
            ->orWhereDoesntHave('subscription', fn (Builder $query) => $query->where('payment_method', 'kredi_kartı')));
    }

    public function apartmentSubscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'apartment_subscription_id');
    }

    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class);
    }

    public function priceBand(): BelongsTo
    {
        return $this->belongsTo(PriceBand::class);
    }
}
