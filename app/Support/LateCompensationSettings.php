<?php

namespace App\Support;

use App\Models\Apartment;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LateCompensationSettings
{
    // Called inside the apartment update transaction while holding the apartment lock.
    public function save(Apartment $apartment, array $input, int $userId, ?string $initialStart = null): void
    {
        $active = (bool) ($input['is_active'] ?? false);
        $rate = $input['monthly_rate'] ?? null;
        $latest = $apartment->lateCompensationPolicies()->latest('effective_from')->first();

        if ($latest === null && ! $active && $rate === null && empty($input['starts_on'])) {
            return;
        }

        if ($rate === null) {
            throw ValidationException::withMessages(['late_compensation.monthly_rate' => 'Aylık Gecikme Tazminatı oranını girin.']);
        }

        $today = now('Europe/Istanbul')->toDateString();
        if ($initialStart !== null) {
            $effective = $initialStart;
            $apartment->update(['late_compensation_starts_on' => $effective]);
            $existing = $apartment->lateCompensationPolicies()->whereDate('effective_from', $effective)->first();
            if ($existing !== null) {
                $existing->update(['is_active' => true, 'monthly_rate' => $rate, 'created_by' => $userId]);

                return;
            }
        } elseif ($latest === null) {
            $effective = $input['starts_on'] ?? null;
            if ($effective === null || $effective < $today) {
                throw ValidationException::withMessages(['late_compensation.starts_on' => 'Başlangıç tarihi bugün veya daha ileri bir tarih olmalıdır.']);
            }
            $apartment->update(['late_compensation_starts_on' => $effective]);
        } else {
            $effective = $input['effective_from'] ?? null;
            $current = $apartment->lateCompensationPolicies()->whereDate('effective_from', '<=', $today)->latest('effective_from')->first();
            if ($effective === null && $current && $current->is_active !== $active) {
                $effective = $today;
            }
            if ($effective === null && ! empty($input['include_open']) && $current?->is_active
                && BigDecimal::of($rate)->isEqualTo($current->monthly_rate)) {
                return;
            }
            $reference = $current ?? $latest;
            if ($effective === null && $reference->is_active === $active && BigDecimal::of($rate)->isEqualTo($reference->monthly_rate)) {
                return;
            }

            $earliest = max($today, $apartment->late_compensation_starts_on?->toDateString() ?? $today);
            if ($effective === null || $effective < $earliest) {
                throw ValidationException::withMessages(['late_compensation.effective_from' => 'Geçerlilik tarihi bugünden ve uygulama başlangıcından önce olamaz.']);
            }
            if (! $active) {
                $this->ensureNoSettledCompensationFrom($apartment, $effective);
            }

            $existing = $apartment->lateCompensationPolicies()->whereDate('effective_from', $effective)->first();
            if ($existing !== null) {
                if ($effective === $today && $existing->is_active !== $active) {
                    if (! DB::table('late_compensation_policy_switches')->where('apartment_id', $apartment->id)
                        ->where('effective_on', $today)->exists()) {
                        DB::table('late_compensation_policy_switches')->insert([
                            'apartment_id' => $apartment->id, 'effective_on' => $today, 'is_active' => $existing->is_active,
                            'created_by' => $existing->created_by ?? $userId, 'created_at' => $existing->created_at ?? now(),
                        ]);
                    }
                    DB::table('late_compensation_policy_switches')->insert([
                        'apartment_id' => $apartment->id, 'effective_on' => $today, 'is_active' => $active,
                        'created_by' => $userId, 'created_at' => now(),
                    ]);
                    $existing->update(['is_active' => $active]);

                    return;
                }
                if ($active && $existing->is_active && ! empty($input['include_open']) && BigDecimal::of($rate)->isEqualTo($existing->monthly_rate)) {
                    return;
                }

                throw ValidationException::withMessages(['late_compensation.effective_from' => 'Bu tarih için bir Gecikme Tazminatı politikası zaten kayıtlı.']);
            }
        }

        $apartment->lateCompensationPolicies()->create([
            'is_active' => $active,
            'monthly_rate' => $rate,
            'effective_from' => $effective,
            'created_by' => $userId,
        ]);
    }

    private function ensureNoSettledCompensationFrom(Apartment $apartment, string $effective): void
    {
        $apartment->accounts()->withTrashed()->orderBy('id')->lockForUpdate()->get(['id']);
        $collected = DB::table('payment_allocations as allocation')->join('payments as payment', 'payment.id', '=', 'allocation.payment_id')
            ->where('payment.apartment_id', $apartment->id)->whereDate('payment.payment_date', '>=', $effective)
            ->where('allocation.late_compensation_amount', '>', 0)->exists();
        $waived = DB::table('late_compensation_waivers as waiver')->join('dues as due', 'due.id', '=', 'waiver.due_id')
            ->where('due.apartment_id', $apartment->id)->where('waiver.effective_on', '>=', $effective)->exists();
        if ($collected || $waived) {
            throw ValidationException::withMessages([
                'late_compensation.effective_from' => 'Seçilen tarih veya sonrası için kaydedilmiş tazminat işlemi var. Pasif politikanın başlangıcını bu işlemlerden sonraki bir tarih olarak seçin.',
            ]);
        }
    }
}
