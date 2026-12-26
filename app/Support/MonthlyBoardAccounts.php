<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MonthlyBoardAccounts
{
    /** Resolve occupants from dated records, including accounts that have since ended. */
    public function forUnit(Unit $unit, Collection $unitAccounts, Collection $accounts, Carbon $start, Carbon $until, bool $ownersOnly): Collection
    {
        $owners = $unit->ownerHistories->groupBy('account_id');
        $tenants = $unit->tenantAssignments->groupBy('account_id');
        $unitAccounts = $unitAccounts->union($accounts->only($owners->keys()->merge($tenants->keys())->all())->keyBy('id'));

        $ownerRanges = [];
        $tenantRanges = [];
        foreach ($unitAccounts as $account) {
            if ($account->type === Account::TYPE_OWNER) {
                $ownerRanges[$account->id] = $this->ranges($unit, $account, $owners->get($account->id), $start, $until);
            } elseif (! $ownersOnly) {
                $tenantRanges[$account->id] = $this->ranges($unit, $account, $tenants->get($account->id), $start, $until);
            }
        }

        $occupied = collect($tenantRanges)->collapse()->sortBy(fn (array $range) => $range[0]->toDateString());
        $ownerIds = collect($ownerRanges)->filter(fn (array $ranges) => collect($ranges)->contains(
            fn (array $range) => $this->hasVacancy($range, $occupied)
        ))->keys();
        $tenantIds = collect($tenantRanges)->filter()->keys();

        return $unitAccounts->only($ownerIds->merge($tenantIds)->all())->values();
    }

    private function ranges(Unit $unit, Account $account, ?Collection $history, Carbon $start, Carbon $until): array
    {
        $isOwner = $account->type === Account::TYPE_OWNER;
        $linkedHere = (int) $account->unit_id === (int) $unit->id;
        $activeHere = $linkedHere && $account->is_active && ! $account->trashed();
        $current = $activeHere
            && (int) ($isOwner ? $unit->owner_account_id : $unit->occupant_account_id) === (int) $account->id;
        $ranges = [];
        if ($history?->isNotEmpty()) {
            foreach ($history as $entry) {
                $from = $isOwner ? $entry->start_date : $entry->move_in_date;
                $end = $isOwner ? $entry->end_date : $entry->move_out_date;
                if ($linkedHere && $account->account_end_date) {
                    $end = $end?->min($account->account_end_date) ?? $account->account_end_date;
                }
                if ($from && ($end || $current || (! $isOwner && $activeHere))) {
                    $ranges[] = [$from, $end];
                }
            }
        } elseif ($linkedHere && ($account->account_end_date || $current)) {
            if ($account->account_opening_date) {
                $ranges[] = [$account->account_opening_date, $account->account_end_date];
            } elseif ($current && ! $account->account_end_date) {
                // A current pointer alone establishes today's occupant.
                return today()->betweenIncluded($start, $until->copy()->subDay())
                    ? [[today(), today()->addDay()]]
                    : [];
            }
        }

        $overlap = [];
        foreach ($ranges as [$from, $end]) {
            $from = $from->max($start);
            // Owner end dates are inclusive. A tenant's move-out date ends occupancy.
            $end = $end && $isOwner ? $end->copy()->addDay() : $end;
            $end = $end?->min($until) ?? $until;
            if ($from->lt($end)) {
                $overlap[] = [$from, $end];
            }
        }

        return $overlap;
    }

    private function hasVacancy(array $range, Collection $occupied): bool
    {
        [$cursor, $end] = $range;
        foreach ($occupied as [$tenantStart, $tenantEnd]) {
            if ($tenantEnd->lte($cursor)) {
                continue;
            }
            if ($tenantStart->gt($cursor)) {
                return true;
            }
            $cursor = $tenantEnd;
            if ($cursor->gte($end)) {
                return false;
            }
        }

        return $cursor->lt($end);
    }
}
