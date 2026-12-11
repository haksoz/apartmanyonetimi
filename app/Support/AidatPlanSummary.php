<?php

namespace App\Support;

use App\Models\DuePlan;
use Carbon\Carbon;

class AidatPlanSummary
{
    public function __construct(private readonly AidatPeriodReconciliation $reconciliation) {}

    public function period(DuePlan $plan, string $period): array
    {
        $reconciliation = $this->reconciliation->reconcile($plan, $period);
        $targets = $reconciliation['target_accounts'];
        $count = $targets->count();
        $totalWeight = $targets->sum('weight');
        $totalCents = (int) round($plan->monthly_amount_resolved * 100);
        if ($plan->round_to_integer && $targets->isNotEmpty()) {
            $unitIds = $targets->map(fn (array $item) => $item['unit']->id)->all();
            $saved = $plan->exists && $reconciliation['completed_account_ids'] !== []
                ? $plan->batches()->forMonth($period)->oldest('id')->value('distribution_snapshot')
                : null;
            $snapshot = is_array($saved) && array_diff($unitIds, array_keys($saved)) === []
                ? array_intersect_key($saved, array_flip($unitIds))
                : array_combine($unitIds, WholeLiraDistribution::split(
                    intdiv($totalCents + 99, 100),
                    $targets->pluck('weight')->all(),
                ));
            $hasCharge = fn (array $item) => $snapshot[$item['unit']->id] > 0;
            $reconciliation['target_accounts'] = $targets->filter($hasCharge)->values();
            $reconciliation['missing_accounts'] = $reconciliation['missing_accounts']->filter($hasCharge)->values();
            $reconciliation['completed_account_ids'] = array_values(array_intersect(
                $reconciliation['completed_account_ids'],
                $reconciliation['target_accounts']->pluck('account.id')->all(),
            ));

            return [...$reconciliation, 'snapshot' => $snapshot, 'source_amount' => array_sum($snapshot)];
        }
        $allocated = 0;
        $snapshot = [];
        foreach ($targets as $index => $item) {
            $ratio = $plan->distribution_type === DuePlan::DISTRIBUTION_EQUAL || $totalWeight <= 0
                ? 1 / $count : $item['weight'] / $totalWeight;
            $cents = $index === $count - 1 ? $totalCents - $allocated : (int) round($totalCents * $ratio);
            $allocated += $cents;
            $snapshot[$item['unit']->id] = $cents / 100;
        }

        return [...$reconciliation, 'snapshot' => $snapshot, 'source_amount' => array_sum($snapshot)];
    }

    public function distributionPreview(DuePlan $plan, ?array $calculation = null): array
    {
        $period = $this->previewPeriod($plan);
        $calculation ??= $this->period($plan, $period);

        return [
            'label' => Carbon::parse($period.'-01')->locale('tr')->isoFormat('MMMM YYYY'),
            'total' => $calculation['source_amount'],
            'groups' => $calculation['target_accounts']->map(fn (array $item) => [
                'weight' => $item['weight'],
                'amount' => $calculation['snapshot'][$item['unit']->id],
            ])->groupBy(fn (array $share) => $share['weight'].':'.(int) round($share['amount'] * 100))
                ->map(fn ($shares) => [...$shares->first(), 'count' => $shares->count()])
                ->sortBy(['weight', 'amount'])->values()->all(),
        ];
    }

    private function previewPeriod(DuePlan $plan): string
    {
        return min(max(now()->format('Y-m'), $plan->plan_year.'-01'), $plan->plan_year.'-12');
    }

    public function build(DuePlan $plan, bool $includePast, ?string $currentAction = null): array
    {
        $rows = [];
        $created = 0;
        $amount = 0;
        $previewPeriod = $this->previewPeriod($plan);
        $distributionPreview = null;
        $current = ['eligible' => false, 'action' => null, 'count' => 0, 'amount' => 0];
        $past = ['eligible' => false, 'included' => $includePast, 'months' => 0, 'count' => 0, 'amount' => 0];
        for ($month = 1; $month <= 12; $month++) {
            $date = Carbon::create($plan->plan_year, $month, 1)->startOfDay();
            $period = $date->format('Y-m');
            $calculation = $this->period($plan, $period);
            if ($period === $previewPeriod) {
                $distributionPreview = $this->distributionPreview($plan, $calculation);
            }
            $status = ! $plan->is_active ? 'Pasif plan'
                : ($period < now()->format('Y-m') ? ($includePast ? 'Oluşturulacak' : 'Geçmiş dönem hariç') : 'Zamanı gelince');
            $accounts = [];
            foreach ($calculation['missing_accounts'] as $item) {
                $accounts[] = [
                    'account_id' => $item['account']->id,
                    'unit_id' => $item['unit']->id,
                    'label' => 'No:'.str_pad($item['unit']->unit_no, 2, '0', STR_PAD_LEFT).' · '.$item['account']->name,
                    'account_type_label' => $item['account']->type_label,
                    'amount' => $calculation['snapshot'][$item['unit']->id],
                ];
            }
            if ($plan->is_active && $period < now()->format('Y-m') && $accounts !== []) {
                $past['eligible'] = true;
                $past['months']++;
                $past['count'] += count($accounts);
                $past['amount'] += array_sum(array_column($accounts, 'amount'));
            }
            if ($plan->is_active && $plan->createsOnSchedule()
                && $period === now()->format('Y-m') && now()->day >= $plan->generate_day && $accounts !== []) {
                $canSkip = $month < 12;
                $action = $canSkip ? ($currentAction ?? ($plan->skipsPeriod($period) ? 'skip' : null)) : 'create';
                $current = [
                    'eligible' => true, 'period' => $period, 'label' => $date->locale('tr')->isoFormat('MMMM YYYY'),
                    'can_skip' => $canSkip, 'action' => $action,
                    'count' => count($accounts), 'amount' => array_sum(array_column($accounts, 'amount')),
                ];
                $status = match ($action) {
                    'create' => 'Oluşturulacak',
                    'skip' => 'Bu ay atlanacak',
                    default => 'Bu ay için seçim bekleniyor',
                };
            } elseif ($plan->skipsPeriod($period) && ! ($includePast && $period < now()->format('Y-m'))) {
                $status = 'Atlanacak dönem';
            }
            if ($plan->is_active && $accounts === []) $status = 'Tamamı mevcut';
            if ($status === 'Oluşturulacak' && $accounts === []) $status = 'Tamamı mevcut';
            $newCount = $status === 'Oluşturulacak' ? count($accounts) : 0;
            $newAmount = $newCount ? array_sum(array_column($accounts, 'amount')) : 0;
            $created += $newCount;
            $amount += $newAmount;
            $rows[] = [
                'period' => $period, 'label' => $date->locale('tr')->isoFormat('MMMM YYYY'),
                'description' => DuePlan::defaultPeriodDescription($date),
                'status' => $status, 'existing' => count($calculation['completed_account_ids']),
                'scheduled_for' => $status === 'Zamanı gelince' && $plan->createsOnSchedule()
                    ? $date->copy()->setDay($plan->generate_day)->toDateString()
                    : null,
                'existing_ids' => $calculation['completed_account_ids'],
                'accounts' => $accounts, 'count' => $newCount, 'amount' => $newAmount,
            ];
        }

        return [
            'rows' => $rows, 'count' => $created, 'amount' => round($amount, 2), 'current' => $current, 'past' => $past,
            'distribution_preview' => $distributionPreview, 'saved_plan' => $plan->getOriginal(),
        ];
    }
}
