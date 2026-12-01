<?php

namespace App\Services;

use App\Models\Due;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LateCompensationWaivers
{
    public function __construct(private readonly LateCompensationCalculator $calculator) {}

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
