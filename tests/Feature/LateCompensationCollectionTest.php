<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Apartment;
use App\Models\CashBox;
use App\Models\CashTransaction;
use App\Models\Due;
use App\Models\DueBatch;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentAllocationInstruction;
use App\Services\LateCompensationCalculator;
use App\Services\LateCompensationEnrollment;
use App\Support\CurrentApartment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LateCompensationCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_discounted_full_settlement_records_real_cash_once_and_cancels_the_linked_waivers(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $first = $this->debt($apartment, $account);
        $second = $this->debt($apartment, $account);
        $outside = $this->debt($apartment, $account);
        $url = route('payments.discounted-settlement');
        $input = [
            'account_id' => $account->id, 'due_ids' => [$first->id, $second->id], 'payment_date' => '2026-11-20',
            'discount_amount' => '30.00', 'discount_reason' => 'Yönetim kararı', 'cash_box_id' => $cash->id,
        ];
        $this->get(route('accounts.show', $account))->assertOk()
            ->assertSeeInOrder(['Seçili Borçları Tahsil Et', 'Diğer tahsilat seçenekleri', 'İndirimli tam tahsilat']);
        $this->get(route('payments.create', ['account_id' => $account->id]))->assertOk()->assertDontSee('İndirimli tam tahsilat');
        $preview = $this->postJson($url, $input)->assertOk()->assertJsonPath('principal', 100000)
            ->assertJsonPath('compensation', 5000)->assertJsonPath('discount', 3000)->assertJsonPath('net', 102000);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('late_compensation_waivers', 0);
        $input['discount_preview_token'] = $preview->json('token');
        $this->postJson($url, $input + ['amount' => '1000.00'])->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);
        $this->postJson($url, $input + ['amount' => '1020.00'])->assertOk();
        $payment = Payment::sole();
        $this->assertSame('1020.00', $payment->amount);
        $this->assertSame('0.00', $payment->unallocated_amount);
        $this->assertSame('1020.00', CashTransaction::sole()->amount);
        $this->assertEquals(20, $payment->allocations()->sum('late_compensation_amount'));
        $this->assertDatabaseHas('late_compensation_waivers', ['settlement_payment_id' => $payment->id, 'due_id' => $first->id, 'amount' => 25]);
        $this->assertDatabaseHas('late_compensation_waivers', ['settlement_payment_id' => $payment->id, 'due_id' => $second->id, 'amount' => 5]);
        $this->get(route('payments.show', $payment))->assertOk()
            ->assertSee('href="'.route('dues.show', $first).'"', false)
            ->assertDontSeeText('Geri Al')
            ->assertDontSee('name="allocation_ids[]"', false)
            ->assertSeeText('Gecikme Tazminatı İndirimi')
            ->assertSeeText('Toplam indirim')
            ->assertSeeText('30,00 TL')
            ->assertSeeText('Yönetim kararı')
            ->assertDontSeeText('İşlem tarihi')
            ->assertDontSeeText('İşlemi yapan')
            ->assertSeeText('Tazminat indirimi 25,00 TL')
            ->assertSeeText('Tazminat indirimi 5,00 TL');
        $this->get(route('dues.show', $first))->assertOk()
            ->assertSeeText('25,00 TL')
            ->assertSee('href="'.route('payments.show', $payment).'"', false)
            ->assertSeeText('İlgili tahsilat');
        $this->assertSame('0.00', $first->fresh()->remaining_amount);
        $this->assertSame('0.00', $second->fresh()->remaining_amount);
        $this->assertSame('500.00', $outside->fresh()->remaining_amount);
        $this->postJson($url, $input + ['amount' => '1020.00'])->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
        $this->delete(route('payments.allocations.destroy', [$payment, $payment->allocations()->firstOrFail()]))
            ->assertSessionHasErrors('allocations');
        $this->assertDatabaseCount('late_compensation_waivers', 2);

        $this->delete(route('payments.destroy', $payment))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('late_compensation_waivers', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, CashTransaction::count());
        $this->assertSame(52500, app(\App\Services\DueCollection::class)->quote($first->fresh(), '2026-11-20'));
        $this->assertSame(52500, app(\App\Services\DueCollection::class)->quote($second->fresh(), '2026-11-20'));
    }

    public function test_backdated_planned_debts_accrue_from_each_due_date_within_the_apartment_policy(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $attributes = app(\App\Support\LateCompensationScope::class)->dueAttributes(
            $apartment, \App\Support\DueProductionSource::AidatPlan, 'aidat',
        );
        $this->assertTrue($attributes['late_compensation_applies']);
        $this->assertSame('2026-11-01', $attributes['late_compensation_starts_on']);

        $calculator = app(LateCompensationCalculator::class);
        foreach (['2026-10-25' => 5000, '2026-11-10' => 2500, '2026-11-15' => 1250] as $dueDate => $expected) {
            $due = $this->debt($apartment, $account, true, $dueDate, '2026-11-20');
            $due->update($attributes);
            $this->assertSame($expected, $calculator->balance($due, '2026-11-20')['remaining_compensation']);
        }
    }

    public function test_partial_payment_resumes_accrual_on_only_the_remaining_principal(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $this->getJson(route('dues.payment.create', [$due, 'payment_date' => '2026-11-15']))
            ->assertOk()->assertJsonPath('amount', '512.50')->assertJsonPath('principal', '500.00')
            ->assertJsonPath('compensation', '12.50');
        $this->get(route('dues.payment.create', [$due, 'payment_date' => '2026-11-15']))
            ->assertRedirect(route('dues.show', $due));
        $this->getJson(route('dues.payment.create', [$due, 'payment_date' => '2026-11-10']))
            ->assertOk()->assertJsonPath('compensation', '0.00')->assertJsonPath('amount', '500.00');
        $this->post(route('dues.payment.store', $due), $this->input($cash, '500.00'))->assertSessionHasNoErrors();
        $allocation = PaymentAllocation::sole();
        $this->assertSame('487.50', $allocation->principal_amount);
        $this->assertSame('12.50', $allocation->late_compensation_amount);
        $this->assertSame('12.50', $due->fresh()->remaining_amount);
        $this->assertSame('500.00', $due->fresh()->amount);
        $this->assertSame('manual', $allocation->instruction->mode);
        $this->assertSame('500.00', $allocation->instruction->items()->sole()->requested_amount);

        $calculator = app(LateCompensationCalculator::class);
        $this->assertSame(0, $calculator->balance($due->fresh(), '2026-11-15')['remaining_compensation']);
        $this->assertSame(6, $calculator->balance($due->fresh(), '2026-11-16')['remaining_compensation']);
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00'));
        $this->get(route('dues.show', $due))->assertOk()->assertSeeInOrder([
            'Tutar', '512,50 TL', 'Ana Para', '500,00 TL', 'Gecikme Tazminatı', '12,50 TL',
            'Tahsil Edilen', '500,00 TL', 'Ana Tahsilat', '487,50 TL', 'Gecikme Tahsilatı', '12,50 TL',
            'Kalan', '12,50 TL', 'Ana Para', '12,50 TL', 'Gecikme Tazminatı', '0,00 TL',
        ]);
        $this->travelTo(Carbon::parse('2026-11-16 12:00:00'));
        $this->get(route('dues.show', $due))->assertOk()->assertSeeInOrder([
            'Tutar', '512,56 TL', 'Ana Para', '500,00 TL', 'Gecikme Tazminatı', '12,56 TL',
            'Kalan', '12,56 TL', 'Ana Para', '12,50 TL', 'Gecikme Tazminatı', '0,06 TL',
        ]);
        $this->get(route('dues.index', ['status' => 'partial']))->assertOk()
            ->assertSeeTextInOrder(['512,56 TL', 'Gecikme 12,56 TL', '12,56 TL']);
    }

    public function test_payment_quote_without_compensation_returns_the_principal_only(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $due = $this->debt($apartment, $account, false);
        $this->getJson(route('dues.payment.create', $due))->assertOk()
            ->assertJsonPath('amount', '500.00')->assertJsonPath('principal', '500.00')
            ->assertJsonPath('compensation', '0.00')->assertJsonPath('tracked', false);
    }

    public function test_account_debt_list_and_debt_details_use_the_shared_payment_modal(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $tracked = $this->debt($apartment, $account);
        $ordinary = $this->debt($apartment, $account, false);
        $trackedUrl = 'data-quote-url="'.e(route('dues.payment.create', $tracked)).'"';
        $ordinaryUrl = 'data-quote-url="'.e(route('dues.payment.create', $ordinary)).'"';

        $this->get(route('dues.index', ['from' => 'menu']))->assertOk()
            ->assertSee($trackedUrl, false)->assertDontSee($ordinaryUrl, false)
            ->assertSee('Gecikme 25,00 TL')->assertSee('Kalan 525,00 TL')->assertDontSee('Ana Para 500,00 TL')
            ->assertSee('onclick="openDuePaymentModal(this)"', false)->assertDontSee('window.location.assign(', false);
        $this->get(route('accounts.show', $account))->assertOk()
            ->assertSee($trackedUrl, false)->assertDontSee($ordinaryUrl, false)
            ->assertSee('onclick="openDuePaymentModal(this)"', false)
            ->assertSee('window.openDuePaymentModal = trigger', false)
            ->assertDontSee('function openDuePaymentModal(dueId', false);
        $this->get(route('dues.show', $tracked))->assertOk()
            ->assertSee($trackedUrl, false)->assertSee('onclick="openDuePaymentModal(this)"', false)
            ->assertSeeInOrder(['Tutar', '525,00 TL', 'Ana Para', '500,00 TL', 'Gecikme Tazminatı', '25,00 TL',
                'Tahsil Edilen', '0,00 TL', 'Kalan', '525,00 TL', 'Ana Para', '500,00 TL', 'Gecikme Tazminatı', '25,00 TL'])
            ->assertDontSee('Toplam ödenecek')
            ->assertSee('id="due-payment-breakdown"', false)
            ->assertSee('name="full_payment" value="1" disabled', false)
            ->assertDontSee('window.location.assign(', false);
        $this->get(route('dues.show', $ordinary))->assertOk()
            ->assertSeeInOrder(['Tutar', '500,00 TL', 'Tahsil Edilen', '0,00 TL', 'Kalan', '500,00 TL'])
            ->assertDontSee('İlk Borç')->assertDontSeeText('Ana Para');
    }

    public function test_payment_amount_suggestion_includes_unpaid_compensation_at_the_payment_date(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);

        $this->get(route('payments.create', ['account_id' => $account->id]))->assertOk()
            ->assertSee('value="525.00" required', false)->assertSee('525,00 TL');
        $this->getJson(route('payments.amount-suggestion', ['account_id' => $account->id, 'payment_date' => '2026-11-10']))
            ->assertOk()->assertJsonPath('amount', '500.00');
        $this->getJson(route('payments.amount-suggestion', ['account_id' => $account->id, 'payment_date' => '2026-11-15']))
            ->assertOk()->assertJsonPath('amount', '512.50');

        $this->post(route('dues.payment.store', $due), $this->input($cash, '100.00'))->assertSessionHasNoErrors();
        $this->getJson(route('payments.amount-suggestion', ['account_id' => $account->id, 'payment_date' => '2026-11-15']))
            ->assertOk()->assertJsonPath('amount', '412.50');
    }

    public function test_full_payment_closes_ledger_with_one_payment_and_one_cash_entry(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $this->get(route('accounts.show', $account))->assertOk()
            ->assertSeeTextInOrder(['Borç', '525,00 TL', 'Ana Para', '500,00 TL', 'Gecikme Tazminatı', '25,00 TL',
                'Alacak', '0,00 TL', 'Bakiye', '525,00 TL', 'Ana Para', '500,00 TL (B)', 'Gecikme Tazminatı', '25,00 TL'])
            ->assertDontSeeText('Gecikme Tahsilatı');
        $this->get(route('accounts.index'))->assertOk()
            ->assertSeeTextInOrder(['525,00 TL', '0,00 TL', '525,00 TL', '(B)'])
            ->assertDontSeeText('Bekleyen gecikme')
            ->assertDontSeeText('Tahsil edilen gecikme');
        $this->post(route('dues.payment.store', $due), $this->input($cash, '512.50'))->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $allocation = $payment->allocations()->sole();
        $this->assertSame('500.00', $allocation->principal_amount);
        $this->assertSame('12.50', $allocation->late_compensation_amount);
        $this->assertSame('12.50', $allocation->lateCompensationTransaction->amount);
        $this->assertSame('debit', $allocation->lateCompensationTransaction->type);
        $reference = sprintf('GCT-%s-26-%05d', $apartment->code, $allocation->lateCompensationTransaction->id);
        $movementUrl = route('ledger.late-compensation.show', $allocation->lateCompensationTransaction);
        $this->get(route('ledger.index', ['kind' => 'charges']))->assertOk()
            ->assertSeeText($reference)
            ->assertSee('href="'.$movementUrl.'"', false);
        $this->get($movementUrl)->assertOk()
            ->assertSeeTextInOrder([$reference, 'Tahsil edilen gecikme tazminatı', '12,50 TL'])
            ->assertSeeText($due->reference_number)
            ->assertSee('href="'.route('dues.show', $due).'"', false)
            ->assertSee('href="'.route('payments.show', $payment).'#payment-allocations"', false);
        $this->get(route('cash.show', $payment->cashTransactions()->sole()))->assertOk()
            ->assertSeeTextInOrder(['Kasa Hareketi', 'Gelir', '512,50 TL', 'Tahsilatı Görüntüle'])
            ->assertSee('href="'.route('payments.show', $payment).'"', false);
        $this->get(route('ledger.late-compensation.show', $due->transactions()->sole()))->assertNotFound();
        $this->get(route('ledger.index', ['kind' => 'receipts']))->assertOk()
            ->assertSee('href="'.route('payments.show', $payment).'"', false)
            ->assertDontSee('href="'.route('cash.show', $payment->cashTransactions()->sole()).'"', false)
            ->assertDontSeeText('Tam Tahsis');
        $this->get(route('payments.show', $payment))->assertOk()
            ->assertSee('id="payment-allocations"', false)
            ->assertSeeText('Gecikme Tazminatı 12,50 TL');
        $this->get(route('accounts.show', $account))->assertOk()
            ->assertSeeTextInOrder(['Borç', '512,50 TL', 'Ana Para', '500,00 TL', 'Gecikme Tazminatı', '12,50 TL',
                'Alacak', '512,50 TL', 'Ana Tahsilat', '500,00 TL', 'Gecikme Tahsilatı', '12,50 TL', 'Bakiye', '0,00 TL'])
            ->assertDontSeeText('Bekleyen gecikme')
            ->assertSee('href="'.$movementUrl.'"', false);
        $this->get(route('accounts.statement', [$account, 'date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
            ->assertOk()->assertSee('href="'.$movementUrl.'"', false);
        $this->get(route('accounts.index'))->assertOk()
            ->assertSeeTextInOrder(['512,50 TL', '512,50 TL', '0,00 TL'])
            ->assertDontSeeText('Tahsil edilen gecikme')
            ->assertDontSeeText('Bekleyen gecikme');
        $this->assertSame('512.50', $payment->cashTransactions()->sole()->amount);
        $this->assertDatabaseCount('cash_transactions', 1);
        $this->assertDatabaseCount('dues', 1);
        $this->assertSame('paid', $due->fresh()->status);
        $this->get(route('dues.index', ['status' => 'paid']))->assertOk()
            ->assertSeeTextInOrder(['512,50 TL', 'Gecikme 12,50 TL', 'Ödendi']);
        $this->assertSame(0.0, $account->fresh()->ledger_balance);
        $this->assertSame(1250, app(LateCompensationCalculator::class)->balance($due, '2026-11-27')['accrued_compensation']);
    }

    public function test_same_day_payments_do_not_reaccrue_and_compensation_only_does_not_reduce_principal(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        foreach (['5.00', '10.00'] as $amount) {
            $this->post(route('dues.payment.store', $due), $this->input($cash, $amount))->assertSessionHasNoErrors();
        }
        $parts = PaymentAllocation::orderBy('id')->get();
        $this->assertSame(['5.00', '7.50'], $parts->pluck('late_compensation_amount')->all());
        $this->assertSame(['0.00', '2.50'], $parts->pluck('principal_amount')->all());
        $this->assertSame('497.50', $due->fresh()->remaining_amount);
    }

    public function test_rate_changes_pauses_start_dates_and_legacy_allocations_follow_the_payment_date(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $due->update(['late_compensation_starts_on' => '2026-11-12']);
        foreach ([['2026-11-13', false, 15], ['2026-11-15', true, 6]] as [$date, $active, $rate]) {
            $apartment->lateCompensationPolicies()->create(['effective_from' => $date, 'is_active' => $active, 'monthly_rate' => $rate]);
        }
        $legacy = Payment::create(['apartment_id' => $apartment->id, 'account_id' => $account->id,
            'amount' => 100, 'unallocated_amount' => 0, 'payment_date' => '2026-11-10']);
        $legacy->allocations()->create(['due_id' => $due->id, 'amount' => 100]);
        $due->update(['remaining_amount' => 400]);

        $calculator = app(LateCompensationCalculator::class);
        $this->assertSame(0, $calculator->balance($due, '2026-11-09')['accrued_compensation']);
        $this->assertSame(0, $calculator->balance($due, '2026-11-10')['accrued_compensation']);
        $this->assertSame(200, $calculator->balance($due, '2026-11-14')['accrued_compensation']);
        $this->assertSame(360, $calculator->balance($due, '2026-11-16')['accrued_compensation']);
    }

    public function test_on_time_payments_have_no_compensation_and_sub_cent_accrual_is_rounded_once(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $this->post(route('dues.payment.store', $due), $this->input($cash, '100.00', '2026-11-09'))->assertSessionHasNoErrors();
        $this->post(route('dues.payment.store', $due), $this->input($cash, '399.00', '2026-11-10'))->assertSessionHasNoErrors();
        $this->assertSame(['0.00', '0.00'], PaymentAllocation::orderBy('id')->pluck('late_compensation_amount')->all());
        $this->assertDatabaseCount('account_transactions', 3);
        $this->assertSame('1.00', $due->fresh()->remaining_amount);
        $calculator = app(LateCompensationCalculator::class);
        $this->assertSame(1, $calculator->balance($due, '2026-11-11')['accrued_compensation']);
        $this->assertSame(1, $calculator->balance($due, '2026-11-12')['accrued_compensation']);
    }

    public function test_fifo_uses_vade_order_and_does_not_allocate_to_debt_created_after_payment(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $older = $this->debt($apartment, $account);
        $next = $this->debt($apartment, $account, false, '2026-11-11');
        $future = $this->debt($apartment, $account, true, '2026-11-08', '2026-11-16');

        $this->post(route('payments.store'), $this->input($cash, '545.00') + [
            'account_id' => $account->id, 'action' => 'auto_allocate',
        ])->assertSessionHasNoErrors();

        $parts = PaymentAllocation::orderBy('id')->get();
        $this->assertSame([$older->id, $next->id], $parts->pluck('due_id')->all());
        $this->assertSame(['512.50', '32.50'], $parts->pluck('amount')->all());
        $this->assertSame('0.00', $parts[1]->late_compensation_amount);
        $this->assertSame('fifo', PaymentAllocationInstruction::sole()->mode);
        $this->assertSame('500.00', $future->fresh()->remaining_amount);
    }

    public function test_manual_combined_failure_rolls_back_every_record_and_rejects_foreign_targets(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $other = $this->debt($apartment, $account, false);
        $this->postJson(route('payments.store'), $this->input($cash, '601.00') + [
            'account_id' => $account->id, 'action' => 'fifo_popup',
            'allocations' => [['due_id' => $due->id, 'amount' => 100], ['due_id' => $other->id, 'amount' => 501]],
        ])->assertUnprocessable()->assertJsonValidationErrors('allocations');

        $foreign = Apartment::factory()->create();
        $foreignAccount = $foreign->accounts()->create(['type' => 'owner', 'name' => 'Diğer']);
        $foreignDue = $this->debt($foreign, $foreignAccount);
        $this->postJson(route('payments.store'), $this->input($cash, '100.00') + [
            'account_id' => $account->id, 'action' => 'fifo_popup',
            'allocations' => [['due_id' => $foreignDue->id, 'amount' => 100]],
        ])->assertUnprocessable()->assertJsonValidationErrors('allocations.0.due_id');

        foreach (['payments', 'cash_transactions', 'payment_allocations', 'payment_allocation_instructions'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('account_transactions', 3);
        $this->assertSame('500.00', $due->fresh()->remaining_amount);
    }

    public function test_late_allocations_use_original_payment_date_and_financial_edits_replay(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $input = $this->input($cash, '100.00') + ['account_id' => $account->id, 'action' => 'save'];
        $this->post(route('payments.store'), $input)->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->get(route('payments.allocations.create', $payment))
            ->assertOk()->assertSee('Oluşturulma Tarihi')->assertSee('Son Ödeme 10.11.2026')
            ->assertSee('<dialog id="allocation-confirmation"', false);
        $rows = [['due_id' => $due->id, 'amount' => 100]];
        $preview = $this->postJson(route('accounts.payments.multi-allocate.preview', $account), [
            'payment_ids' => [$payment->id], 'allocations' => $rows,
        ])->assertOk()->assertJsonPath('payments.0.compensation', 1250);

        $this->post(route('payments.allocations.store', $payment), [
            'allocations' => [['due_id' => $due->id, 'amount' => 90]], 'preview_hash' => $preview->json('hash'),
        ])->assertSessionHasErrors('allocations');
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->post(route('payments.allocations.store', $payment), ['allocations' => $rows, 'preview_hash' => $preview->json('hash')])
            ->assertSessionHasNoErrors();
        $this->assertSame('12.50', PaymentAllocation::sole()->late_compensation_amount);

        $this->post(route('dues.payment.store', $due), $this->input($cash, '25.00', '2026-11-14'))
            ->assertSessionHasNoErrors();
        $this->assertSame('387.43', $due->fresh()->remaining_amount);
        $this->put(route('payments.update', $payment), $this->input($cash, '80.00', '2026-11-16'))
            ->assertSessionHasNoErrors();
        $this->assertSame('80.00', $payment->cashTransactions()->sole()->amount);
        $this->assertSame('2026-11-16', $payment->fresh()->payment_date->toDateString());
        $this->delete(route('cash.destroy', $payment->cashTransactions()->sole()))->assertSessionHasErrors('allocations');
        $this->delete(route('payments.destroy', $payment))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(1, CashTransaction::count());
        $this->assertSame('485.00', $due->fresh()->remaining_amount);
    }

    public function test_six_month_old_payment_moves_fifo_and_replay_is_repeatable(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $first = $this->debt($apartment, $account, true, '2026-05-10', '2026-05-01');
        $second = $this->debt($apartment, $account, true, '2026-05-11', '2026-05-01');
        $this->post(route('payments.store'), $this->input($cash, '500.00', '2026-06-15') + [
            'account_id' => $account->id, 'action' => 'auto_allocate',
        ])->assertSessionHasNoErrors();
        $fifo = Payment::sole();
        $cashId = $fifo->cashTransactions()->sole()->id;
        $this->assertSame($first->id, $fifo->allocations()->sole()->due_id);
        $this->getJson(route('payments.preview-allocations', [
            'account_id' => $account->id, 'payment_date' => '2026-05-20', 'amount' => 500,
        ]))->assertJsonPath('dues.0.id', $first->id);
        $this->post(route('dues.payment.store', $first), $this->input($cash, '500.00', '2026-05-20'))
            ->assertSessionHasNoErrors();
        $this->assertSame($second->id, $fifo->allocations()->sole()->due_id);
        $this->assertSame($cashId, $fifo->cashTransactions()->sole()->id);
        $this->assertSame('500.00', $fifo->fresh()->amount);
        $this->assertSame(0.0, $account->fresh()->ledger_balance);
        app(\App\Services\DueCollectionReplay::class)->run($apartment->id, $account->id, '2026-05-20');
        $this->assertSame($second->id, $fifo->allocations()->sole()->due_id);
        $this->assertSame($cashId, $fifo->cashTransactions()->sole()->id);
        $this->assertDatabaseCount('payment_allocations', 2);
        $this->assertDatabaseCount('account_transactions', 4);
    }

    public function test_manual_target_is_capped_and_removal_does_not_change_gross_or_cash(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $other = $this->debt($apartment, $account);
        $this->post(route('dues.payment.store', $due), $this->input($cash, '500.00'))->assertSessionHasNoErrors();
        $later = Payment::sole();
        $cashId = $later->cashTransactions()->sole()->id;
        $this->post(route('dues.payment.store', $due), $this->input($cash, '250.00', '2026-11-10'))->assertSessionHasNoErrors();
        $kept = $later->allocations()->sole();
        $this->assertSame($due->id, $kept->due_id);
        $this->assertSame('256.25', $kept->amount);
        $this->assertSame('243.75', $later->fresh()->unallocated_amount);
        $this->assertSame('500.00', $other->fresh()->remaining_amount);
        $this->delete(route('payments.allocations.destroy', [$later, $kept]))->assertSessionHasNoErrors();
        $this->assertSame('500.00', $later->fresh()->amount);
        $this->assertSame('500.00', $later->fresh()->unallocated_amount);
        $this->assertSame($cashId, $later->cashTransactions()->sole()->id);
        $this->assertSame('250.00', $due->fresh()->remaining_amount);
    }

    public function test_recent_movements_group_by_payment_and_statements_keep_individual_references(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $first = $this->debt($apartment, $account);
        $second = $this->debt($apartment, $account);
        $third = $this->debt($apartment, $account);
        $this->post(route('accounts.dues.bulk-pay', $account), [
            'due_ids' => [$first->id, $second->id], 'cash_box_id' => $cash->id,
            'payment_date' => '2026-11-15', 'expected_amount' => '1025.00',
        ])->assertSessionHasNoErrors();
        $firstPayment = Payment::sole();
        $this->post(route('dues.payment.store', $third), $this->input($cash, '512.50'))->assertSessionHasNoErrors();
        $thirdMovement = $third->allocations()->sole()->lateCompensationTransaction;
        $groupUrl = route('ledger.late-compensation.group', $firstPayment);

        $rows = $this->get(route('accounts.show', $account))->assertOk()
            ->assertSeeText('25,00 TL')
            ->assertSee('href="'.$groupUrl.'"', false)
            ->assertSee('href="'.route('ledger.late-compensation.show', $thirdMovement).'"', false)
            ->viewData('transactions');
        $this->assertCount(7, $rows);
        $ledger = $this->get(route('ledger.index', ['kind' => 'charges']))->assertOk()
            ->assertDontSee($groupUrl, false)->viewData('transactions');
        $this->assertSame(6, $ledger->total());
        $this->get($groupUrl)->assertOk()->assertSeeText('25,00 TL')
            ->assertSeeText($first->reference_number)->assertSeeText($second->reference_number)
            ->assertDontSeeText($third->reference_number);

        $compensationDescription = 'Gecikme Tazminatı ('.$third->reference_number.')';
        $dates = ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'];
        $statement = $this->get(route('accounts.statement', [$account, ...$dates]))->assertOk()
            ->assertSeeTextInOrder(['Gecikme Tazminatı', '('.$third->reference_number.')'])
            ->assertSeeTextInOrder(['('.$first->reference_number.')', '· Aidat'])
            ->assertSeeText($firstPayment->reference_number)->viewData('transactions');
        $this->assertSame(8, $statement->total());

        $this->grantPaidFeatures($apartment);
        $this->app->instance(\App\Support\PdfDownload::class, new class extends \App\Support\PdfDownload {
            public function response(string $view, array $data, string $filename, bool $landscape = false): \Symfony\Component\HttpFoundation\Response
            {
                return response()->view($view, $data);
            }
        });
        $this->get(route('accounts.statement.export', [$account, 'pdf', ...$dates]))->assertOk()
            ->assertSeeTextInOrder(['Gecikme Tazminatı', '('.$third->reference_number.')'])
            ->assertSeeText($firstPayment->reference_number);

        $excel = $this->get(route('accounts.statement.export', [$account, 'excel', ...$dates]))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'aidatcep-statement-');
        try {
            file_put_contents($path, $excel->getContent());
            $rows = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path)->getActiveSheet()->toArray(null, false, false, true);
            $this->assertSame(['Tarih', 'Açıklama', 'Borç', 'Alacak', 'Bakiye'], array_values($rows[6]));
            $this->assertTrue(collect($rows)->pluck('B')->contains($compensationDescription));
            $this->assertTrue(collect($rows)->pluck('B')->contains(fn ($text) => str_contains((string) $text, '('.$firstPayment->reference_number.')')));
        } finally {
            unlink($path);
        }
    }

    public function test_bulk_collection_uses_one_payment_and_quotes_each_debt_on_the_payment_date(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $first = $this->debt($apartment, $account);
        $second = $this->debt($apartment, $account, false);
        $this->get(route('accounts.show', $account))->assertOk()->assertSee('data-late-compensation="1"', false)
            ->assertSeeInOrder(['data-due-id="'.$first->id.'"', 'data-amount="525"'], false)
            ->assertSeeInOrder(['data-due-id="'.$second->id.'"', 'data-amount="500.00"'], false)
            ->assertSeeTextInOrder(['Tarih', $first->record_date->format('d.m.Y'), 'Vade 10.11.2026'])
            ->assertSeeTextInOrder(['525,00 TL', 'Gecikme 25,00 TL', '500,00 TL']);
        $this->getJson(route('payments.preview-allocations', [
            'account_id' => $account->id, 'amount' => '1012.50', 'payment_date' => '2026-11-15',
        ]))->assertOk()->assertJsonPath('dues.0.remaining_amount', 512.5);

        $input = ['due_ids' => [$first->id, $second->id], 'cash_box_id' => $cash->id, 'payment_date' => '2026-11-15'];
        $this->post(route('accounts.dues.bulk-pay', $account), $input + ['expected_amount' => '1000.00'])
            ->assertSessionHasErrors('allocations');
        $this->assertDatabaseCount('payments', 0);
        $this->post(route('accounts.dues.bulk-pay', $account), $input + ['expected_amount' => '1012.50'])->assertSessionHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame('1012.50', $payment->cashTransactions()->sole()->amount);
        $this->assertSame(['12.50', '0.00'], $payment->allocations()->orderBy('id')->pluck('late_compensation_amount')->all());
        $this->assertSame('0.00', $payment->unallocated_amount);
        $this->assertSame(0.0, $account->fresh()->ledger_balance);
    }

    public function test_manual_distribution_consumes_multiple_payments_in_payment_date_order(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        foreach ([['400.00', '2026-11-15'], ['100.00', '2026-11-14']] as [$amount, $date]) {
            $this->post(route('payments.store'), $this->input($cash, $amount, $date) + [
                'account_id' => $account->id, 'action' => 'save',
            ])->assertSessionHasNoErrors();
        }
        $ids = Payment::orderBy('id')->pluck('id');
        $this->get(route('accounts.payments.multi-allocate', ['account' => $account, 'payment_ids' => $ids->implode(',')]))
            ->assertOk()->assertSee('Aidat Kapat')->assertSee('<dialog id="allocation-confirmation"', false)
            ->assertSee('id="save-allocations" disabled', false)->assertDontSee('id="preview-allocations"', false);
        $entries = [['due_id' => $due->id, 'amount' => 500]];
        $preview = $this->postJson(route('accounts.payments.multi-allocate.preview', $account), [
            'payment_ids' => $ids->all(), 'allocations' => $entries,
        ])->assertOk();
        $preview->assertJsonPath('payments.0.principal', 9000)
            ->assertJsonPath('payments.0.compensation', 1000)
            ->assertJsonPath('payments.1.principal', 39795)
            ->assertJsonPath('payments.1.compensation', 205)
            ->assertJsonPath('payments.1.unallocated', 0);
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->assertDatabaseCount('account_transactions', 3);
        $this->post(route('accounts.payments.multi-allocate.store', $account), [
            'payment_ids' => $ids->implode(','), 'allocations' => $entries, 'preview_hash' => $preview->json('hash'),
        ])->assertSessionHasNoErrors();

        $rows = PaymentAllocation::orderBy('id')->get();
        $this->assertSame([$ids[1], $ids[0]], $rows->pluck('payment_id')->all());
        $this->assertSame(['10.00', '2.05'], $rows->pluck('late_compensation_amount')->all());
        $this->assertSame('12.05', $due->fresh()->remaining_amount);
        $this->assertSame(1, PaymentAllocationInstruction::all()->pluck('operation_group')->unique()->count());
    }

    public function test_single_and_multi_allocation_keep_kurus_from_preview_to_save(): void
    {
        foreach ([false, true] as $multi) {
            [$apartment, $account, $cash] = $this->setUpCollection();
            $due = $this->debt($apartment, $account);
            $this->post(route('payments.store'), $this->input($cash, '100.33') + [
                'account_id' => $account->id, 'action' => 'save',
            ])->assertSessionHasNoErrors();
            $payment = Payment::where('account_id', $account->id)->sole();
            $preview = $this->postJson(route('accounts.payments.multi-allocate.preview', $account), [
                'payment_ids' => [(string) $payment->id],
                'allocations' => [['due_id' => (string) $due->id, 'amount' => '100.33']],
            ])->assertOk()
                ->assertJsonPath('payments.0.amount', 10033)
                ->assertJsonPath('payments.0.principal', 8783)
                ->assertJsonPath('payments.0.compensation', 1250);
            $url = $multi ? route('accounts.payments.multi-allocate.store', $account) : route('payments.allocations.store', $payment);
            $this->post($url, [
                'payment_ids' => (string) $payment->id,
                'allocations' => [['due_id' => (string) $due->id, 'amount' => '100.33']],
                'preview_hash' => $preview->json('hash'),
            ])->assertSessionHasNoErrors();

            $this->assertSame('100.33', $payment->allocations()->sole()->amount);
            $this->assertSame('0.00', $payment->fresh()->unallocated_amount);
        }
    }

    public function test_full_apartment_wipe_removes_linked_debits_before_allocations(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $this->post(route('dues.payment.store', $due), $this->input($cash, '512.50'))->assertSessionHasNoErrors();
        $foreign = Apartment::factory()->create();
        $other = $foreign->accounts()->create(['type' => 'owner', 'name' => 'Other']);
        $this->debt($foreign, $other);

        \Illuminate\Support\Facades\DB::transaction(fn () => app(\App\Support\ApartmentReset\ApartmentOperationalData::class)->wipe($apartment));

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->assertDatabaseCount('payment_allocation_instructions', 0);
        $this->assertSame($foreign->id, AccountTransaction::sole()->apartment_id);
    }

    public function test_fifo_allocation_removal_keeps_the_remainder_as_fifo_without_spending_the_released_amount(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $first = $this->debt($apartment, $account, true, '2026-05-10', '2026-05-01');
        $second = $this->debt($apartment, $account, true, '2026-05-11', '2026-05-01');
        $this->post(route('payments.store'), $this->input($cash, '750.00', '2026-06-15') + [
            'account_id' => $account->id, 'action' => 'auto_allocate',
        ])->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $id = $payment->allocations()->where('due_id', $first->id)->sole()->id;
        $this->delete(route('payments.allocations.bulk-destroy', $payment), ['allocation_ids' => [$id]])
            ->assertSessionHasNoErrors();
        $this->assertSame('fifo', $payment->allocationInstructions()->sole()->mode);
        $this->assertSame('500.00', $payment->fresh()->unallocated_amount);
        $this->assertSame($second->id, $payment->allocations()->sole()->due_id);
        $this->assertSame('750.00', $payment->cashTransactions()->sole()->amount);
    }

    public function test_replay_respects_rate_changes_and_passive_periods(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        foreach ([['2026-11-13', false, 15], ['2026-11-15', true, 6]] as [$date, $active, $rate]) {
            $apartment->lateCompensationPolicies()->create(['effective_from' => $date, 'is_active' => $active, 'monthly_rate' => $rate]);
        }
        $this->post(route('dues.payment.store', $due), $this->input($cash, '100.00', '2026-11-16'))->assertSessionHasNoErrors();
        $later = Payment::sole();
        $this->assertSame('7.00', $later->allocations()->sole()->late_compensation_amount);
        $this->post(route('dues.payment.store', $due), $this->input($cash, '100.00', '2026-11-10'))->assertSessionHasNoErrors();
        $this->assertSame('5.60', $later->allocations()->sole()->late_compensation_amount);
        $this->assertSame('100.00', $later->cashTransactions()->sole()->amount);
    }

    public function test_debt_and_linked_cash_corrections_replay_at_the_new_principal_and_payment_date(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account, vade: '2026-11-12');
        $category = \App\Models\Category::create([
            'apartment_id' => $apartment->id, 'name' => 'General', 'allow_aidat' => true, 'is_active' => true,
        ]);
        $due->update(['category_id' => $category->id, 'created_at_manual' => '2026-11-01']);
        $this->post(route('dues.payment.store', $due), $this->input($cash, '500.00'))->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->patch(route('dues.update', $due), [
            'amount' => '450.00', 'due_date' => '2026-11-12', 'created_at_manual' => '2026-11-01',
            'category_id' => $category->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('6.75', $payment->allocations()->sole()->late_compensation_amount);
        $this->assertSame('43.25', $payment->fresh()->unallocated_amount);

        $this->put(route('cash.update', $payment->cashTransactions()->sole()), [
            'cash_box_id' => $cash->id, 'account_id' => $account->id, 'amount' => '456.00',
            'description' => 'Cash correction', 'transaction_date' => '2026-11-14', 'type' => 'income', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('4.50', $payment->allocations()->sole()->late_compensation_amount);
        $this->assertSame('456.00', $payment->fresh()->amount);
        $this->assertSame('456.00', $payment->cashTransactions()->sole()->amount);
        $this->assertSame('1.50', $payment->fresh()->unallocated_amount);
    }

    public function test_date_edits_are_locked_only_for_paid_or_allocated_compensation_dues(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $category = \App\Models\Category::create([
            'apartment_id' => $apartment->id, 'name' => 'General', 'allow_aidat' => true, 'is_active' => true,
        ]);

        foreach ([true, false] as $eligible) {
            $due = $this->debt($apartment, $account, eligible: $eligible);
            $due->update(['category_id' => $category->id, 'created_at_manual' => '2026-11-01']);
            $this->post(route('dues.payment.store', $due), $this->input($cash, '100.00'))->assertSessionHasNoErrors();
            $this->assertSame('partial', $due->fresh()->status);

            $form = $this->get(route('dues.edit', $due))->assertOk();
            $payload = [
                'amount' => '500.00', 'category_id' => $category->id, 'description' => 'Düzeltilen açıklama',
                'created_at_manual' => '2026-11-02', 'due_date' => '2026-11-12',
            ];
            $allocation = $due->allocations()->sole();
            $update = $this->patch(route('dues.update', $due), $payload);

            if ($eligible) {
                $form->assertSee('Tarihleri düzeltmek için önce ödeme tahsislerini geri alın.')
                    ->assertSee('name="created_at_manual" type="date" readonly', false)
                    ->assertSee('name="due_date" type="date" readonly', false);
                $update->assertSessionHasErrors(['created_at_manual', 'due_date']);
                $this->assertSame('2026-11-01', $due->fresh()->record_date->toDateString());
                $this->assertSame('2026-11-10', $due->fresh()->due_date->toDateString());

                $this->patch(route('dues.update', $due), array_replace($payload, [
                    'created_at_manual' => '2026-11-01', 'due_date' => '2026-11-10',
                ]))->assertSessionHasNoErrors();
                $this->assertSame($allocation->id, $due->allocations()->sole()->id);
            } else {
                $form->assertDontSee('name="due_date" type="date" readonly', false);
                $update->assertSessionHasNoErrors();
                $this->assertSame('2026-11-02', $due->fresh()->record_date->toDateString());
                $this->assertSame('2026-11-12', $due->fresh()->due_date->toDateString());
            }

            $this->assertSame('Düzeltilen açıklama', $due->fresh()->description);
        }
    }

    public function test_transfer_preserves_unpaid_accrual_and_excludes_debt_from_earlier_target_fifo(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $unit = \App\Models\Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account->update(['unit_id' => $unit->id]);
        $target = $apartment->accounts()->create(['type' => 'owner', 'name' => 'Target', 'is_active' => true, 'unit_id' => $unit->id]);
        $due = $this->debt($apartment, $account);
        $due->update(['unit_id' => $unit->id, 'late_compensation_starts_on' => '2026-11-12']);
        $calculator = app(LateCompensationCalculator::class);
        $before = $calculator->balance($due, '2026-11-20');
        $this->post(route('dues.transfer', $due), ['target_account_id' => $target->id])->assertRedirect(route('accounts.show', $account));
        $this->assertSame($target->id, $due->fresh()->account_id);
        $this->assertSame('2026-11-20', $due->fresh()->collection_account_since->toDateString());
        $this->assertSame($before, $calculator->balance($due->fresh(), '2026-11-20'));

        $this->post(route('payments.store'), $this->input($cash, '100.00', '2026-11-19') + [
            'account_id' => $target->id, 'action' => 'auto_allocate',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->assertSame('100.00', Payment::sole()->unallocated_amount);
    }

    public function test_first_activation_previews_trusted_open_debts_and_keeps_the_enrollment_fixed(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $apartment->lateCompensationPolicies()->delete();
        $apartment->update(['late_compensation_starts_on' => null]);
        $eligible = $this->debt($apartment, $account, false, '2026-11-20');
        $eligible->update(['due_batch_id' => DueBatch::create([
            'apartment_id' => $apartment->id, 'source_type' => DueBatch::SOURCE_MANUAL,
            'due_type' => 'aidat', 'assessment_date' => '2026-11-01',
        ])->id]);
        $unknown = $this->debt($apartment, $account, false, '2026-11-20');
        $imported = $this->debt($apartment, $account, false, '2026-11-20');
        $imported->update(['is_imported' => true, 'created_at_manual' => null]);
        $closed = $this->debt($apartment, $account, false, '2026-11-20');
        $closed->update(['production_source' => 'individual']);
        $this->post(route('dues.payment.store', $eligible), $this->input($cash, '100.00', '2026-11-12'))->assertSessionHasNoErrors();
        $this->post(route('dues.payment.store', $closed), $this->input($cash, '500.00', '2026-11-12'))->assertSessionHasNoErrors();

        $input = [
            'late_compensation' => ['is_active' => 1, 'monthly_rate' => 15, 'starts_on' => '2026-11-20', 'include_open' => 1],
        ];
        $enrollment = app(LateCompensationEnrollment::class);
        config(['late-compensation.excluded_due_types' => ['individual' => ['aidat']]]);
        $restricted = collect($enrollment->preview($apartment, $input['late_compensation'])['rows'])->keyBy('id');
        $this->assertNull($restricted[$eligible->id]['reason']);
        $this->assertSame('Bu borç türünde kaynak kısıtlaması var ve üretim kaynağı doğrulanamıyor.', $restricted[$unknown->id]['reason']);
        config(['late-compensation.excluded_due_types' => ['manual_batch' => ['*']]]);
        $restricted = collect($enrollment->preview($apartment, $input['late_compensation'])['rows'])->keyBy('id');
        $this->assertSame('Merkezi uygulama kapsamı dışında.', $restricted[$eligible->id]['reason']);
        config(['late-compensation.excluded_due_types' => ['individual' => ['malik_payi']]]);
        $settings = route('apartments.late-compensation');
        $update = route('apartments.late-compensation.update', $apartment);
        $this->from($settings)->put($update, $input)->assertSessionHasErrors('late_compensation.include_open');
        $this->from($settings)->put($update, $input + ['preview_late_compensation' => 1])->assertRedirect($settings);
        $preview = session('late_compensation_enrollment.preview.rows');
        $this->assertSame([[$eligible->id, '400.00'], [$unknown->id, '500.00']], collect($preview)->whereNull('reason')->map(fn ($row) => [$row['id'], $row['principal']])->values()->all());
        $this->assertSame('İçe aktarılan borcun ana para geçmişi doğrulanamıyor.', collect($preview)->keyBy('id')[$imported->id]['reason']);
        $this->put($update, $input + ['late_compensation_preview_confirmation' => session('late_compensation_enrollment.token')])
            ->assertSessionHasNoErrors();
        $this->assertTrue($eligible->fresh()->late_compensation_applies);
        $this->assertTrue($unknown->fresh()->late_compensation_applies);
        $enrollmentId = \Illuminate\Support\Facades\DB::table('late_compensation_enrollments')->value('id');
        $this->assertDatabaseHas('late_compensation_enrollment_items', [
            'enrollment_id' => $enrollmentId, 'due_id' => $eligible->id, 'opening_principal' => '400.00',
        ]);
        $this->assertNull($eligible->fresh()->production_source);
        $this->assertNull($unknown->fresh()->production_source);
        $this->assertFalse($imported->fresh()->late_compensation_applies);
        $this->assertFalse($closed->fresh()->late_compensation_applies);

        $this->post(route('dues.payment.store', $eligible), $this->input($cash, '50.00', '2026-11-13'))->assertSessionHasNoErrors();
        $this->assertSame(175, app(LateCompensationCalculator::class)->balance($eligible->fresh(), '2026-11-21')['accrued_compensation']);
        $this->assertSame('2026-11-20', $eligible->fresh()->late_compensation_starts_on->toDateString());
        $this->travelTo(Carbon::parse('2026-11-21 12:00:00'));
        $this->post(route('dues.payment.store', $eligible), $this->input($cash, '5', '2026-11-21'))->assertSessionHasNoErrors();
        $this->post(route('apartments.late-compensation.enrollments.cancel', [$apartment, $enrollmentId]))
            ->assertSessionHasErrors('late_compensation_enrollment');
        $this->assertTrue($eligible->fresh()->late_compensation_applies);
        $this->assertDatabaseHas('late_compensation_enrollments', ['id' => $enrollmentId, 'cancelled_at' => null]);
    }

    public function test_empty_apartment_defaults_to_today_but_accepts_its_opening_date(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $apartment->lateCompensationPolicies()->delete();
        $apartment->update(['late_compensation_starts_on' => null, 'account_opening_date' => '2026-09-20']);
        $settings = route('apartments.late-compensation');
        $update = route('apartments.late-compensation.update', $apartment);
        $input = ['late_compensation' => ['is_active' => 1, 'monthly_rate' => 15, 'starts_on' => '2026-09-20']];

        $this->get($settings)->assertOk()
            ->assertSee('name="late_compensation[starts_on]" min="2026-09-20"', false)
            ->assertSee('value="2026-11-20"', false);
        $tooEarly = $input;
        $tooEarly['late_compensation']['starts_on'] = '2026-09-19';
        $this->from($settings)->put($update, $tooEarly)->assertSessionHasErrors('late_compensation.starts_on');

        app(\App\Services\DueCollection::class)->record($apartment->id, $account->id, 1000,
            ['cash_box_id' => $cash->id, 'payment_date' => '2026-11-12'], 'Dağıtılmamış tahsilat');
        $this->from($settings)->put($update, $input)->assertSessionHasErrors('late_compensation.starts_on');
        $this->assertDatabaseCount('payments', 1);

        \Illuminate\Support\Facades\DB::transaction(fn () => app(\App\Support\ApartmentReset\ApartmentOperationalData::class)->wipe($apartment));
        $this->assertSame('2026-09-20', app(LateCompensationEnrollment::class)->initialBoundary($apartment)['earliest']);
        $this->from($settings)->put($update, $input)->assertSessionHasNoErrors();
        $this->assertSame('2026-09-20', $apartment->fresh()->late_compensation_starts_on->toDateString());
        $policy = $apartment->lateCompensationPolicies()->sole();
        $this->assertSame('2026-09-20', $policy->effective_from->toDateString());
        $this->assertTrue($policy->is_active);
    }

    public function test_cash_opening_balance_alone_allows_activation_from_apartment_opening(): void
    {
        [$apartment, , $cash] = $this->setUpCollection();
        $apartment->lateCompensationPolicies()->delete();
        $apartment->update(['late_compensation_starts_on' => null, 'account_opening_date' => '2026-09-20']);
        $settings = route('apartments.late-compensation');
        $update = route('apartments.late-compensation.update', $apartment);
        $input = ['late_compensation' => ['is_active' => 1, 'monthly_rate' => 15, 'starts_on' => '2026-09-20']];
        $cashEntry = CashTransaction::create([
            'apartment_id' => $apartment->id,
            'cash_box_id' => $cash->id,
            'type' => 'income',
            'amount' => 500,
            'transaction_date' => '2026-09-20',
            'is_active' => true,
        ]);

        $this->get($settings)->assertOk()
            ->assertSee('name="late_compensation[starts_on]" min="2026-11-20"', false);
        $this->from($settings)->put($update, $input)->assertSessionHasErrors('late_compensation.starts_on');

        $cashEntry->update(['description' => 'Açılış bakiyesi']);
        $this->get($settings)->assertOk()
            ->assertSee('name="late_compensation[starts_on]" min="2026-09-20"', false);
        $this->assertSame('2026-09-20', app(LateCompensationEnrollment::class)->initialBoundary($apartment)['earliest']);
        $this->from($settings)->put($update, $input)->assertSessionHasNoErrors();
        $this->assertSame('2026-09-20', $apartment->lateCompensationPolicies()->sole()->effective_from->toDateString());
    }

    public function test_initial_backdated_enrollment_protects_closed_partial_and_unallocated_payment_records(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $apartment->lateCompensationPolicies()->delete();
        $apartment->update(['late_compensation_starts_on' => null]);
        $open = $this->debt($apartment, $account, false, '2026-11-17');
        $open->update(['created_at_manual' => '2026-11-01']);
        $older = $this->debt($apartment, $account, false, '2026-11-10');
        $older->update(['description' => 'Sınırdan önceki borç']);
        $closed = $this->debt($apartment, $account, false);
        $this->post(route('dues.payment.store', $open), $this->input($cash, '100', '2026-11-12'))->assertSessionHasNoErrors();
        $this->post(route('dues.payment.store', $closed), $this->input($cash, '500', '2026-11-14'))->assertSessionHasNoErrors();
        $settings = route('apartments.late-compensation');
        $url = route('apartments.late-compensation.update', $apartment);
        $input = ['late_compensation' => ['is_active' => 1, 'monthly_rate' => 15, 'starts_on' => '2026-11-15', 'include_open' => 1]];
        $this->get($settings)->assertOk()->assertSee('15.11.2026');
        $this->put($url, $input + ['preview_late_compensation' => 1])->assertRedirect($settings)->assertSessionHasNoErrors();

        $unallocated = app(\App\Services\DueCollection::class)->record($apartment->id, $account->id, 1000,
            ['cash_box_id' => $cash->id, 'payment_date' => '2026-11-16'], 'Dağıtılmamış tahsilat');
        $this->assertSame('10.00', $unallocated->unallocated_amount);
        $this->from($settings)->put($url, $input)->assertSessionHasErrors('late_compensation.starts_on');
        $this->assertFalse($open->fresh()->late_compensation_applies);

        $unrelated = $apartment->accounts()->create(['type' => 'owner', 'name' => 'Başka hesap', 'is_active' => true]);
        app(\App\Services\DueCollection::class)->record($apartment->id, $unrelated->id, 1000,
            ['cash_box_id' => $cash->id, 'payment_date' => '2026-11-19'], 'Başka hesap tahsilatı');
        $input['late_compensation']['starts_on'] = '2026-11-17';
        $this->get($settings)->assertOk()->assertSee('17.11.2026');
        $this->put($url, $input + ['preview_late_compensation' => 1])->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->get($settings)->assertOk()
            ->assertSee('Vadesi seçilemeyen borçlar (1)')
            ->assertSee('17.11.2026 tarihinden önceki vadeler başlangıç tarihi olarak seçilemez.')
            ->assertSee('Sınırdan önceki borç')
            ->assertDontSee('data-preview-select-date="2026-11-10"', false);
        $tables = ['payments', 'payment_allocations', 'payment_allocation_instructions', 'account_transactions', 'cash_transactions'];
        $snapshot = fn () => collect($tables)->mapWithKeys(fn ($table) => [
            $table => \Illuminate\Support\Facades\DB::table($table)->orderBy('id')->get()->toArray(),
        ])->all();
        $before = $snapshot();
        $this->put($url, $input + ['late_compensation_preview_confirmation' => session('late_compensation_enrollment.token')])
            ->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->assertEquals($before, $snapshot());
        $this->assertFalse($closed->fresh()->late_compensation_applies);
        $this->assertSame('400.00', $open->fresh()->remaining_amount);
        $this->assertSame('2026-11-17', $open->fresh()->late_compensation_starts_on->toDateString());
        $this->assertSame(600, app(LateCompensationCalculator::class)->balance($open->fresh(), '2026-11-20')['accrued_compensation']);
    }

    public function test_initial_boundary_without_payments_respects_due_history_and_transfer_dates(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $apartment->lateCompensationPolicies()->delete();
        $apartment->update(['late_compensation_starts_on' => null]);
        $account->update(['account_opening_date' => '2026-11-12']);
        $verified = $this->debt($apartment, $account, false, '2026-11-12');
        $verified->update(['created_at_manual' => '2026-11-01']);
        $transferred = $this->debt($apartment, $account, false, '2026-11-12');
        $transferred->update(['created_at_manual' => '2026-11-01', 'collection_account_since' => '2026-11-16']);
        $unverified = $this->debt($apartment, $account, false, '2026-11-12');
        $unverified->update(['created_at_manual' => '2026-11-01', 'description' => '[Devir: Eski hesap]']);
        $missingLedger = $this->debt($apartment, $account, false, '2026-11-12');
        $missingLedger->transactions()->delete();

        $service = app(LateCompensationEnrollment::class);
        $this->assertSame('2026-11-12', $service->initialBoundary($apartment)['earliest']);
        $rows = collect($service->preview($apartment, ['is_active' => true, 'starts_on' => '2026-11-12'])['rows'])->keyBy('id');
        $this->assertSame('2026-11-12', $rows[$verified->id]['starts_on']);
        $this->assertSame('2026-11-16', $rows[$transferred->id]['starts_on']);
        $this->assertSame('Borç devrinin tarihi doğrulanamıyor.', $rows[$unverified->id]['reason']);
        $this->assertSame('Borcun kayıt tarihi ve cari ana para geçmişi doğrulanamıyor.', $rows[$missingLedger->id]['reason']);
    }

    public function test_open_debt_preview_can_change_the_date_but_only_the_matching_date_can_be_saved(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $apartment->lateCompensationPolicies()->delete();
        $apartment->update(['late_compensation_starts_on' => null]);
        $due = $this->debt($apartment, $account, false, '2026-11-14');
        $due->update(['created_at_manual' => '2026-11-01', 'description' => 'Bahçe çit taksiti']);
        $older = $this->debt($apartment, $account, false, '2026-11-12');
        $older->update(['created_at_manual' => '2026-11-01']);
        $url = route('apartments.late-compensation.update', $apartment);
        $settings = route('apartments.late-compensation');

        $policy = ['is_active' => 1, 'monthly_rate' => 15, 'starts_on' => '2026-11-12'];
        $this->from($settings)->put($url, ['late_compensation' => $policy])->assertSessionHasErrors('late_compensation.starts_on');
        $this->assertDatabaseCount('late_compensation_policies', 0);

        $policy['include_open'] = 1;
        $this->put($url, ['late_compensation' => $policy, 'preview_late_compensation' => 1])->assertRedirect($settings);
        $previousToken = session('late_compensation_enrollment.token');
        $this->get($settings)->assertOk()->assertSee('Açık Borç Önizlemesi')->assertSee('Fiilî tazminat başlangıcı')
            ->assertSee('Önce başlangıç tarihini onaylayın')
            ->assertSee('Kısa açıklama')->assertSee('Bahçe çit taksiti')
            ->assertDontSee('Borç referansı')
            ->assertSee('data-preview-select-date="2026-11-14"', false);
        $this->put($url, [
            'late_compensation' => $policy, 'preview_late_compensation' => 'refresh', 'preview_date' => '2026-11-14',
        ])->assertRedirect($settings)->assertSessionHas('show_late_compensation_preview');
        $this->assertSame('2026-11-14', session('late_compensation_enrollment.preview.start'));
        $rows = collect(session('late_compensation_enrollment.preview.rows'))->keyBy('id');
        $this->assertSame('Seçili tarihten önce', $rows[$older->id]['reason']);
        $this->assertNull($rows[$due->id]['reason']);
        $this->assertSame('2026-11-15', $rows[$due->id]['accrual_starts_on']);
        $this->assertSame('2026-11-12', session('_old_input.late_compensation.starts_on'));
        $this->assertFalse($due->fresh()->late_compensation_applies);
        $this->from($settings)->put($url, ['late_compensation' => $policy])->assertSessionHasErrors('late_compensation.include_open');

        $policy['starts_on'] = '2026-11-14';
        $this->from($settings)->put($url, ['late_compensation' => $policy])->assertSessionHasErrors('late_compensation.include_open');
        $this->from($settings)->put($url, [
            'late_compensation' => $policy, 'late_compensation_preview_confirmation' => $previousToken,
        ])->assertSessionHasErrors('late_compensation.include_open');
        $this->assertFalse($due->fresh()->late_compensation_applies);

        $this->put($url, [
            'late_compensation' => $policy, 'late_compensation_preview_confirmation' => session('late_compensation_enrollment.token'),
        ])->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->assertSame('2026-11-14', $due->fresh()->late_compensation_starts_on->toDateString());
        $this->assertFalse($older->fresh()->late_compensation_applies);
    }

    public function test_reactivation_enrollment_is_audited_and_unpaid_enrollment_can_be_cancelled(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $apartment->lateCompensationPolicies()->create(['effective_from' => '2026-11-15', 'is_active' => false, 'monthly_rate' => 15]);
        $existing = $this->debt($apartment, $account);
        $candidate = $this->debt($apartment, $account, false, '2026-11-20');
        $settings = route('apartments.late-compensation');
        $url = route('apartments.late-compensation.update', $apartment);
        $input = ['late_compensation' => ['is_active' => 1, 'monthly_rate' => 15, 'effective_from' => '2026-11-20', 'include_open' => 1]];
        $this->put($url, $input + ['preview_late_compensation' => 1])->assertRedirect($settings);
        $this->get($settings)->assertOk()->assertSee('Toplam başlangıç ana parası')->assertSee('500,00 TL');
        $this->put($url, $input + ['late_compensation_preview_confirmation' => session('late_compensation_enrollment.token')])
            ->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->assertSame('2026-11-20', $candidate->fresh()->late_compensation_starts_on->toDateString());
        $this->assertSame(250, app(LateCompensationCalculator::class)->balance($candidate->fresh(), '2026-11-21')['accrued_compensation']);
        $id = \Illuminate\Support\Facades\DB::table('late_compensation_enrollments')->value('id');
        $cancel = route('apartments.late-compensation.enrollments.cancel', [$apartment, $id]);
        $this->post($cancel)->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->assertFalse($candidate->fresh()->late_compensation_applies);
        $this->assertTrue($existing->fresh()->late_compensation_applies);
        $this->assertDatabaseHas('late_compensation_enrollments', ['id' => $id, 'cancelled_by' => auth()->id()]);
        $this->assertDatabaseCount('account_transactions', 2);
        $this->assertDatabaseCount('cash_transactions', 0);
    }

    public function test_enrollment_action_does_not_create_or_change_policy(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $due = $this->debt($apartment, $account, false, '2026-11-25');
        $apartment->lateCompensationPolicies()->create(['effective_from' => '2026-11-22', 'is_active' => true, 'monthly_rate' => 10]);
        $url = route('apartments.late-compensation.update', $apartment);
        $input = [
            'late_compensation_action' => 'enroll',
            'late_compensation' => ['is_active' => 1, 'monthly_rate' => 15, 'effective_from' => '2026-11-25'],
        ];
        $this->put($url, $input + ['preview_late_compensation' => 1])->assertRedirect(route('apartments.late-compensation'));
        $this->put($url, $input + ['late_compensation_preview_confirmation' => session('late_compensation_enrollment.token')])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-11-25', $due->fresh()->late_compensation_starts_on->toDateString());
        $this->assertSame(['15.000000', '10.000000'], $apartment->lateCompensationPolicies()->orderBy('effective_from')->pluck('monthly_rate')->all());
    }

    public function test_waiver_applies_from_its_date_and_replay_rejects_any_unfunded_waiver(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        foreach ([10, 15] as $amount) {
            \Illuminate\Support\Facades\DB::table('late_compensation_waivers')->insert([
                'due_id' => $due->id, 'amount' => $amount, 'effective_on' => '2026-11-20',
                'created_at' => now(), 'created_by' => auth()->id(), 'reason' => 'Yönetim kararı',
            ]);
        }
        $this->assertDatabaseHas('late_compensation_waivers', ['due_id' => $due->id, 'amount' => 15, 'created_by' => auth()->id()]);
        $this->assertDatabaseCount('late_compensation_waivers', 2);
        $this->assertDatabaseCount('account_transactions', 1);
        $this->assertDatabaseCount('cash_transactions', 0);
        $this->assertSame('500.00', $due->fresh()->remaining_amount);
        $calculator = app(LateCompensationCalculator::class);
        $this->assertSame(2250, $calculator->balance($due, '2026-11-19')['remaining_compensation']);
        $this->assertSame(0, $calculator->balance($due, '2026-11-20')['remaining_compensation']);
        $this->assertSame(250, $calculator->balance($due, '2026-11-21')['remaining_compensation']);
        $this->get(route('dues.show', $due))->assertOk()
            ->assertSee('Gecikme tazminatından vazgeçme geçmişi (2)')->assertSee('Yönetim kararı')
            ->assertDontSee('Vazgeçme kararını kaydet');

        $this->post(route('dues.payment.store', $due), $this->input($cash, '100', '2026-11-12'))
            ->assertSessionHasErrors('allocations');
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_transactions', 0);
    }

    public function test_failed_replay_restores_brutto_cash_allocations_and_linked_debit(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $due = $this->debt($apartment, $account);
        $this->post(route('dues.payment.store', $due), $this->input($cash, '100.00'))->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $allocation = $payment->allocations()->sole();
        $id = $allocation->lateCompensationTransaction->id;
        $due->update(['remaining_amount' => '411.00']);
        $this->post(route('dues.payment.store', $due), $this->input($cash, '25.00', '2026-11-14'))
            ->assertSessionHasErrors('allocations');

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('cash_transactions', 1);
        $this->assertSame($id, $payment->allocations()->sole()->lateCompensationTransaction->id);
        $this->assertSame('411.00', $due->fresh()->remaining_amount);
    }

    public function test_current_debt_screen_and_exports_distinguish_payable_from_booked_balance(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00'));
        $this->grantPaidFeatures($apartment);
        $due = $this->debt($apartment, $account);
        $this->get(route('reports.debt-list'))->assertOk()->assertSee('12,50')->assertSee('512,50');
        $this->assertSame(-500.0, $account->fresh()->ledger_balance);
        $this->assertDatabaseCount('account_transactions', 1);

        $excel = $this->get(route('reports.debt-list.export', ['type' => 'excel']))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'aidatcep-report-');
        try {
            file_put_contents($path, $excel->streamedContent());
            $sheet = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path)->getActiveSheet();
            $this->assertEquals(500, $sheet->getCell('C4')->getValue());
            $this->assertEquals(12.5, $sheet->getCell('D4')->getValue());
            $this->assertEquals(512.5, $sheet->getCell('E4')->getValue());
        } finally {
            unlink($path);
        }

        $this->app->instance(\App\Support\PdfDownload::class, new class extends \App\Support\PdfDownload {
            public function response(string $view, array $data, string $filename, bool $landscape = false): \Symfony\Component\HttpFoundation\Response
            {
                return response()->view($view, $data);
            }
        });
        $this->get(route('reports.debt-list.export', ['type' => 'pdf']))->assertOk()->assertSee('12,50')->assertSee('512,50');
        $this->assertSame('500.00', $due->fresh()->remaining_amount);
    }

    public function test_period_board_and_cash_receipts_use_their_own_cutoffs_after_replay(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $consent = app(\App\Support\LegalConsent::class);
        $consent->recordMembership(auth()->user(), request());
        $consent->recordPrivacy(auth()->user(), request());
        $this->grantPaidFeatures($apartment);
        $apartment->update(['late_compensation_starts_on' => '2026-10-01']);
        $apartment->lateCompensationPolicies()->create([
            'effective_from' => '2026-10-01', 'is_active' => true, 'monthly_rate' => 15,
        ]);
        $unit = \App\Models\Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1', 'owner_account_id' => $account->id]);
        $account->update(['unit_id' => $unit->id, 'account_opening_date' => '2026-10-01']);
        $due = $this->debt($apartment, $account, true, '2026-10-26', '2026-10-01');
        $due->update(['unit_id' => $unit->id, 'created_at_manual' => '2026-10-01']);
        $this->post(route('dues.payment.store', $due), $this->input($cash, '550.00'))->assertSessionHasNoErrors();
        $october = $this->get(route('reports.monthly-board', ['month' => '2026-10']))->assertOk();
        $october->assertViewHas('balanceDate', '2026-10-31');
        $this->assertEquals(500, $october->viewData('accountData')[$account->id]['remaining']);
        $this->assertEquals(12.5, $october->viewData('accountData')[$account->id]['compensation']);
        $october->assertSee('512,50');

        $this->post(route('dues.payment.store', $due), $this->input($cash, '100.00', '2026-10-26'))->assertSessionHasNoErrors();
        $report = $this->get(route('reports.income-expense', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))->assertOk();
        $this->assertEquals(400, $report->viewData('aidatIncome'));
        $this->assertEquals(40, $report->viewData('compensationIncome'));
        $this->assertEquals(110, $report->viewData('otherIncome'));
        $this->assertEquals(550, $report->viewData('totalIncome'));
        $this->assertEquals(650, (float) CashTransaction::all()->sum('amount'));
        $cashBox = $this->get(route('cash-boxes.show', $cash))->assertOk();
        $this->assertEquals(650, $cashBox->viewData('income'));
        $this->assertEquals(40, $cashBox->viewData('compensationIncome'));
    }

    public function test_replay_preview_is_read_only_and_agrees_after_a_later_fifo_is_redistributed(): void
    {
        [$apartment, $account, $cash] = $this->setUpCollection();
        $first = $this->debt($apartment, $account, true, '2026-05-10', '2026-05-01');
        $next = $this->debt($apartment, $account, true, '2026-05-11', '2026-05-01');
        $this->post(route('payments.store'), $this->input($cash, '500.00', '2026-06-15') + [
            'account_id' => $account->id, 'action' => 'auto_allocate',
        ])->assertSessionHasNoErrors();
        $fifo = Payment::sole();
        foreach ([['300.00', '2026-05-20'], ['200.00', '2026-05-21']] as [$amount, $date]) {
            $this->post(route('payments.store'), $this->input($cash, $amount, $date) + [
                'account_id' => $account->id, 'action' => 'save',
            ])->assertSessionHasNoErrors();
        }
        $ids = Payment::whereKeyNot($fifo->id)->orderBy('id')->pluck('id');
        $rows = [['due_id' => $first->id, 'amount' => '500.00']];
        $preview = $this->postJson(route('accounts.payments.multi-allocate.preview', $account), [
            'payment_ids' => $ids->all(), 'allocations' => $rows,
        ])->assertOk()->assertJsonPath('payments.0.principal', 30000)->assertJsonPath('payments.1.principal', 20000);
        $this->assertDatabaseCount('payment_allocations', 1);
        $this->assertSame($first->id, $fifo->allocations()->sole()->due_id);
        $input = ['payment_ids' => $ids->implode(','), 'preview_hash' => $preview->json('hash')];
        $this->post(route('accounts.payments.multi-allocate.store', $account), $input + [
            'allocations' => [['due_id' => $first->id, 'amount' => '499.99']],
        ])->assertSessionHasErrors('allocations');
        $this->post(route('accounts.payments.multi-allocate.store', $account), $input + ['allocations' => $rows])->assertSessionHasNoErrors();
        $this->assertSame($next->id, $fifo->allocations()->sole()->due_id);
        $this->assertSame(0.0, $account->fresh()->ledger_balance);
    }

    public function test_batch_snapshot_uses_fixed_queries_and_passive_policy_keeps_old_accrual_visible(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $apartment->lateCompensationPolicies()->create([
            'effective_from' => '2026-11-16', 'is_active' => false, 'monthly_rate' => 15,
        ]);
        $debts = collect(range(1, 40))->map(fn () => $this->debt($apartment, $account));
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->enableQueryLog();
        $db->flushQueryLog();
        try {
            $balances = app(\App\Services\LateCompensationBalances::class)->forDues($apartment, $debts, '2026-11-20');
            $this->assertCount(40, $balances);
            $this->assertSame(50000, $balances->sum('remaining_compensation'));
            $this->assertLessThanOrEqual(4, count($db->getQueryLog()));
        } finally {
            $db->disableQueryLog();
        }
    }

    public function test_resident_portal_shows_own_payable_with_no_other_accounts_financial_data(): void
    {
        [$apartment, $account] = $this->setUpCollection();
        $resident = \App\Models\User::factory()->create(['role' => 'user']);
        $apartment->members()->attach($resident->id, ['role' => 'member']);
        $account->update(['user_id' => $resident->id]);
        $this->debt($apartment, $account);
        $other = $apartment->accounts()->create(['type' => 'owner', 'name' => 'Other account', 'is_active' => true]);
        $otherDebt = $this->debt($apartment, $other);
        $otherDebt->update(['description' => 'Private other debt', 'amount' => 1000, 'remaining_amount' => 1000]);
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00'));
        $this->actingAs($resident)->get(route('residence.account', $account))
            ->assertOk()->assertSee('512,50')->assertDontSee('Private other debt')->assertDontSee('1.025,00');
        $this->get(route('residence.account', $other))->assertForbidden();
    }

    private function setUpCollection(): array
    {
        config(['late-compensation.preview' => true]);
        $this->travelTo(Carbon::parse('2026-11-20 12:00:00'));
        $user = \App\Models\User::factory()->create();
        $apartment = Apartment::factory()->forUser($user)->create(['late_compensation_starts_on' => '2026-11-01']);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        \App\Models\Category::createDefaultsFor($apartment->id);
        $apartment->lateCompensationPolicies()->create(['effective_from' => '2026-11-01', 'is_active' => true, 'monthly_rate' => 15]);
        $account = $apartment->accounts()->create(['type' => 'owner', 'name' => 'Kat maliki', 'is_active' => true]);
        $cash = $apartment->cashBoxes()->create(['name' => 'Kasa', 'is_active' => true]);
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);

        return [$apartment, $account, $cash];
    }

    private function debt(Apartment $apartment, Account $account, bool $eligible = true, string $vade = '2026-11-10', string $created = '2026-11-01'): Due
    {
        $due = Due::create([
            'apartment_id' => $apartment->id, 'account_id' => $account->id, 'amount' => 500,
            'remaining_amount' => 500, 'status' => 'unpaid', 'due_type' => 'aidat',
            'due_date' => $vade, 'late_compensation_applies' => $eligible,
        ]);
        $due->forceFill(['created_at' => $created])->save();
        $due->transactions()->create([
            'apartment_id' => $apartment->id, 'account_id' => $account->id, 'type' => 'debit',
            'amount' => 500, 'transaction_date' => $created,
        ]);

        return $due;
    }

    private function input(CashBox $cash, string $amount, string $date = '2026-11-15'): array
    {
        return ['cash_box_id' => $cash->id, 'amount' => $amount, 'payment_date' => $date];
    }
}
