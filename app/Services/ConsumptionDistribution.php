<?php

namespace App\Services;

use App\Enums\DueType;
use App\Models\Apartment;
use App\Models\ConsumptionPeriod;
use App\Models\ConsumptionSetting;
use App\Models\DueBatch;
use App\Models\Unit;
use App\Models\UnitConsumption;
use App\Support\AidatPeriodReconciliation;
use App\Support\DueTargeting;
use Brick\Math\BigInteger;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class ConsumptionDistribution
{
    public function summary(Apartment $apartment, array $input, float $amount): array
    {
        abort_unless(ConsumptionSetting::enabledFor($input['consumption_type']), 403);
        $period = ConsumptionPeriod::where('apartment_id', $apartment->id)
            ->where('consumption_type', $input['consumption_type'])->findOrFail($input['consumption_period_id']);
        $isAmount = $period->method === ConsumptionSetting::EXPENSE_AMOUNT;
        if ($period->consumption_type === 'heating' && ! $isAmount) {
            throw ValidationException::withMessages(['consumption_period_id' => 'Isınma borçlandırması için hazır gider paylaşım tutarı kaydedilmiş bir dönem seçin.']);
        }
        if (! isset(ConsumptionSetting::TYPES[$period->consumption_type])
            && ! ConsumptionSetting::allowsReadings($apartment->id, $period->consumption_type)) {
            throw ValidationException::withMessages(['consumption_period_id' => 'Pasif tüketim türleri için yeni borçlandırma oluşturulamaz.']);
        }
        if ($period->batches()->whereNull('consumption_cancelled_at')->exists()) {
            throw ValidationException::withMessages(['consumption_period_id' => 'Bu okuma dönemi zaten borçlandırılmış.']);
        }
        $readings = UnitConsumption::where('apartment_id', $apartment->id)->where('consumption_period_id', $period->id)->get()->keyBy('unit_id');
        $units = Unit::where('apartment_id', $apartment->id)->with('ownerAccount')->orderBy('id')->get();
        $rows = [];
        $total = BigInteger::zero();
        $canConfirm = true;
        $expenseCents = 0;
        $date = Carbon::parse($input['period'].'-01');
        foreach ($units as $unit) {
            $reading = $readings->get($unit->id);
            $weight = ! $isAmount && $reading ? BigInteger::of((string) MeterReadingService::scaled($reading->consumption)) : BigInteger::zero();
            $amountCents = $isAmount && $reading?->expense_amount !== null
                ? intdiv(MeterReadingService::scaled($reading->expense_amount), 100) : 0;
            $hasCharge = $isAmount ? $amountCents > 0 : $weight->isPositive();
            $error = null;
            $account = null;
            if (! $reading) {
                $error = $isAmount ? 'Gider paylaşım tutarı eksik' : 'Okuma eksik';
            } elseif ($reading->measurement_unit !== $period->measurement_unit || $reading->method !== $period->method) {
                $error = 'Ölçüm birimi veya yöntemi dönemle uyumlu değil';
            } elseif ($isAmount && $reading->expense_amount === null) {
                $error = 'Gider paylaşım tutarı eksik';
            } else {
                try {
                    $account = app(DueTargeting::class)->accountFor($unit, $date, DueType::from($input['due_type']));
                } catch (ValidationException $exception) {
                    $error = collect($exception->errors())->flatten()->first();
                }
                if ($hasCharge && ! $account) {
                    $error ??= 'Borçlandırılacak uygun hesap bulunamadı';
                }
                if ($hasCharge && $account && $input['due_type'] === 'aidat'
                    && (int) $input['category_id'] === (int) $apartment->default_aidat_category_id
                    && app(AidatPeriodReconciliation::class)->hasExistingAidatDue($apartment, $account->id, $input['period'])) {
                    $error = 'Bu hesap için aynı ayda Genel Aidat mevcut; uygun başka bir kategori seçin';
                }
            }
            if ($error) {
                $canConfirm = false;
            }
            $total = $total->plus($weight);
            $expenseCents += $amountCents;
            $rows[] = ['unit_id' => $unit->id, 'label' => ($unit->block ? $unit->block.' / ' : '').$unit->unit_no,
                'account_id' => $account?->id, 'account_name' => $account?->name, 'consumption' => $isAmount ? null : $reading?->consumption,
                'weight' => (string) $weight, 'amount_cents' => $amountCents, 'error' => $error];
        }
        $cents = $isAmount ? $expenseCents : (int) round($amount * 100);
        if ((! $isAmount && $cents <= 0) || $cents > 999999999999) {
            $field = $isAmount ? 'consumption_period_id' : 'source_amount';
            throw ValidationException::withMessages([$field => 'Toplam tutar 0 ile 9.999.999.999,99 TL arasında olmalı.']);
        }
        $wholeLira = ! $isAmount && (bool) ($input['round_to_integer'] ?? false);
        $fromExpenses = ($input['source_type'] ?? null) === DueBatch::SOURCE_EXPENSES;
        if ($wholeLira && ! $fromExpenses && $cents % 100 !== 0) {
            throw ValidationException::withMessages(['source_amount' => 'Dağıtılacak toplam tutarı tam TL olarak girin.']);
        }
        $scale = $wholeLira ? 100 : 1;
        $distributable = intdiv($cents + ($wholeLira && $fromExpenses ? 99 : 0), $scale);
        if ($distributable * $scale > 999999999999) {
            throw ValidationException::withMessages(['source_amount' => 'Tam TL dağıtım toplamı en fazla 9.999.999.999 TL olabilir.']);
        }
        if ($isAmount) {
            $canConfirm = $canConfirm && $cents > 0;
        } elseif ($total->isPositive()) {
            $remainders = [];
            $allocated = 0;
            foreach ($rows as $index => &$row) {
                [$part, $remainder] = BigInteger::of($row['weight'])->multipliedBy($distributable)->quotientAndRemainder($total);
                $allocated += $part->toInt();
                $row['amount_cents'] = $part->toInt() * $scale;
                if ($row['weight'] !== '0') {
                    $remainders[] = ['index' => $index, 'remainder' => $remainder];
                }
            }
            unset($row);
            usort($remainders, fn ($a, $b) => $b['remainder']->compareTo($a['remainder']) ?: $a['index'] <=> $b['index']);
            for ($i = 0; $i < $distributable - $allocated; $i++) {
                $rows[$remainders[$i]['index']]['amount_cents'] += $scale;
            }
        } else {
            $canConfirm = false;
        }

        return ['period_id' => $period->id, 'type' => $period->consumption_type,
            'type_label' => ConsumptionSetting::labelFor($apartment->id, $period->consumption_type),
            'start_date' => $period->start_date->format('d.m.Y'), 'end_date' => $period->end_date->format('d.m.Y'),
            'is_amount' => $isAmount, 'unit' => $period->measurement_unit, 'total_weight' => (string) $total,
            'total_consumption' => (string) $total->quotient(10000).'.'.str_pad((string) $total->remainder(10000), 4, '0', STR_PAD_LEFT),
            'amount_cents' => $cents, 'billed_cents' => array_sum(array_column($rows, 'amount_cents')),
            'round_up' => false, ...($wholeLira ? ['whole_lira' => true] : []),
            'can_confirm' => $canConfirm && count($rows) > 0, 'rows' => $rows];
    }
}
