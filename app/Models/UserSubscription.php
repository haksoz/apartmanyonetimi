<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserSubscription extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const PRODUCT_APARTMENT = 'apartment_subscription';
    public const PRODUCT_MULTI_APARTMENT = 'multi_apartment_management';

    public const PRODUCT_LABELS = [
        self::PRODUCT_APARTMENT => 'Ücretli Apartman Aboneliği',
        self::PRODUCT_MULTI_APARTMENT => 'Çoklu Apartman Yönetimi',
    ];

    protected $attributes = [
        'product_code' => self::PRODUCT_APARTMENT,
    ];

    public const PERIOD_MONTHLY = 'monthly';

    public const PERIOD_YEARLY = 'yearly';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    public const CANCELLED_BY_CUSTOMER = 'customer';

    public const CANCELLED_BY_ADMIN = 'admin';
    public const CANCELLED_BY_SYSTEM = 'system';

    protected $fillable = [
        'checkout_abandoned_at',
        'order_number',
        'product_code',
        'checkout_token',
        'checkout_fingerprint',
        'user_id',
        'subscription_id',
        'package_id',
        'period',
        'price',
        'net_amount',
        'tax_rate',
        'tax_amount',
        'started_at',
        'expires_at',
        'ended_at',
        'is_active',
        'is_trial',
        'notes',
        'feature_auto_dues',
        'feature_user_portal',
        'feature_reports',
        'feature_multi_apartment',
        'multi_apartment_limit_override',
        'status',
        'cancelled_by',
        'payment_method',
        'receipt_path',
        'receipt_reference',
        'billing_profile_id',
        'billing_party_type',
        'billing_label',
        'billing_legal_name',
        'billing_identity_number',
        'billing_tax_office',
        'billing_email',
        'billing_phone',
        'billing_country',
        'billing_province',
        'billing_district',
        'billing_address',
        'billing_postal_code',
    ];

    protected $casts = [
        'checkout_abandoned_at' => 'datetime',
        'price' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'started_at' => 'datetime',
        'expires_at' => 'datetime',
        'ended_at' => 'datetime',
        'is_active' => 'boolean',
        'is_trial' => 'boolean',
        'feature_auto_dues' => 'boolean',
        'feature_user_portal' => 'boolean',
        'feature_reports' => 'boolean',
        'feature_multi_apartment' => 'boolean',
        'multi_apartment_limit_override' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function billingProfile(): BelongsTo
    {
        return $this->belongsTo(BillingProfile::class);
    }

    public function legalAcceptances(): HasMany
    {
        return $this->hasMany(LegalAcceptance::class, 'user_subscription_id')->orderBy('id');
    }

    public function hasBillingSnapshot(): bool
    {
        return filled($this->billing_label)
            || filled($this->billing_legal_name)
            || filled($this->billing_party_type);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SubscriptionItem::class, 'subscription_id');
    }

    public function serviceDescription(?SubscriptionItem $item = null): string
    {
        $item ??= $this->items->first();
        $cycle = match ($this->period) {
            self::PERIOD_MONTHLY => 'Aylık',
            self::PERIOD_YEARLY => 'Yıllık',
            default => null,
        };
        $subscriptionNumber = $item?->apartmentSubscription?->subscription_no
            ?: $this->subscription?->subscription_no;

        return collect([
            collect(['AidatCep', $cycle, $this->product_code === self::PRODUCT_MULTI_APARTMENT ? $this->productLabel() : 'Abonelik'])->filter()->implode(' '),
            $subscriptionNumber,
            $this->order_number,
        ])->filter()->implode(' - ');
    }

    public function productLabel(): string
    {
        return self::PRODUCT_LABELS[$this->product_code] ?? $this->product_code;
    }

    public function invoice(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrderInvoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class, 'subscription_id');
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(SubscriptionPaymentAttempt::class, 'subscription_id');
    }

    public function getPaymentReferenceAttribute(): ?string
    {
        return $this->order_number ?: $this->paymentAttempts()->latest('id')->first()?->transaction_number;
    }

    /**
     * Gerçek satın alma. Yalnızca ücretsiz temel kullanım kalemi taşıyan başlıklar sipariş değildir.
     */
    public function scopeVisibleInOrderList(Builder $query): Builder
    {
        return $query->numberedOrder()->where(function (Builder $query) {
            $query->whereNull('checkout_abandoned_at')
                ->orWhere('status', self::STATUS_ACTIVE)
                ->orWhereHas('payments')
                ->orWhereHas('paymentAttempts', fn ($query) => $query->where('review_required', true)->orWhere('status', 'succeeded'));
        });
    }

    public function scopeNumberedOrder(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNull('payment_method')
            ->orWhere('payment_method', '!=', 'kredi_kartı')->orWhereNotNull('order_number'));
    }

    public function scopeCommercial(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->whereDoesntHave('items', function (Builder $query) {
                $query->where('plan', SubscriptionItem::PLAN_FREE);
            })->orWhereHas('items', function (Builder $query) {
                $query->where('plan', '!=', SubscriptionItem::PLAN_FREE);
            });
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCovering(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('status', self::STATUS_ACTIVE)
            ->where(function (Builder $query) {
                $query->whereNull('started_at')->orWhere('started_at', '<=', now());
            })
            ->where(function (Builder $query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    public function isCovering(): bool
    {
        return $this->is_active
            && $this->status === self::STATUS_ACTIVE
            && ($this->started_at === null || ! $this->started_at->isFuture())
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('price', '>', 0);
    }

    public function totalPaid(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isCancelled(): bool
    {
        return $this->ended_at !== null && ! $this->is_active;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function hasPaymentProof(): bool
    {
        return filled($this->receipt_path) || filled($this->receipt_reference);
    }

    public function hasFeature(string $key): bool
    {
        if (! $this->is_active || $this->isExpired()) {
            return false;
        }

        return match ($key) {
            'auto_dues' => (bool) $this->feature_auto_dues,
            'user_portal' => (bool) $this->feature_user_portal,
            'reports' => (bool) $this->feature_reports,
            'multi_apartment' => (bool) $this->feature_multi_apartment,
            default => false,
        };
    }
}
