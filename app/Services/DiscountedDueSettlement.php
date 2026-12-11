<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Apartment;
use App\Models\Due;
use App\Models\Payment;
use App\Support\LateCompensationScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class DiscountedDueSettlement
{
    public function __construct(private readonly DueCollection $collection, private readonly DueCollectionGuard $guard) {}

    public function preview(Account $account, array $input, int $user): array
    {
        abort_unless(self::available(), 403);
        $date = $input['payment_date'];
        $ids = $input['due_ids'];
        $dues = Due::where('apartment_id', $account->apartment_id)->where('account_id', $account->id)
            ->whereKey($ids)->orderBy('due_date')->orderBy('id')->get();
        abort_unless($dues->count() === count($ids) && $account->type !== Account::TYPE_SUPPLIER, 404);
        $hasLater = Payment::where('apartment_id', $account->apartment_id)->where('account_id', $account->id)
            ->whereDate('payment_date', '>', $date)
            ->where(fn ($query) => $query->whereHas('allocationInstructions')->orWhereHas('allocations'))->exists()
            || DB::table('late_compensation_waivers')->whereIn('due_id', $ids)->where('effective_on', '>', $date)->exists();
        if ($hasLater) {
            $this->invalid('Seçilen tarihten sonra tahsis veya vazgeçme kaydı var. Bu kayıtları korumak için daha ileri bir ödeme tarihi seçin.');
        }

        $discount = LateCompensationCalculator::cents($input['discount_amount']);
        $left = $discount;
        $rows = [];
        foreach ($dues as $due) {
            $quote = $this->collection->quoteBreakdown($due, $date);
            if ($due->is_opening || $quote['principal'] !== LateCompensationCalculator::cents($due->remaining_amount) || $quote['total'] <= 0) {
                $this->invalid('Seçili borçların açık bakiyesi değişti veya seçilen tarihte kapatılamıyor.');
            }
            $waived = min($left, $quote['compensation']);
            $left -= $waived;
            $rows[] = ['due_id' => $due->id, 'principal' => $quote['principal'], 'compensation' => $quote['compensation'],
                'waived' => $waived, 'net' => $quote['total'] - $waived];
        }
        $net = array_sum(array_column($rows, 'net'));
        if ($discount <= 0 || $left !== 0 || $net <= 0) {
            $this->invalid('İndirim ödenmemiş gecikmeyi aşamaz ve tahsil edilecek tutar sıfırdan büyük olmalıdır.');
        }

        return [
            'rows' => $rows, 'net' => $net, 'discount' => $discount,
            'principal' => array_sum(array_column($rows, 'principal')),
            'compensation' => array_sum(array_column($rows, 'compensation')),
            'token' => hash_hmac('sha256', json_encode([$account->id, $user, $date, $rows, $input['discount_reason']], JSON_THROW_ON_ERROR), config('app.key')),
        ];
    }

    public function settle(Account $account, array $input, int $user): Payment
    {
        return DB::transaction(function () use ($account, $input, $user) {
            Apartment::query()->lockForUpdate()->findOrFail($account->apartment_id);
            $this->guard->lockAccount($account->apartment_id, $account->id);
            Due::where('apartment_id', $account->apartment_id)->where('account_id', $account->id)
                ->whereKey($input['due_ids'])->orderBy('id')->lockForUpdate()->get();
            $preview = $this->preview($account, $input, $user);
            if (! hash_equals($preview['token'], $input['discount_preview_token'])
                || LateCompensationCalculator::cents($input['amount']) !== $preview['net']) {
                $this->invalid('Tahsilat tutarı veya borçlar değişti. Önizlemeyi yenileyip tam tutarı onaylayın.');
            }
            $payment = $this->collection->record($account->apartment_id, $account->id, $preview['net'], $input,
                $input['description'] ?? 'İndirimli toplu tahsilat');
            $allocations = [];
            foreach ($preview['rows'] as $row) {
                if ($row['waived'] > 0) {
                    DB::table('late_compensation_waivers')->insert([
                        'due_id' => $row['due_id'], 'amount' => LateCompensationCalculator::money($row['waived']),
                        'effective_on' => $input['payment_date'], 'created_at' => now(), 'created_by' => $user,
                        'reason' => $input['discount_reason'], 'settlement_payment_id' => $payment->id,
                    ]);
                }
                if ($row['net'] > 0) {
                    $allocations[] = ['due_id' => $row['due_id'], 'amount' => LateCompensationCalculator::money($row['net'])];
                }
            }
            $this->collection->manual($account->apartment_id, $account->id, [$payment->id], $allocations);
            foreach (Due::where('apartment_id', $account->apartment_id)->where('account_id', $account->id)->whereKey($input['due_ids'])->get() as $due) {
                if ($this->collection->quote($due, $input['payment_date']) !== 0) {
                    $this->invalid('Seçili borçlar tam olarak kapanmadı. Tahsilat ve indirim geri alındı.');
                }
            }

            return $payment;
        });
    }

    public static function linked(int $paymentId): bool
    {
        return self::hasStorage() && DB::table('late_compensation_waivers')->where('settlement_payment_id', $paymentId)->exists();
    }

    public static function available(): bool
    {
        return app(LateCompensationScope::class)->previewEnabled() && self::hasStorage();
    }

    public static function hasStorage(): bool
    {
        return once(fn () => Schema::hasColumn('late_compensation_waivers', 'settlement_payment_id'));
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['discount_amount' => $message]);
    }
}
