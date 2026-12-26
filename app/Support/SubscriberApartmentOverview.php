<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\SubscriptionItem;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Support\Collection;

class SubscriberApartmentOverview
{
    public function coverageFor(Apartment $apartment): array
    {
        $items = $apartment->subscriptionItems()->with(['subscription.user', 'apartmentSubscription'])->orderByDesc('id')->get();
        $active = $this->activeItem($items);

        return [
            'active' => $active,
            'pending' => $this->pendingItem($items),
            'expired' => $this->expiredItem($items),
            'end' => $this->paidCoverageEnd($items, $active),
        ];
    }

    public function decorate(Collection $apartments, User $user, PriceQuote $prices): Collection
    {
        $coverage = SubscriptionItem::query()
            ->whereIn('apartment_id', $apartments->pluck('id'))
            ->with(['subscription.user', 'apartmentSubscription'])
            ->orderByDesc('id')
            ->get()
            ->groupBy('apartment_id');

        $ownerIds = Apartment::query()
            ->whereIn('id', $apartments->pluck('id'))
            ->whereHas('members', function ($query) use ($user) {
                $query->whereKey($user->id)
                    ->where('apartment_user.role', 'owner')
                    ->where('apartment_user.is_active', true);
            })
            ->pluck('id');

        $apartments->each(function (Apartment $apartment) use ($coverage, $prices, $ownerIds, $user) {
            $items = $coverage->get($apartment->id, collect());
            $active = $this->activeItem($items);
            $apartment->setAttribute('commercial_active', $active);
            $apartment->setAttribute('commercial_periods', $items->filter(fn (SubscriptionItem $item) =>
                $item->isPlusPeriod() || (in_array($item->plan, [SubscriptionItem::PLAN_TRIAL, SubscriptionItem::PLAN_TRANSITION], true)
                    && $item->subscription_id === null && $item->started_at !== null && $item->expires_at?->isPast())
            )->sortByDesc('started_at'));
            $apartment->setAttribute('commercial_permanent', $items->first(fn ($item) => $item->apartmentSubscription !== null)?->apartmentSubscription);
            $apartment->setAttribute('commercial_next', $items->filter(fn ($item) =>
                $item->plan === SubscriptionItem::PLAN_PAID && $item->status === SubscriptionItem::STATUS_ACTIVE
                && $item->started_at?->isFuture() && $item->subscription?->is_active
                && $item->subscription->status === UserSubscription::STATUS_ACTIVE)->sortBy('started_at')->first());
            $apartment->setAttribute('commercial_card_pending', $items->first(fn ($item) =>
                $item->subscription?->isPending() && $item->subscription->payment_method === 'kredi_kartı'
                && ! $item->subscription->checkout_abandoned_at
                && (int) $item->subscription->user_id === (int) $user->id));

            $apartment->setAttribute('commercial_pending', $this->pendingItem($items));
            $apartment->setAttribute('commercial_expired', $this->expiredItem($items));
            $apartment->setAttribute('commercial_coverage_end', $this->paidCoverageEnd($items, $active));
            $apartment->setAttribute('can_purchase', $ownerIds->contains($apartment->id));
            $apartment->setAttribute('monthly_quote', $prices->forUnits((int) $apartment->unit_count, 'monthly', $apartment));
            $apartment->setAttribute('yearly_quote', $prices->forUnits((int) $apartment->unit_count, 'yearly', $apartment));
        });

        return $apartments;
    }

    private function paidCoverageEnd(Collection $items, ?SubscriptionItem $active): mixed
    {
        if ($active?->expires_at === null) {
            return $active?->expires_at;
        }

        $cursor = $active->expires_at->copy();
        $following = $items
            ->filter(function (SubscriptionItem $item) use ($active) {
                return $item->id !== $active->id
                    && $item->isPlusPeriod()
                    && $item->status === SubscriptionItem::STATUS_ACTIVE
                    && $item->started_at !== null
                    && $item->expires_at !== null;
            })
            ->sortBy(fn (SubscriptionItem $item) => $item->started_at->getTimestamp())
            ->values();

        $extended = true;
        while ($extended) {
            $extended = false;
            foreach ($following as $item) {
                if ($item->started_at->lte($cursor) && $item->expires_at->gt($cursor)) {
                    $cursor = $item->expires_at->copy();
                    $extended = true;
                }
            }
        }

        return $cursor;
    }

    private function activeItem(Collection $items): ?SubscriptionItem
    {
        return $items->first(fn (SubscriptionItem $item) => $item->isCovering());
    }

    private function pendingItem(Collection $items): ?SubscriptionItem
    {
        return $items->first(function (SubscriptionItem $item) {
            return $item->subscription?->status === UserSubscription::STATUS_PENDING
                && $item->subscription->payment_method !== 'kredi_kartı'
                && ! $item->subscription->checkout_abandoned_at;
        });
    }

    private function expiredItem(Collection $items): ?SubscriptionItem
    {
        return $items->first(function (SubscriptionItem $item) {
            return in_array($item->plan, [SubscriptionItem::PLAN_PAID, SubscriptionItem::PLAN_TRIAL, SubscriptionItem::PLAN_TRANSITION], true)
                && $item->expires_at !== null
                && $item->expires_at->lt(now())
                && $item->status !== SubscriptionItem::STATUS_PENDING;
        });
    }
}
