<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\User;

class HeaderNotifications
{
    public function __construct(private readonly MissingPlanReminders $plans) {}

    public function forUser(User $user, ?Apartment $apartment, bool $canManage): array
    {
        if (! $apartment || ! $canManage || $apartment->nextSetupStep()) {
            return [];
        }

        return array_map(fn (array $notice) => [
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
        ], $this->plans->forApartment($apartment, $user));
    }
}
