<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\User;

class HeaderNotifications
{
    public function __construct(private readonly MissingPlanReminders $plans) {}

    public function forUser(User $user, ?Apartment $apartment, bool $canManage): array
    {
        $notifications = [];
        if (! $user->isAdminPanelUser() && blank($user->address)) {
            $notifications[] = [
                'title' => 'İletişim adresinizi tamamlayın',
                'message' => 'Ödeme işlemlerinde kullanmak üzere iletişim adresinizi hesabınıza ekleyin.',
                'url' => route('profile.edit', ['complete' => 'address']).'#address',
                'action' => 'Adresi tamamla',
            ];
        }

        if (! $user->isAdminPanelUser() && app(SubscriberMenu::class)->showsCommerce($user)) {
            $pending = $user->subscriptions()->commercial()->numberedOrder()
                ->where('status', \App\Models\UserSubscription::STATUS_PENDING)
                ->whereNull('checkout_abandoned_at')->latest('id')->limit(5)->get();
            foreach ($pending as $order) {
                $state = $order->payment_method === 'kredi_kartı'
                    ? app(\App\Support\Paytr\PaymentState::class)->forOrder($order) : null;
                $notifications[] = [
                    'title' => $state['title'] ?? ($order->hasPaymentProof() ? 'Ödeme onayı bekleniyor' : 'Ödeme bekleniyor'),
                    'message' => $order->order_number.' · '.$order->productLabel(),
                    'url' => $state ? route('subscriber.subscriptions.card-result', $order) : route('subscriber.subscriptions.receipt', $order),
                    'action' => 'Siparişi incele',
                ];
            }
            $paid = $user->subscriptions()->commercial()->numberedOrder()
                ->where('status', \App\Models\UserSubscription::STATUS_ACTIVE)->where('is_active', true)
                ->where('expires_at', '>', now())->with('items.apartmentSubscription')->get();
            foreach ($paid->groupBy(fn ($order) => $order->subscription_id ?: ($order->items->first()?->apartment_subscription_id ?: 'order-'.$order->id)) as $group) {
                $last = $group->sortByDesc('expires_at')->first();
                if ($last->expires_at->gt(now()->addDays(7))) {
                    continue;
                }
                $notifications[] = [
                    'title' => 'Aboneliğinizin süresi yakında doluyor',
                    'message' => $last->productLabel().' · '.$last->expires_at->format('d.m.Y'),
                    'url' => $last->subscription_id ? route('subscriber.subscriptions.detail', $last->subscription_id) : route('subscriber.subscriptions.receipt', $last),
                    'action' => 'Aboneliği incele',
                ];
            }
        }

        if (! $user->isAdminPanelUser()) {
            foreach (app(ManagementCapacity::class)->owned($user)->get() as $managed) {
                $current = app(ApartmentPlus::class)->current($managed);
                if (! app(ManagementCapacity::class)->allows($user, $managed)) {
                    $notifications[] = ['title' => 'Plus süresi sona erdi', 'message' => $managed->name.' · Yönetim ve devir için aboneliği yenileyin.', 'url' => route('subscriber.subscriptions.create', ['apartment_id' => $managed->id]), 'action' => 'Aboneliği yenile'];
                } elseif (
                    ($current?->plan === 'trial' && $current->expires_at
                        && ApartmentPlus::daysUntilExpiry($current->expires_at) <= ApartmentPlus::EXPIRY_WARNING_DAYS)
                    || ($current?->plan === 'transition' && $current->expires_at?->lte(now()->addDays(7)))
                ) {
                    $notifications[] = ['title' => $current->usageLabel().' bitiyor', 'message' => $managed->name.' · '.$current->expires_at->format('d.m.Y H:i'), 'url' => route('subscriber.subscriptions.create', ['apartment_id' => $managed->id]), 'action' => 'Plus seçenekleri'];
                }
            }
        }

        if (! $apartment || ! $canManage || $apartment->nextSetupStep()) {
            return $notifications;
        }

        return array_merge($notifications, array_map(fn (array $notice) => [
            'title' => $notice['name'],
            'message' => match ($notice['type']) {
                'aidat' => 'Aidat Planı',
                'assessment' => 'Taksitli Borç Planı',
                'expense' => 'Gider Planı',
            }.' · '.$notice['missing'].' / '.$notice['expected'].' eksik',
            'url' => $notice['url'],
            'action' => 'İncele',
            'dismissal' => [
                'url' => route('plan-reminders.dismiss'),
                'label' => 'Bu ay gizle',
                'fields' => ['plan_type' => $notice['type'], 'plan_id' => $notice['plan_id'], 'period' => $notice['period']],
            ],
        ], $this->plans->forApartment($apartment, $user)));
    }
}
