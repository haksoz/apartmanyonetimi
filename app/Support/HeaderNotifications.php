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
