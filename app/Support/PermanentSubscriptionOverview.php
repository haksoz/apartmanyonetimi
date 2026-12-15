<?php

namespace App\Support;

use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\UserSubscription;

class PermanentSubscriptionOverview
{
    public const STATES = ['active' => 'Aktif', 'scheduled' => 'Başlangıç bekleniyor', 'pending' => 'Ödeme bekleniyor', 'restricted' => 'Yönetim kısıtlı', 'expired' => 'Sona erdi', 'free' => UserSubscription::BASIC_LABEL];

    public function describe(Subscription $record): array
    {
        $paid = $record->items->filter(fn ($item) => $item->isPlusPeriod());
        $current = $paid->filter(fn ($item) => $item->started_at && $item->started_at->lte(now()) && $item->expires_at?->gt(now()))->sortByDesc('expires_at')->first();
        $future = $paid->filter(fn ($item) => $item->started_at?->gt(now()))->sortBy('started_at')->values();
        $pending = $record->items->filter(fn ($item) => $item->status === SubscriptionItem::STATUS_PENDING
            && $item->subscription && ! $item->subscription->trashed() && $item->subscription->isPending() && ! $item->subscription->checkout_abandoned_at)->sortByDesc('id')->first();
        $last = $paid->sortByDesc('expires_at')->first();
        $state = $current ? 'active' : ($future->isNotEmpty() ? 'scheduled' : ($pending ? 'pending' :
            ($record->product_code === UserSubscription::PRODUCT_APARTMENT && $record->status !== Subscription::STATUS_ENDED ? 'free' : 'expired')));
        $period = $current ?? $future->first() ?? $last;
        $customer = $record->product_code === UserSubscription::PRODUCT_MULTI_APARTMENT ? $record->user : $record->apartment?->members->first();
        if (! $current && $record->apartment && $record->apartment->members->contains(fn ($owner) => ! app(ManagementCapacity::class)->allows($owner, $record->apartment))) $state = 'restricted';
        return compact('current', 'future', 'pending', 'last', 'state', 'period', 'customer') + ['label' => $current && in_array($current->plan, ['trial', 'transition'], true) ? $current->usageLabel() : self::STATES[$state]];
    }
}
