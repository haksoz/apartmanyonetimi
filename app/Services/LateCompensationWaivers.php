<?php

namespace App\Services;

use App\Models\Apartment;
use App\Models\Due;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LateCompensationWaivers
{
    public function __construct(private readonly LateCompensationCalculator $calculator, private readonly DueCollectionGuard $guard) {}

    public function record(Due $due, string $amount, string $reason, int $userId): void
    {
        DB::transaction(function () use ($due, $amount, $reason, $userId) {
            Apartment::query()->lockForUpdate()->findOrFail($due->apartment_id);
            $this->guard->lockAccount($due->apartment_id, $due->account_id);
            $locked = Due::where('apartment_id', $due->apartment_id)->lockForUpdate()->findOrFail($due->id);
            abort_unless($locked->account_id === $due->account_id, 409);
            $today = now('Europe/Istanbul')->toDateString();
            $cents = LateCompensationCalculator::cents($amount);
            $balance = $this->calculator->balance($locked, $today);
            if ($locked->is_opening || $cents <= 0 || $cents > $balance['remaining_compensation']) {
                throw ValidationException::withMessages(['waiver_amount' => 'Vazgeçilecek tutar, tahsil edilmemiş gecikme tazminatını aşamaz.']);
            }
            if ($locked->allocations()->whereHas('payment', fn ($query) => $query->whereDate('payment_date', '>', $today))->exists()) {
                throw ValidationException::withMessages(['waiver_amount' => 'İleri tarihli tahsilat tahsisi bulunan borçta vazgeçme kararı kaydedilemez.']);
            }
            DB::table('late_compensation_waivers')->insert([
                'due_id' => $locked->id, 'amount' => LateCompensationCalculator::money($cents),
                'effective_on' => $today, 'created_at' => now(), 'reason' => $reason, 'created_by' => $userId,
            ]);
        });
    }

    public function validateHistory(Due $due, string $from): void
    {
        $dates = DB::table('late_compensation_waivers')->where('due_id', $due->id)
            ->where('effective_on', '>=', $from)->distinct()->pluck('effective_on');
        foreach ($dates as $date) {
            $balance = $this->calculator->balance($due, $date);
            if ($balance['paid_compensation'] + $balance['waived_compensation'] > $balance['accrued_compensation']) {
                throw ValidationException::withMessages(['allocations' => 'Yeniden hesaplama, kaydedilmiş bir gecikme tazminatından vazgeçme kararıyla çakışıyor.']);
            }
        }
    }
}
