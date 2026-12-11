<?php

namespace App\Services;

use App\Models\AccountTransaction;
use App\Models\Apartment;
use App\Models\CashTransaction;
use App\Models\Due;
use App\Models\Expense;
use App\Models\Payment;
use App\Support\DueProductionSource;
use App\Support\LateCompensationScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LateCompensationEnrollment
{
    public function __construct(private readonly LateCompensationScope $scope) {}

    public function firstActivation(Apartment $apartment): bool
    {
        return ! $apartment->lateCompensationPolicies()->where('is_active', true)->exists()
            && ! DB::table('late_compensation_policy_switches')->where('apartment_id', $apartment->id)->where('is_active', true)->exists()
            && ! DB::table('late_compensation_enrollments')->where('apartment_id', $apartment->id)->exists()
            && ! Due::withTrashed()->where('apartment_id', $apartment->id)->where('late_compensation_applies', true)->exists();
    }

    public function initialBoundary(Apartment $apartment): array
    {
        $today = now('Europe/Istanbul')->toDateString();
        $rows = $this->openDues($apartment)->keyBy('id')->map(function (Due $due) use ($apartment, $today) {
            [, $issue] = $this->openingBalance($due, $today);
            $reason = $this->exclusion($due) ?? $issue;
            $floor = null;
            if ($reason === null) {
                $floor = $this->historicalFloor($due, $apartment);
            }

            return [
                'account' => $due->account_id, 'floor' => $floor, 'reason' => $reason,
                'first_relevant_date' => $floor !== null ? max($floor, $due->due_date->toDateString()) : null,
            ];
        });
        $accounts = $rows->whereNull('reason')->pluck('account')->unique()->values();
        $lastPayment = Payment::where('apartment_id', $apartment->id)->whereIn('account_id', $accounts)->max('payment_date');
        $firstVerifiedFloor = $rows->pluck('floor')->filter()->min();
        $earliest = $lastPayment !== null
            ? LateCompensationCalculator::day($lastPayment)->addDay()->toDateString()
            : min($today, $rows->pluck('first_relevant_date')->filter()->min() ?? $today);
        if ($firstVerifiedFloor === null) {
            $earliest = $lastPayment === null ? null : max($today, $earliest);
        }
        return [
            'earliest' => $this->initialPolicyFloor($apartment, $earliest),
            'rows' => $rows,
        ];
    }

    public function initialPolicyFloor(Apartment $apartment, ?string $earliest = null): string
    {
        $openingDate = $apartment->account_opening_date?->toDateString();
        $latestPassiveDate = $apartment->lateCompensationPolicies()->latest('effective_from')->first()?->effective_from->toDateString();
        if ($earliest === null) {
            $earliest = $latestPassiveDate === null && $this->hasNoFinancialActivity($apartment)
                ? ($openingDate ?? $apartment->created_at->toDateString())
                : now('Europe/Istanbul')->toDateString();
        }

        return max($earliest, $openingDate ?? $earliest, $latestPassiveDate ?? $earliest);
    }

    private function hasNoFinancialActivity(Apartment $apartment): bool
    {
        return ! Payment::where('apartment_id', $apartment->id)->exists()
            && ! Due::where('apartment_id', $apartment->id)->exists()
            && ! AccountTransaction::where('apartment_id', $apartment->id)->exists()
            && ! CashTransaction::where('apartment_id', $apartment->id)
                ->where(function ($query) {
                    $query->whereNull('description')
                        ->orWhere('description', '!=', 'Açılış bakiyesi')
                        ->orWhereNotNull('account_id')
                        ->orWhereNotNull('payment_id')
                        ->orWhereNotNull('expense_id');
                })
                ->exists()
            && ! Expense::where('apartment_id', $apartment->id)->exists();
    }

    public function preview(Apartment $apartment, array $input, ?array $initial = null): array
    {
        if (empty($input['is_active'])) {
            throw ValidationException::withMessages([
                'late_compensation.include_open' => 'Açık borçları kapsama almak için Gecikme Tazminatını etkinleştirin.',
            ]);
        }
        $today = now('Europe/Istanbul')->toDateString();
        $original = $apartment->late_compensation_starts_on?->toDateString();
        $initial ??= $this->firstActivation($apartment) ? $this->initialBoundary($apartment) : null;
        $start = $initial !== null ? $this->initialStart($input, $initial['earliest'])
            : ($original ? ($input['effective_from'] ?? $today) : ($input['starts_on'] ?? null));
        if ($start === null || ($initial === null && $start < max($today, $original ?? $today))) {
            throw ValidationException::withMessages(['late_compensation.effective_from' => 'Önizleme için geçerli bir uygulama tarihi girin.']);
        }

        $rows = [];
        foreach ($this->openDues($apartment) as $due) {
            $first = $initial['rows'][$due->id] ?? null;
            $reason = $first !== null ? $first['reason'] : $this->exclusion($due);
            $floor = $first['floor'] ?? null;
            $dueDate = $due->due_date?->toDateString();
            if ($reason === null && $dueDate !== null && $dueDate < $start) {
                $reason = 'Seçili tarihten önce';
            }
            if ($start < $today && $reason === null && $floor === null) {
                $reason = str_contains((string) $due->description, '[Devir:')
                    ? 'Borç devrinin tarihi doğrulanamıyor.'
                    : 'Borcun kayıt tarihi ve cari ana para geçmişi doğrulanamıyor.';
            }
            $dueStart = $initial !== null && $start < $today && $floor !== null ? max($start, $floor) : $start;
            [$principal, $issue] = $this->openingBalance($due, $dueStart);

            $rows[] = [
                'id' => $due->id, 'label' => $due->reference_number ?: $due->id, 'account' => $due->account_id,
                'principal' => LateCompensationCalculator::money($principal), 'reason' => $reason ?? $issue, 'starts_on' => $dueStart,
                'description' => $due->description, 'due_date' => $dueDate,
                'accrual_starts_on' => $due->due_date ? max($dueStart, $due->due_date->copy()->addDay()->toDateString()) : null,
            ];
        }

        return ['start' => $start, 'rows' => $rows];
    }

    public function initialStart(array $input, string $earliest): string
    {
        $start = $input['starts_on'] ?? null;
        if ($start === null || $start < $earliest) {
            throw ValidationException::withMessages([
                'late_compensation.starts_on' => 'Güvenli başlangıç tarihi '.$earliest.'. Açık borçlar için önizlemeyi yeniden oluşturun.',
            ]);
        }

        return $start;
    }

    public function protectInitialHistory(Apartment $apartment, array $preview): void
    {
        $accounts = collect($preview['rows'])->whereNull('reason')->pluck('account')->unique();
        if (Payment::where('apartment_id', $apartment->id)->whereIn('account_id', $accounts)
            ->whereDate('payment_date', '>=', $preview['start'])->exists()) {
            throw ValidationException::withMessages(['late_compensation.include_open' =>
                'Seçilen tarihte veya sonrasında tahsilat bulundu. Finansal kayıtlar korunuyor. Önizlemeyi yeniden oluşturun.']);
        }
    }

    public function enroll(Apartment $apartment, array $preview, int $userId, bool $initial = false): void
    {
        $eligible = collect($preview['rows'])->whereNull('reason');
        if ($eligible->isEmpty()) {
            return;
        }
        $id = DB::table('late_compensation_enrollments')->insertGetId([
            'apartment_id' => $apartment->id, 'starts_on' => $preview['start'],
            'created_by' => $userId, 'created_at' => now(),
        ]);
        foreach ($eligible->chunk(500) as $chunk) {
            DB::table('late_compensation_enrollment_items')->insert($chunk->map(fn ($row) => [
                'enrollment_id' => $id, 'due_id' => $row['id'], 'opening_principal' => $row['principal'],
                'due_reference' => (string) $row['label'],
            ])->values()->all());
        }
        foreach ($eligible->groupBy('account')->sortKeys() as $account => $rows) {
            foreach ($rows->groupBy('starts_on') as $start => $dueRows) {
                Due::where('apartment_id', $apartment->id)->where('account_id', $account)->whereIn('id', $dueRows->pluck('id'))->update([
                    'late_compensation_applies' => true,
                    'late_compensation_starts_on' => $start,
                ]);
            }
            if (! $initial) {
                app(DueCollectionReplay::class)->run($apartment->id, (int) $account, $preview['start']);
            }
        }
    }

    public function cancel(Apartment $apartment, int $id, int $userId): void
    {
        DB::transaction(function () use ($apartment, $id, $userId) {
            Apartment::query()->lockForUpdate()->findOrFail($apartment->id);
            $apartment->accounts()->withTrashed()->orderBy('id')->lockForUpdate()->get(['id']);
            $history = DB::table('late_compensation_enrollments')->where('apartment_id', $apartment->id)->lockForUpdate()->find($id);
            abort_unless($history, 404);
            if ($history->cancelled_at !== null) {
                return;
            }
            $ids = DB::table('late_compensation_enrollment_items')->where('enrollment_id', $id)->pluck('due_id');
            $dues = Due::where('apartment_id', $apartment->id)->whereKey($ids->all())->orderBy('id')->lockForUpdate()->get();
            if ($dues->count() !== $ids->count() || $dues->contains(fn (Due $due) =>
                ! $due->late_compensation_applies || $due->late_compensation_starts_on === null
                || $due->late_compensation_starts_on->toDateString() < $history->starts_on
                || $due->allocations()->where(fn ($query) => $query->where('late_compensation_amount', '>', 0)
                    ->orWhereHas('payment', fn ($payment) => $payment->whereDate('payment_date', '>=', $history->starts_on)))->exists()
                || DB::table('late_compensation_waivers')->where('due_id', $due->id)->exists())) {
                throw ValidationException::withMessages(['late_compensation_enrollment' => 'Borç veya tahsilat geçmişi değişmiş. Bu işlemi otomatik iptal edemezsiniz.']);
            }
            Due::where('apartment_id', $apartment->id)->whereKey($ids->all())
                ->update(['late_compensation_applies' => false, 'late_compensation_starts_on' => null]);
            DB::table('late_compensation_enrollments')->where('id', $id)
                ->update(['cancelled_by' => $userId, 'cancelled_at' => now()]);
        });
    }

    private function openDues(Apartment $apartment)
    {
        return Due::where('apartment_id', $apartment->id)->where('remaining_amount', '>', 0)
            ->whereNotIn('status', ['paid'])->where('late_compensation_applies', false)
            ->with(['batch', 'allocations.payment', 'account', 'transactions'])->orderBy('id')->get();
    }

    private function exclusion(Due $due): ?string
    {
        $source = DueProductionSource::forRecordedDue($due);

        return match (true) {
            $due->is_opening => 'Açılış kaydı kapsam dışında.',
            $source === null && ! $this->scope->allowsUnknownSource($due->due_type, $due->category_id) => 'Bu borç türünde kaynak kısıtlaması var ve üretim kaynağı doğrulanamıyor.',
            $source !== null && ! $this->scope->allows($source, $due->due_type, $due->category_id) => 'Merkezi uygulama kapsamı dışında.',
            default => null,
        };
    }

    private function historicalFloor(Due $due, Apartment $apartment): ?string
    {
        if (! $due->account || $due->account->apartment_id !== $apartment->id
            || ($due->collection_account_since === null && str_contains((string) $due->description, '[Devir:'))) {
            return null;
        }
        $debits = $due->transactions->where('type', 'debit');
        $debit = $debits->count() === 1 ? $debits->first() : null;
        if (! $debit?->transaction_date || $debit->account_id !== $due->account_id
            || $debit->apartment_id !== $apartment->id
            || LateCompensationCalculator::cents($debit->amount) !== LateCompensationCalculator::cents($due->amount)) {
            return null;
        }

        return max(
            $due->record_date->toDateString(),
            $debit->transaction_date->toDateString(),
            $due->account->account_opening_date?->toDateString() ?? '',
            $due->collection_account_since?->toDateString() ?? '',
        );
    }

    private function openingBalance(Due $due, string $start): array
    {
        if ($due->account_id === null || $due->due_date === null || $due->created_at === null) {
            return [0, 'Cari hesap, vade veya oluşturulma tarihi eksik.'];
        }
        if ($due->is_imported && ($due->created_at_manual === null || ! $due->transactions->contains(fn ($row) =>
            $row->type === 'debit' && $row->amount === $due->amount && $row->account_id === $due->account_id))) {
            return [0, 'İçe aktarılan borcun ana para geçmişi doğrulanamıyor.'];
        }
        $principal = LateCompensationCalculator::cents($due->amount);
        $paid = $prior = 0;
        foreach ($due->allocations as $allocation) {
            $payment = $allocation->payment;
            if (! $payment || $payment->apartment_id !== $due->apartment_id || $payment->account_id !== $due->account_id
                || ! $payment->payment_date || $allocation->expense_id !== null
                || LateCompensationCalculator::cents($allocation->amount) <= 0) {
                return [0, 'Tahsilat geçmişi doğrulanamıyor.'];
            }
            $applied = LateCompensationCalculator::cents($allocation->principal_amount);
            if ($payment->payment_date->toDateString() < $start) {
                $prior += $applied;
            }
            $paid += $applied;
        }
        if ($principal - $paid !== LateCompensationCalculator::cents($due->remaining_amount)) {
            return [0, 'Kalan ana para tahsis geçmişiyle uyuşmuyor.'];
        }

        return [$principal - $prior, null];
    }
}
