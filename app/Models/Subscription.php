<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Apartmana veya üye hesabına bağlı kalıcı abonelik.
 *
 * Apartman ürününde ödeyen siparişte tutulur; bu kaydın user_id alanı yalnızca hesap ürününün sahibidir.
 * Güncel yönetici apartment_user üzerinden okunur.
 * subscription_no bir kez üretilir ve sonraki dönemlerde değişmez.
 */
class Subscription extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    protected $fillable = [
        'uuid',
        'product_code',
        'user_id',
        'subscription_no',
        'apartment_id',
        'apartment_name',
        'retained_user_id',
        'billing_profile_id',
        'status',
        'started_at',
        'ended_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Subscription $subscription) {
            if (! $subscription->uuid) {
                $subscription->uuid = (string) Str::uuid();
            }

            if (! $subscription->subscription_no) {
                $subscription->subscription_no = static::nextNumber();
            }

            if (! $subscription->apartment_name && $subscription->apartment_id) {
                $subscription->apartment_name = Apartment::query()->whereKey($subscription->apartment_id)->value('name');
            }
        });
    }

    public static function nextNumber(): string
    {
        $prefix = 'ABN-'.now()->format('y').'-';
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $number = $prefix.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            if (! static::query()->where('subscription_no', $number)->exists()) {
                return $number;
            }
        }

        throw new \RuntimeException('Benzersiz abonelik numarası üretilemedi.');
    }

    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function productLabel(): string
    {
        return $this->product_code === UserSubscription::PRODUCT_MULTI_APARTMENT
            ? UserSubscription::PRODUCT_LABELS[UserSubscription::PRODUCT_MULTI_APARTMENT]
            : 'Apartman Aboneliği';
    }

    public function retainedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retained_user_id');
    }

    public function displayApartmentName(): string
    {
        return $this->apartment?->name
            ?: $this->apartment_name
            ?: $this->historyItems()->first()?->apartment_name
            ?: '—';
    }

    public function displayItem(): ?SubscriptionItem
    {
        return $this->currentItem() ?: $this->historyItems()->first();
    }

    public function billingProfile(): BelongsTo
    {
        return $this->belongsTo(BillingProfile::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SubscriptionItem::class, 'apartment_subscription_id');
    }

    public function userSubscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    /**
     * Ana listede gösterilecek dönem.
     * Geçerli ücretli dönem, yoksa süresi dolmamış aktif dönem, yoksa bekleyen dönem.
     * İptal edilmiş ve süresi dolmuş dönemler current kabul edilmez.
     */
    public function currentItem(): ?SubscriptionItem
    {
        $items = $this->loadedItems();

        $covering = $items
            ->filter(fn (SubscriptionItem $item) => $item->isCovering())
            ->sortByDesc(fn (SubscriptionItem $item) => $item->started_at?->getTimestamp() ?? 0)
            ->first();

        if ($covering) {
            return $covering;
        }

        $active = $items
            ->filter(fn (SubscriptionItem $item) => $item->status === SubscriptionItem::STATUS_ACTIVE
                && $item->ended_at === null
                && ($item->expires_at === null || ! $item->expires_at->lt(now())))
            ->sortByDesc(fn (SubscriptionItem $item) => sprintf(
                '%d-%010d-%010d',
                $item->plan === SubscriptionItem::PLAN_PAID ? 1 : 0,
                $item->started_at?->getTimestamp() ?? 0,
                $item->id
            ))
            ->first();

        if ($active) {
            return $active;
        }

        return $items
            ->filter(fn (SubscriptionItem $item) => $item->isPendingOrder())
            ->sortByDesc(fn (SubscriptionItem $item) => $item->id)
            ->first();
    }

    public function historyItems(): Collection
    {
        return $this->loadedItems()
            ->filter(fn (SubscriptionItem $item) => $item->status !== SubscriptionItem::STATUS_PENDING || $item->isPendingOrder())
            ->sortByDesc(fn (SubscriptionItem $item) => sprintf(
                '%010d-%010d',
                $item->started_at?->getTimestamp() ?? 0,
                $item->id
            ))
            ->values();
    }

    private function loadedItems(): Collection
    {
        if ($this->relationLoaded('items')) {
            return $this->items;
        }

        return $this->items()->with('subscription.user')->get();
    }
}
