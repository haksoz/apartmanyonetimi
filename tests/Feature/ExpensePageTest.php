<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Apartment;
use App\Models\AccountTransaction;
use App\Models\CashBox;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Support\CurrentApartment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpensePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_last_expense_filters_are_restored_cleared_and_preserve_list_return(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Filtre testi', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $supplier = Account::create(['apartment_id' => $apartment->id, 'type' => 'supplier', 'name' => 'Tedarikçi']);
        $expense = Expense::create(['apartment_id' => $apartment->id, 'account_id' => $supplier->id,
            'category' => 'Temizlik', 'amount' => 100, 'expense_date' => '2026-01-15', 'description' => 'Filtreli gider']);
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        $indexUrl = route('expenses.index');
        $this->get(route('expenses.index', ['period' => '2026-01', 'status' => ['paid', 'overdue']]))->assertOk()
            ->assertSee('aria-label="Durum filtresini kaldır: Ödendi, Ödenmedi"', false);
        $this->get($indexUrl)->assertRedirect(route('expenses.index', ['period' => '2026-01', 'period_end' => '2026-01', 'status' => ['paid', 'overdue']]));

        $remainingUrl = route('expenses.index', ['period' => '2026-01', 'period_end' => '2026-01']);
        $this->get(route('expenses.index', ['period' => '2026-01', 'status' => '']))->assertOk();
        $this->get($indexUrl)->assertRedirect($remainingUrl);
        $returnUrl = $remainingUrl.'&page=1';
        $this->get($returnUrl)->assertOk();
        $this->get(route('expenses.show', $expense))->assertOk()
            ->assertSee('Giderlere Dön')->assertSee(e($returnUrl), false);

        $other = Apartment::create(['user_id' => $user->id, 'name' => 'Diğer apartman', 'unit_count' => 1]);
        $other->members()->attach($user->id, ['role' => 'owner']);
        $this->withSession([CurrentApartment::SESSION_KEY => $other->id])->get($indexUrl)->assertOk();
        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])->get($indexUrl)->assertRedirect($remainingUrl);

        $this->get(route('expenses.index', ['clear_filters' => 1]))->assertRedirect($indexUrl);
        $this->get($indexUrl)->assertOk()->assertDontSee('active-filters-heading', false);
    }

    public function test_expense_month_range_includes_boundaries_and_preserves_single_month_links(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Dönem testi', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $supplier = Account::create(['apartment_id' => $apartment->id, 'type' => 'supplier', 'name' => 'Tedarikçi']);
        foreach (['2025-11-30', '2025-12-01', '2026-01-31', '2026-02-01'] as $date) {
            Expense::create(['apartment_id' => $apartment->id, 'account_id' => $supplier->id,
                'category' => 'Temizlik', 'amount' => 100, 'expense_date' => $date,
                'description' => $date, 'is_imported' => true]);
        }
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        $this->get(route('expenses.index', ['period' => '2025-12', 'period_end' => '2026-01']))
            ->assertOk()->assertSee('Aralık 2025 – Ocak 2026')
            ->assertViewHas('expenses', fn ($rows) => $rows->total() === 2)
            ->assertSee('2025-12-01')->assertSee('2026-01-31')
            ->assertDontSee('2025-11-30')->assertDontSee('2026-02-01');
        $this->get(route('expenses.index', ['period' => '2025-12']))->assertOk()
            ->assertViewHas('expenses', fn ($rows) => $rows->total() === 1);
        $this->get(route('expenses.index', ['period' => '2026-02', 'period_end' => '2026-01']))
            ->assertSessionHasErrors('period_end');
        $this->get(route('expenses.index', ['period' => 'invalid']))->assertSessionHasErrors('period');
    }

    public function test_expenses_index_opens_empty_for_selected_apartment(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('expenses.index'))
            ->assertStatus(200)
            ->assertSee('Henüz gider kaydı yok.');
    }

    public function test_expenses_index_lists_only_selected_apartment_expenses(): void
    {
        $user = User::factory()->create();
        $firstApartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Birinci Apartman',
            'unit_count' => 1,
        ]);
        $secondApartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'İkinci Apartman',
            'unit_count' => 1,
        ]);
        $firstApartment->members()->attach($user->id, ['role' => 'owner']);
        $secondApartment->members()->attach($user->id, ['role' => 'owner']);

        $firstAccount = Account::create([
            'apartment_id' => $firstApartment->id,
            'type' => 'supplier',
            'name' => 'Birinci Tedarikçi',
        ]);
        $secondAccount = Account::create([
            'apartment_id' => $secondApartment->id,
            'type' => 'supplier',
            'name' => 'İkinci Tedarikçi',
        ]);

        Expense::create([
            'apartment_id' => $firstApartment->id,
            'account_id' => $firstAccount->id,
            'category' => 'Temizlik',
            'description' => 'Birinci apartman gideri',
            'amount' => 100,
            'expense_date' => '2026-05-01',
        ]);
        Expense::create([
            'apartment_id' => $secondApartment->id,
            'account_id' => $secondAccount->id,
            'category' => 'Elektrik',
            'description' => 'İkinci apartman gideri',
            'amount' => 200,
            'expense_date' => '2026-05-02',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $secondApartment->id])
            ->actingAs($user)
            ->get(route('expenses.index'))
            ->assertStatus(200)
            ->assertSee('Elektrik')
            ->assertSee('İkinci Tedarikçi')
            ->assertDontSee('Birinci Tedarikçi');
    }

    public function test_expense_show_uses_the_account_heading(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 1,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $supplier = Account::create([
            'apartment_id' => $apartment->id,
            'type' => Account::TYPE_SUPPLIER,
            'name' => 'ABC Elektrik',
        ]);
        $expense = Expense::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'category' => 'Bakım',
            'description' => 'Asansör bakımı',
            'amount' => 1500,
            'expense_date' => '2026-05-01',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('expenses.show', $expense))
            ->assertOk()
            ->assertSee('Giderler')
            ->assertSee(route('expenses.index'), false)
            ->assertSee('ABC Elektrik')
            ->assertSee('text-sm text-slate-500', false)
            ->assertDontSee('Asansör bakımı (Bakım)', false)
            ->assertSee('href="'.route('accounts.show', $supplier).'"', false)
            ->assertDontSee('<span>Detaylar</span>', false)
            ->assertSeeTextInOrder(['· Bakım', 'Asansör bakımı', 'ABC Elektrik', 'Hesap / Tedarikçi', 'Gider Tarihi'])
            ->assertSee('Kaynak')
            ->assertSee('Manuel')
            ->assertSee('Giderlere Dön')
            ->assertDontSee('Gider Detayı');

        $expense->update(['is_imported' => true]);
        $this->get(route('expenses.show', $expense))
            ->assertOk()
            ->assertSee('İçe Aktarma');
    }

    public function test_expense_create_form_opens_for_selected_apartment(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $account = Account::create([
            'apartment_id' => $apartment->id,
            'type' => 'supplier',
            'name' => 'Elektrik Firması',
        ]);
        $residentAccount = Account::create([
            'apartment_id' => $apartment->id,
            'type' => 'resident',
            'name' => '1. Daire',
        ]);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Elektrik',
            'type' => Category::TYPE_EXPENSE,
            'allow_expense' => true,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('expenses.create', ['expense_relation' => 'aidat']))
            ->assertStatus(200)
            ->assertSee('Gider Ekle')
            ->assertSee($account->name)
            ->assertDontSee($residentAccount->name)
            ->assertSee('name="submission_token"', false)
            ->assertSee('id="expense-submit-button"', false)
            ->assertSee("form.dataset.submitting === 'true'", false)
            ->assertSee("submitButton.textContent = 'Kaydediliyor...'", false);
    }

    public function test_same_expense_form_submission_is_stored_only_once(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 1,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $account = Account::create([
            'apartment_id' => $apartment->id,
            'type' => Account::TYPE_SUPPLIER,
            'name' => 'Elektrik Firması',
        ]);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Elektrik',
            'type' => Category::TYPE_EXPENSE,
            'allow_expense' => true,
        ]);
        $payload = [
            'submission_token' => 'a946a4f2-1401-4e2d-95b9-638c59d17d0d',
            'account_id' => $account->id,
            'category_id' => $category->id,
            'description' => 'Tek gönderim',
            'amount' => 1250,
            'expense_date' => '2026-10-27',
            'period_month' => '2026-10',
        ];

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('expenses.store'), $payload)
            ->assertRedirect(route('expenses.index'));

        $this->post(route('expenses.store'), $payload)
            ->assertRedirect(route('expenses.index'))
            ->assertSessionHas('error', 'Bu gider formu daha önce gönderildi. İkinci kayıt oluşturulmadı.');

        $this->assertSame(1, Expense::where('description', 'Tek gönderim')->count());
        $this->assertSame(1, AccountTransaction::where('description', 'Tek gönderim')->count());
    }

    public function test_user_can_create_expense_for_selected_apartment(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $account = Account::create([
            'apartment_id' => $apartment->id,
            'type' => 'supplier',
            'name' => 'Elektrik Firması',
        ]);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Elektrik',
            'type' => Category::TYPE_EXPENSE,
            'allow_expense' => true,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('expenses.store'), [
                'account_id' => $account->id,
                'category_id' => $category->id,
                'description' => 'Mayıs faturası',
                'amount' => 1250.75,
                'expense_date' => '2026-05-03',
                'period_month' => '2026-05',
            ])
            ->assertRedirect(route('expenses.index'));

        $this->assertDatabaseHas('expenses', [
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'category' => 'Elektrik',
            'amount' => 1250.75,
            'is_paid' => false,
        ]);
    }

    public function test_user_cannot_create_expense_with_account_from_another_apartment(): void
    {
        $user = User::factory()->create();
        $firstApartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Birinci Apartman',
            'unit_count' => 1,
        ]);
        $secondApartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'İkinci Apartman',
            'unit_count' => 1,
        ]);
        $firstApartment->members()->attach($user->id, ['role' => 'owner']);
        $secondApartment->members()->attach($user->id, ['role' => 'owner']);
        $otherAccount = Account::create([
            'apartment_id' => $firstApartment->id,
            'type' => 'supplier',
            'name' => 'Başka Apartman Tedarikçisi',
        ]);
        $category = Category::create([
            'apartment_id' => $secondApartment->id,
            'name' => 'Elektrik',
            'type' => Category::TYPE_EXPENSE,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $secondApartment->id])
            ->actingAs($user)
            ->post(route('expenses.store'), [
                'account_id' => $otherAccount->id,
                'category_id' => $category->id,
                'amount' => 500,
                'expense_date' => '2026-05-03',
            ])
            ->assertSessionHasErrors('account_id');

        $this->assertDatabaseMissing('expenses', [
            'apartment_id' => $secondApartment->id,
            'account_id' => $otherAccount->id,
        ]);
    }

    public function test_user_cannot_create_expense_with_resident_account(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $residentAccount = Account::create([
            'apartment_id' => $apartment->id,
            'type' => 'resident',
            'name' => '1. Daire',
        ]);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Elektrik',
            'type' => Category::TYPE_EXPENSE,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('expenses.store'), [
                'account_id' => $residentAccount->id,
                'category_id' => $category->id,
                'amount' => 500,
                'expense_date' => '2026-05-03',
            ])
            ->assertSessionHasErrors('account_id');

        $this->assertDatabaseMissing('expenses', [
            'apartment_id' => $apartment->id,
            'account_id' => $residentAccount->id,
        ]);
    }

    public function test_expenses_index_shows_action_buttons(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        Expense::create([
            'apartment_id' => $apartment->id,
            'category' => 'Temizlik',
            'amount' => 500,
            'expense_date' => '2026-05-03',
            'is_paid' => false,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('expenses.edit', $expense))
            ->assertOk()
            ->assertSeeInOrder(['for="account_id"', 'for="category_id"', 'for="expense_date"', 'for="due_date"', 'for="amount"', 'for="description"', 'for="document"', 'Ödeme Bilgisi'], false)
            ->assertSee('Gideri Güncelle');

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('expenses.index'))
            ->assertStatus(200)
            ->assertSee('Öde');
    }

    public function test_user_can_update_expense(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Asansör',
            'type' => Category::TYPE_EXPENSE,
            'allow_expense' => true,
        ]);
        $expense = Expense::create([
            'apartment_id' => $apartment->id,
            'category' => 'Temizlik',
            'amount' => 500,
            'expense_date' => '2026-05-03',
            'is_paid' => false,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->put(route('expenses.update', $expense), [
                'category_id' => $category->id,
                'amount' => 750,
                'expense_date' => '2026-05-04',
                'period_month' => '2026-04',
                'description' => 'Bakım faturası',
                'is_paid' => '1',
            ])
            ->assertRedirect(route('expenses.show', $expense));

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'category_id' => $category->id,
            'category' => 'Asansör',
            'amount' => 750,
            'description' => 'Bakım faturası',
            'is_paid' => true,
        ]);
    }

    public function test_user_can_soft_delete_expense(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Asansör',
            'type' => Category::TYPE_EXPENSE,
        ]);
        $expense = Expense::create([
            'apartment_id' => $apartment->id,
            'category' => 'Temizlik',
            'amount' => 500,
            'expense_date' => '2026-05-03',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->delete(route('expenses.destroy', $expense))
            ->assertRedirect(route('expenses.index'));

        $this->assertSoftDeleted('expenses', [
            'id' => $expense->id,
        ]);
    }

    public function test_user_can_add_expense_payment_to_cash_box(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $account = Account::create([
            'apartment_id' => $apartment->id,
            'type' => 'supplier',
            'name' => 'Elektrik Firması',
        ]);
        $cashBox = CashBox::create([
            'apartment_id' => $apartment->id,
            'name' => 'Banka Kasası',
        ]);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Elektrik',
            'type' => Category::TYPE_EXPENSE,
        ]);
        $expense = Expense::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'category' => 'Elektrik',
            'amount' => 1250,
            'expense_date' => '2026-05-03',
            'is_paid' => false,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('expenses.payment.store', $expense), [
                'cash_box_id' => $cashBox->id,
                'category_id' => $category->id,
                'amount' => 1250,
                'payment_date' => '2026-05-04',
                'description' => 'Elektrik gider ödemesi',
            ])
            ->assertRedirect(route('expenses.index'));

        $this->assertDatabaseHas('cash_transactions', [
            'apartment_id' => $apartment->id,
            'cash_box_id' => $cashBox->id,
            'account_id' => $account->id,
            'type' => 'expense',
            'description' => 'Elektrik gider ödemesi',
            'amount' => 1250,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'is_paid' => true,
        ]);
    }

    public function test_paid_expense_cannot_be_deleted_without_removing_payment_first(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $supplier = Account::create(['apartment_id' => $apartment->id, 'type' => Account::TYPE_SUPPLIER, 'name' => 'Tedarikçi']);
        $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Bakım', 'type' => Category::TYPE_EXPENSE]);
        $expense = Expense::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'category_id' => $category->id,
            'category' => 'Bakım',
            'description' => 'Haziran bakımı',
            'amount' => 888,
            'paid_amount' => 888,
            'remaining_amount' => 0,
            'expense_date' => '2026-06-22',
            'is_paid' => true,
        ]);
        $payment = Payment::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'amount' => 888,
            'unallocated_amount' => 0,
            'payment_date' => '2026-06-22',
            'description' => 'Haziran ödemesi',
        ]);
        PaymentAllocation::create([
            'payment_id' => $payment->id,
            'expense_id' => $expense->id,
            'amount' => 888,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->delete(route('expenses.destroy', $expense))
            ->assertRedirect(route('expenses.show', $expense))
            ->assertSessionHas('error', 'Bu giderin ödeme kaydı var. Önce ödemeyi iptal edin.');

        $this->assertDatabaseHas('expenses', ['id' => $expense->id]);
    }

    public function test_unpaid_expense_without_payment_allocation_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $supplier = Account::create(['apartment_id' => $apartment->id, 'type' => Account::TYPE_SUPPLIER, 'name' => 'Tedarikçi']);
        $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Bakım', 'type' => Category::TYPE_EXPENSE]);
        $expense = Expense::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'category_id' => $category->id,
            'category' => 'Bakım',
            'description' => 'Haziran bakımı',
            'amount' => 888,
            'paid_amount' => 0,
            'remaining_amount' => 888,
            'expense_date' => '2026-06-22',
            'is_paid' => false,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->delete(route('expenses.destroy', $expense))
            ->assertRedirect(route('expenses.index'));

        $this->assertSoftDeleted('expenses', ['id' => $expense->id]);
    }

    public function test_expense_detail_page_shows_linked_payment_info(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $supplier = Account::create(['apartment_id' => $apartment->id, 'type' => Account::TYPE_SUPPLIER, 'name' => 'Tedarikçi']);
        $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Bakım', 'type' => Category::TYPE_EXPENSE]);
        $expense = Expense::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'category_id' => $category->id,
            'category' => 'Bakım',
            'description' => 'Haziran bakımı',
            'amount' => 1000,
            'paid_amount' => 500,
            'remaining_amount' => 500,
            'expense_date' => '2026-06-22',
            'is_paid' => false,
        ]);
        $payment = Payment::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'amount' => 500,
            'unallocated_amount' => 0,
            'payment_date' => '2026-06-22',
            'description' => 'Kısmi ödeme',
        ]);
        PaymentAllocation::create([
            'payment_id' => $payment->id,
            'expense_id' => $expense->id,
            'amount' => 500,
        ]);
        AccountTransaction::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'transactionable_type' => Payment::class,
            'transactionable_id' => $payment->id,
            'type' => 'debit',
            'description' => 'Kısmi ödeme',
            'amount' => 500,
            'transaction_date' => '2026-06-22',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('expenses.show', $expense))
            ->assertStatus(200)
            ->assertSee('Gideri Kapatan Ödeme')
            ->assertSee('Kısmi ödeme')
            ->assertSee('500,00');
    }

    public function test_partially_paid_expense_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $supplier = Account::create(['apartment_id' => $apartment->id, 'type' => Account::TYPE_SUPPLIER, 'name' => 'Tedarikçi']);
        $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Bakım', 'type' => Category::TYPE_EXPENSE]);
        $expense = Expense::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'category_id' => $category->id,
            'category' => 'Bakım',
            'description' => 'Haziran bakımı',
            'amount' => 1000,
            'paid_amount' => 400,
            'remaining_amount' => 600,
            'expense_date' => '2026-06-22',
            'is_paid' => false,
        ]);
        $payment = Payment::create([
            'apartment_id' => $apartment->id,
            'account_id' => $supplier->id,
            'amount' => 400,
            'unallocated_amount' => 0,
            'payment_date' => '2026-06-22',
            'description' => 'Kısmi ödeme',
        ]);
        PaymentAllocation::create([
            'payment_id' => $payment->id,
            'expense_id' => $expense->id,
            'amount' => 400,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->delete(route('expenses.destroy', $expense))
            ->assertRedirect(route('expenses.show', $expense))
            ->assertSessionHas('error', 'Bu giderin ödeme kaydı var. Önce ödemeyi iptal edin.');

        $this->assertDatabaseHas('expenses', ['id' => $expense->id]);
    }

    public function test_expenses_index_paginates_after_twenty_five_rows(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 1,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $supplier = Account::create([
            'apartment_id' => $apartment->id,
            'type' => 'supplier',
            'name' => 'Temizlik Firması',
        ]);

        foreach (range(0, 25) as $day) {
            Expense::create([
                'apartment_id' => $apartment->id,
                'account_id' => $supplier->id,
                'category' => 'Temizlik',
                'description' => 'Gider '.$day,
                'is_imported' => $day % 2 === 0,
                'amount' => 100,
                'expense_date' => now()->parse('2026-01-01')->addDays($day)->toDateString(),
            ]);
        }

        $session = [CurrentApartment::SESSION_KEY => $apartment->id];

        $this->withSession($session)
            ->actingAs($user)
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('Gider 25')
            ->assertSee('Gider 1')
            ->assertDontSee('Gider 0')
            ->assertSee('Sonraki')
            ->assertDontSee('Previous')
            ->assertDontSee('Next');

        $this->withSession($session)
            ->actingAs($user)
            ->get(route('expenses.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Gider 0')
            ->assertSee('Önceki')
            ->assertDontSee('Gider 25')
            ->assertDontSee('Previous')
            ->assertDontSee('Next');
    }
}


