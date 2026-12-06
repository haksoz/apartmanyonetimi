<?php

namespace App\Support;

use App\Enums\DueType;
use App\Models\Apartment;

class LateCompensationScope
{
    public function previewEnabled(): bool
    {
        return (bool) config('late-compensation.enabled')
            || (app()->environment('local', 'testing') && config('late-compensation.preview'));
    }

    public function allows(DueProductionSource $source, DueType|string $type, ?int $categoryId = null): bool
    {
        $type = $type instanceof DueType ? $type : DueType::from($type);
        $excluded = config('late-compensation.excluded_due_types.'.$source->value, []);

        return ! in_array('*', $excluded, true) && ! in_array($type->value, $excluded, true);
    }

    public function allowsUnknownSource(DueType|string $type, ?int $categoryId = null): bool
    {
        foreach (DueProductionSource::cases() as $source) {
            if (! $this->allows($source, $type, $categoryId)) {
                return false;
            }
        }

        return true;
    }

    public function selectionAvailable(Apartment $apartment): bool
    {
        if (! $this->previewEnabled()) {
            return false;
        }

        $today = now('Europe/Istanbul')->toDateString();
        $startsOn = $apartment->late_compensation_starts_on?->toDateString();
        if ($startsOn === null || $startsOn > $today) {
            return false;
        }

        return (bool) $apartment->lateCompensationPolicies()->whereDate('effective_from', '<=', $today)
            ->latest('effective_from')->value('is_active');
    }

    public function dueAttributes(Apartment $apartment, DueProductionSource $source, DueType|string $type, ?int $categoryId = null): array
    {
        $active = $this->selectionAvailable($apartment) && $this->allows($source, $type, $categoryId);

        return [
            'production_source' => $source->value,
            'late_compensation_applies' => $active,
            'late_compensation_starts_on' => $active ? $apartment->late_compensation_starts_on->toDateString() : null,
        ];
    }
}
