<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Apartment;
use App\Models\CashBox;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\User;
use App\Support\CurrentApartment;
use App\Support\PdfDownload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_uses_the_gross_collection_and_current_payment_details(): void
    {
        [$apartment, $payment] = $this->collection();
        $box = CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Merkez Kasa']);
        $payment->cashTransactions()->create([
            'apartment_id' => $apartment->id, 'account_id' => $payment->account_id,
            'cash_box_id' => $box->id, 'type' => 'income', 'is_active' => true,
            'amount' => $payment->amount, 'transaction_date' => $payment->payment_date, 'description' => 'Tahsilat',
        ]);

        $this->mock(PdfDownload::class)->shouldReceive('inline')->twice()
            ->with('payments.receipt-pdf', \Mockery::type('array'), 'tahsilat-makbuzu-'.$payment->reference_number, route('payments.show', $payment))
            ->andReturnUsing(fn ($view, $data) => response()->view($view, $data));

        $receipt = route('payments.receipt', $payment);
        $this->get(route('payments.show', $payment))->assertOk()->assertSee($receipt);
        $this->get($receipt)->assertOk()->assertSee($payment->reference_number)
            ->assertSee('Daire 01')->assertSee('Nakit')->assertSee('1.005,07 TL')
            ->assertSee('bin beş Türk lirası yedi kuruş')->assertSee('Aralık tahsilatı')
            ->assertSee('Yukarıda belirtilen tutar apartman yönetimi tarafından tahsil edilmiştir.')
            ->assertDontSee('Kalan')->assertDontSee('Gecikme Tazminatı')->assertDontSee('Mahsup');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('cash_transactions', 1);
        $this->assertDatabaseCount('account_transactions', 0);
        $this->assertDatabaseCount('payment_allocations', 0);

        $box->update(['bank_name' => 'Örnek Banka']);
        $payment->update(['description' => 'Güncel açıklama', 'unallocated_amount' => 0]);
        $this->get($receipt)->assertOk()->assertSee('Banka transferi')
            ->assertSee('Güncel açıklama')->assertSee('1.005,07 TL')->assertSee($payment->reference_number);
        $this->delete(route('payments.destroy', $payment))->assertRedirect();
        $this->get($receipt)->assertNotFound();
    }

    public function test_receipt_rejects_supplier_payments_opening_records_and_other_apartments(): void
    {
        [$apartment, $payment] = $this->collection();
        $this->mock(PdfDownload::class)->shouldNotReceive('inline');
        $receipt = route('payments.receipt', $payment);
        $payment->update(['is_opening' => true]);
        $this->get($receipt)->assertNotFound();

        $supplier = Account::create(['apartment_id' => $apartment->id, 'type' => Account::TYPE_SUPPLIER, 'name' => 'Tedarikçi']);
        $payment->update(['is_opening' => false, 'account_id' => $supplier->id]);
        $this->get($receipt)->assertNotFound();

        $other = Apartment::create(['user_id' => User::factory()->create()->id, 'name' => 'Diğer Apartman', 'unit_count' => 1]);
        $payment->update(['apartment_id' => $other->id]);
        $this->get($receipt)->assertNotFound();
    }

    private function collection(): array
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Örnek Apartman', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Örnek Sakin']);
        $payment = Payment::create([
            'apartment_id' => $apartment->id, 'account_id' => $account->id,
            'amount' => '1005.07', 'unallocated_amount' => '1005.07',
            'payment_date' => '2026-12-10', 'description' => 'Aralık tahsilatı',
        ]);
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);

        return [$apartment, $payment];
    }
}
