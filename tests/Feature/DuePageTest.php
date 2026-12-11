<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Apartment;
use App\Models\Category;
use App\Models\Due;
use App\Models\DueBatch;
use App\Models\DuePlan;
use App\Models\Expense;
use App\Models\Unit;
use App\Models\User;
use App\Support\CurrentApartment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_last_due_filters_are_restored_from_menu_and_can_be_cleared(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Filtre testi', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_OWNER, 'name' => 'Test Hesabı']);
        $due = Due::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'account_id' => $account->id,
            'due_type' => \App\Enums\DueType::Aidat, 'created_at_manual' => '2026-01-15',
            'amount' => 100, 'remaining_amount' => 100, 'status' => 'unpaid', 'is_imported' => true]);
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        $menuUrl = route('dues.index', ['from' => 'menu']);
        $filterUrl = route('dues.index', ['from' => 'menu', 'period' => '2026-01', 'due_type' => 'aidat']);
        $this->get($filterUrl)->assertOk();
        $this->get(route('dues.index', ['batch_id' => 44, 'period' => '2026-03']))->assertOk();
        $this->get($menuUrl)->assertRedirect($filterUrl);

        $remainingFilterUrl = route('dues.index', ['from' => 'menu', 'period' => '2026-01']);
        $this->get(route('dues.index', ['from' => 'menu', 'period' => '2026-01', 'due_type' => '']))->assertOk();
        $this->get($menuUrl)->assertRedirect($remainingFilterUrl);

        $url = route('dues.index', ['from' => 'menu', 'period' => '2026-01', 'page' => 1]);
        $this->get($url)->assertOk();
        $this->get(route('dues.show', $due))->assertOk()->assertSee('Aidatlara Dön')->assertSee(e($url), false);

        $other = Apartment::create(['user_id' => $user->id, 'name' => 'Diğer apartman', 'unit_count' => 1]);
        $other->members()->attach($user->id, ['role' => 'owner']);
        $this->withSession([CurrentApartment::SESSION_KEY => $other->id])->get($menuUrl)->assertOk();
        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])->get($menuUrl)->assertRedirect($remainingFilterUrl);

        $this->get(route('dues.index', ['from' => 'menu', 'period' => '']))->assertOk();
        $this->get($menuUrl)->assertOk()->assertDontSee('active-filters-heading', false);
        $this->get($filterUrl)->assertOk();
        $this->get(route('dues.index', ['from' => 'menu', 'clear_filters' => 1]))->assertRedirect($menuUrl);
        $this->get($menuUrl)->assertOk()->assertDontSee('active-filters-heading', false);
    }


    public function test_dues_period_range_spans_years_and_includes_month_boundaries(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Dönem testi', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_OWNER, 'name' => 'Test Hesabı']);
        foreach (['2025-11-30', '2025-12-01', '2026-01-31', '2026-02-01'] as $date) {
            Due::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'account_id' => $account->id,
                'due_type' => \App\Enums\DueType::Aidat, 'created_at_manual' => $date,
                'description' => $date, 'amount' => 100, 'remaining_amount' => 100,
                'status' => 'unpaid', 'is_imported' => true]);
        }
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        $this->get(route('dues.index', ['period' => '2025-12', 'period_end' => '2026-01', 'from' => 'menu']))
            ->assertOk()->assertSee('Aralık 2025 – Ocak 2026')
            ->assertSee('aria-label="Dönem filtresini kaldır: Aralık 2025 – Ocak 2026"', false)
            ->assertViewHas('dues', fn ($rows) => $rows->total() === 2)
            ->assertSee('name="period_end" value="2026-01"', false)
            ->assertSee('filter-select-dialog')->assertSee('2025-12-01')->assertSee('2026-01-31')
            ->assertDontSee('2025-11-30')->assertDontSee('2026-02-01');
        $this->get(route('dues.index', [
            'from' => 'menu', 'period' => '2025-12', 'period_end' => '2026-01',
            'status' => 'paid', 'search' => 'Test', 'sort_by' => 'amount', 'page' => 2,
        ]))
            ->assertOk()
            ->assertSee('href="'.e(route('dues.index', ['from' => 'menu', 'status' => 'paid', 'search' => 'Test', 'sort_by' => 'amount', 'period' => ''])).'"', false)
            ->assertSee('href="'.e(route('dues.index', ['sort_by' => 'amount', 'from' => 'menu', 'clear_filters' => 1])).'"', false);
        $this->get(route('dues.index', ['period' => '2025-12']))->assertOk()
            ->assertViewHas('dues', fn ($rows) => $rows->total() === 1);
        $this->get(route('dues.index', ['period' => '2026-02', 'period_end' => '2026-01']))
            ->assertSessionHasErrors('period_end');
    }


    public function test_dues_index_opens_empty_for_selected_apartment(): void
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
            ->get(route('dues.index'))
            ->assertStatus(200)
            ->assertSee('<strong>Varsa kiracıya, yoksa kat malikine</strong>', false)
            ->assertSee('<strong>yalnızca kat malikine</strong>', false)
            ->assertSee('Henüz aidat kaydı yok.');
    }

    public function test_same_day_dues_are_sorted_by_numeric_unit_number(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Sıralama', 'unit_count' => 3]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $ids = [];
        foreach ([10, 2, 1] as $number) {
            $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => (string) $number]);
            $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
                'type' => Account::TYPE_OWNER, 'name' => 'Daire '.$number]);
            $due = Due::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'account_id' => $account->id,
                'due_type' => \App\Enums\DueType::Aidat, 'amount' => 100, 'remaining_amount' => 100,
                'status' => 'unpaid', 'created_at_manual' => null]);
            $due->forceFill(['created_at' => '2026-01-01 '.sprintf('%02d', $number).':00:00'])->save();
            $ids[$number] = $due->id;
        }
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        foreach (['asc', 'desc'] as $direction) {
            $this->get(route('dues.index', ['sort_by' => 'created_at', 'sort_direction' => $direction]))
                ->assertOk()->assertViewHas('dues', fn ($dues) => $dues->pluck('id')->all() === [$ids[1], $ids[2], $ids[10]]);
        }
    }

    public function test_selected_account_due_create_uses_the_statement_heading(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 1,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create([
            'apartment_id' => $apartment->id,
            'unit_no' => '1',
        ]);
        $account = Account::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'type' => Account::TYPE_OWNER,
            'name' => 'Salih Sayan',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.create', ['account_id' => $account->id, 'due_type' => 'aidat']))
            ->assertOk()
            ->assertSee('Daire 01')
            ->assertSee('Salih Sayan (Kat Maliki)', false)
            ->assertSee('Borçlandır')
            ->assertSee('text-base font-semibold text-slate-800', false)
            ->assertSee(route('accounts.show', $account), false)
            ->assertSee('disabled', false)
            ->assertSee('name="account_id" value="'.$account->id.'"', false);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.create', ['due_type' => 'aidat']))
            ->assertOk()
            ->assertSee('Aidatlar')
            ->assertSee(route('dues.index'), false)
            ->assertSee('text-lg font-semibold text-slate-800">Aidat Borçlandır', false)
            ->assertSee('Tek hesaba birebir borçlandırma oluşturun.')
            ->assertSee('Geri')
            ->assertSee('history.back()', false)
            ->assertDontSee('Toplu Borçlandır')
            ->assertSee('name="account_id"', false)
            ->assertDontSee('Aidatlara Dön')
            ->assertDontSee('bg-slate-100 cursor-not-allowed', false)
            ->assertDontSee('text-base font-semibold text-slate-800', false);
    }

    public function test_search_form_preserves_active_filters(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 1,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Ahmet Yılmaz', 'is_active' => true]);

        Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'created_at_manual' => '2026-01-01', 'period' => '2026-01',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => now()->addMonth()->format('Y-m-d'),
            'status' => 'unpaid',
            'description' => 'Ocak 2026 aidatı',
            'is_imported' => true,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.index', [
                'created_at_manual' => '2026-01-01', 'period' => '2026-01',
                'status' => 'unpaid',
                'source' => 'import',
                'unit_id' => (string) $unit->id,
                'account_type' => 'owner',
                'show_imported' => '1',
                'sort_by' => 'amount',
                'sort_direction' => 'asc',
            ]))
            ->assertStatus(200)
            ->assertSee('Ocak 2026 aidatı')
            ->assertDontSee('name="show_imported"', false)
            ->assertSee('name="unit_id" value="' . $unit->id . '"', false)
            ->assertDontSee('name="account_type"', false)
            ->assertSee('name="sort_by" value="amount"', false)
            ->assertSee('name="sort_direction" value="asc"', false);

        // Word-based search should match descriptions with separators between words
        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.index', ['search' => '2026 Ocak', 'show_imported' => '1']))
            ->assertStatus(200)
            ->assertSee('Ocak 2026 aidatı');

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.index', ['search' => 'Ahmet Yılmaz', 'show_imported' => '1']))
            ->assertStatus(200)
            ->assertSee('Ocak 2026 aidatı');
    }

    public function test_index_always_includes_imported_dues_with_database_pagination(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Devir Testi', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_OWNER, 'name' => 'Test Hesabı']);
        foreach (range(0, 25) as $row) {
            $imported = $row % 2 === 0;
            Due::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'account_id' => $account->id,
                'due_type' => \App\Enums\DueType::Aidat, 'created_at_manual' => '2026-01-01',
                'amount' => 100, 'remaining_amount' => 100, 'status' => 'unpaid', 'is_imported' => $imported]);
        }
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        foreach ([[] , ['show_imported' => '1'], ['show_imported' => '0'], []] as $query) {
            $this->get(route('dues.index', $query))->assertOk()
                ->assertDontSee('name="show_imported"', false)
                ->assertViewHas('dues', fn ($dues) => $dues->total() === 26
                    && $dues->count() === 25 && $dues->contains('is_imported', true));
        }
        $this->get(route('dues.index', ['page' => 2]))->assertOk()
            ->assertViewHas('dues', fn ($dues) => $dues->total() === 26 && $dues->count() === 1);
    }

    public function test_status_filter_matches_computed_status(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 1,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'type' => Account::TYPE_OWNER,
            'name' => 'Kat Maliki',
            'is_active' => true,
        ]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));

        $paidDue = Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-01-01', 'period' => '2026-01',
            'amount' => 500,
            'remaining_amount' => 0,
            'due_date' => '2026-01-31',
            'status' => 'paid',
            'description' => 'Ödenmiş aidat',
        ]);
        $partialDue = Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-02-01', 'period' => '2026-02',
            'amount' => 500,
            'remaining_amount' => 200,
            'due_date' => '2026-02-28',
            'status' => 'partial',
            'description' => 'Kısmen ödenmiş aidat',
        ]);
        $overdueDue = Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2025-01-01', 'period' => '2025-01',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => now()->subMonth()->format('Y-m-d'),
            'status' => 'unpaid',
            'description' => 'Gecikmiş aidat',
        ]);
        $pendingDue = Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-12-01', 'period' => '2026-12',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => now()->addMonth()->format('Y-m-d'),
            'status' => 'unpaid',
            'description' => 'Bekleyen aidat',
        ]);

        $base = $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user);

        $base->get(route('dues.index', ['status' => 'paid']))
            ->assertStatus(200)
            ->assertSee('Ödenmiş aidat')
            ->assertDontSee('Kısmen ödenmiş aidat')
            ->assertDontSee('Gecikmiş aidat')
            ->assertDontSee('Bekleyen aidat');

        $base->get(route('dues.index', ['status' => 'partial']))
            ->assertStatus(200)
            ->assertSee('Kısmen ödenmiş aidat')
            ->assertDontSee('Ödenmiş aidat')
            ->assertDontSee('Gecikmiş aidat')
            ->assertDontSee('Bekleyen aidat');

        $base->get(route('dues.index', ['status' => 'overdue']))
            ->assertStatus(200)
            ->assertSee('Gecikmiş aidat')
            ->assertDontSee('Ödenmiş aidat')
            ->assertDontSee('Kısmen ödenmiş aidat')
            ->assertDontSee('Bekleyen aidat');

        $base->get(route('dues.index', ['status' => 'unpaid']))
            ->assertStatus(200)
            ->assertSee('Bekleyen aidat')
            ->assertDontSee('Ödenmiş aidat')
            ->assertDontSee('Kısmen ödenmiş aidat')
            ->assertDontSee('Gecikmiş aidat');

        $base->get(route('dues.index'))
            ->assertStatus(200)
            ->assertSee('Ödenmiş aidat')
            ->assertSee('Kısmen ödenmiş aidat')
            ->assertSee('Gecikmiş aidat')
            ->assertSee('Bekleyen aidat');
    }

    public function test_dues_index_lists_only_selected_apartment_dues(): void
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
            'type' => 'resident',
            'name' => 'Birinci Apartman Hesabı',
        ]);
        $secondAccount = Account::create([
            'apartment_id' => $secondApartment->id,
            'type' => 'resident',
            'name' => 'İkinci Apartman Hesabı',
        ]);

        Due::create([
            'apartment_id' => $firstApartment->id,
            'account_id' => $firstAccount->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 100,
            'status' => 'unpaid',
        ]);
        Due::create([
            'apartment_id' => $secondApartment->id,
            'account_id' => $secondAccount->id,
            'created_at_manual' => '2026-06-01', 'period' => '2026-06',
            'amount' => 200,
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $secondApartment->id])
            ->actingAs($user)
            ->get(route('dues.index'))
            ->assertStatus(200)
            ->assertSee('İkinci Apartman Hesabı')
            ->assertDontSee('Birinci Apartman Hesabı');
    }

    public function test_user_can_create_equal_dues_from_expenses_with_multiple_category_filter(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 2,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $this->grantPaidFeatures($apartment);
        $unitOne = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $unitTwo = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $accountOne = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitOne->id, 'type' => Account::TYPE_OWNER, 'name' => '1. Daire Maliki', 'is_active' => true]);
        $accountTwo = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitTwo->id, 'type' => Account::TYPE_OWNER, 'name' => '2. Daire Maliki', 'is_active' => true]);
        $unitOne->update(['owner_account_id' => $accountOne->id, 'occupant_account_id' => $accountOne->id]);
        $unitTwo->update(['owner_account_id' => $accountTwo->id, 'occupant_account_id' => $accountTwo->id]);
        $dueCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Demirbaş', 'type' => Category::TYPE_INCOME, 'allow_malik_payi' => true]);
        $fixtureCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Demirbaş Gideri', 'type' => Category::TYPE_EXPENSE]);
        $elevatorCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Asansör', 'type' => Category::TYPE_EXPENSE]);
        $cleaningCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Temizlik', 'type' => Category::TYPE_EXPENSE]);
        $fixtureExpense = Expense::create(['apartment_id' => $apartment->id, 'category_id' => $fixtureCategory->id, 'category' => $fixtureCategory->name, 'amount' => 1000, 'expense_date' => '2026-04-10', 'period_month' => '2026-04-01']);
        $elevatorExpense = Expense::create(['apartment_id' => $apartment->id, 'category_id' => $elevatorCategory->id, 'category' => $elevatorCategory->name, 'amount' => 500, 'expense_date' => '2026-04-12', 'period_month' => '2026-04-01']);
        Expense::create(['apartment_id' => $apartment->id, 'category_id' => $cleaningCategory->id, 'category' => $cleaningCategory->name, 'amount' => 900, 'expense_date' => '2026-04-13', 'period_month' => '2026-04-01']);

        $response = $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_EXPENSES,
                'distribution_type' => DueBatch::DISTRIBUTION_EQUAL,
                'created_at_manual' => '2026-05-01', 'period' => '2026-05',
                'due_date' => '2026-05-31',
                'due_type' => \App\Enums\DueType::MalikPayi->value,
                'category_id' => $dueCategory->id,
                'source_period' => '2026-04',
                'selected_expense_ids' => $fixtureExpense->id . ',' . $elevatorExpense->id,
                'description' => 'Nisan demirbaş ve asansör giderleri',
            ]);

        $this->assertSame(302, $response->status());
        $response->assertSessionHasNoErrors();
        $this->assertSame(route('dues.index'), $response->headers->get('Location'));

        $this->assertDatabaseHas('due_batches', [
            'apartment_id' => $apartment->id,
            'source_type' => DueBatch::SOURCE_EXPENSES,
            'source_amount' => 1500,
        ]);
        $this->assertDatabaseHas('dues', ['account_id' => $accountOne->id, 'amount' => 750]);
        $this->assertDatabaseHas('dues', ['account_id' => $accountTwo->id, 'amount' => 750]);
        $this->assertDatabaseHas('account_transactions', ['account_id' => $accountOne->id, 'type' => 'debit', 'amount' => 750]);
        $this->assertDatabaseHas('account_transactions', ['account_id' => $accountTwo->id, 'type' => 'debit', 'amount' => 750]);
    }

    public function test_user_can_create_equal_dues_from_manual_total(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 2]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unitOne = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $unitTwo = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $accountOne = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitOne->id, 'type' => Account::TYPE_OWNER, 'name' => '1. Daire Maliki', 'is_active' => true]);
        $accountTwo = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitTwo->id, 'type' => Account::TYPE_OWNER, 'name' => '2. Daire Maliki', 'is_active' => true]);
        $unitOne->update(['owner_account_id' => $accountOne->id, 'occupant_account_id' => $accountOne->id]);
        $unitTwo->update(['owner_account_id' => $accountTwo->id, 'occupant_account_id' => $accountTwo->id]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_MANUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_EQUAL,
                'created_at_manual' => '2026-05-01', 'period' => '2026-05',
                'due_date' => '2026-05-31',
                'due_type' => \App\Enums\DueType::Aidat->value,
                'category_id' => $category->id,
                'source_amount' => 1200,
                'description' => 'Mayıs aidatı',
            ])
            ->assertRedirect(route('dues.index'));

        $this->assertDatabaseHas('dues', ['account_id' => $accountOne->id, 'amount' => 600]);
        $this->assertDatabaseHas('dues', ['account_id' => $accountTwo->id, 'amount' => 600]);
        $this->assertDatabaseHas('account_transactions', ['account_id' => $accountOne->id, 'type' => 'debit', 'amount' => 600]);
        $this->assertDatabaseHas('account_transactions', ['account_id' => $accountTwo->id, 'type' => 'debit', 'amount' => 600]);
    }

    public function test_user_can_create_individual_due(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Kiracı', 'is_active' => true]);
        $account->tenantAssignments()->create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'move_in_date' => '2026-01-01']);
        Category::createDefaultsFor($apartment->id);
        $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Kumanda', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_INDIVIDUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL,
                'created_at_manual' => '2026-05-01', 'period' => '2026-05',
                'due_date' => '2026-05-31',
                'due_type' => \App\Enums\DueType::Aidat->value,
                'category_id' => $category->id,
                'account_id' => $account->id,
                'individual_amount' => 450,
                'description' => 'Kumanda bedeli',
            ])
            ->assertRedirect(route('dues.index'));

        $this->assertDatabaseHas('dues', [
            'account_id' => $account->id,
            'category_id' => $category->id,
            'amount' => 450,
            'description' => 'Kumanda bedeli',
        ]);
        $this->assertDatabaseHas('account_transactions', [
            'account_id' => $account->id,
            'type' => 'debit',
            'amount' => 450,
            'description' => 'Kumanda bedeli',
        ]);
    }

    public function test_created_due_debit_is_visible_on_accounts_index(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $account = Account::create(['apartment_id' => $apartment->id, 'type' => Account::TYPE_OWNER, 'name' => '1. Daire Maliki', 'is_active' => true]);
        AccountTransaction::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'type' => 'debit',
            'description' => 'Mayıs aidatı',
            'amount' => 600,
            'transaction_date' => '2026-05-31',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('accounts.index'))
            ->assertStatus(200)
            ->assertSee('600,00 TL');
    }

    public function test_due_payment_redirects_back_to_account_page(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Kiracı', 'is_active' => true]);
        $cashBox = \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->from(route('dues.index'))
            ->post(route('dues.payment.store', $due), [
                'cash_box_id' => $cashBox->id,
                'amount' => 500,
                'payment_date' => '2026-05-31',
            ])
            ->assertRedirect(route('dues.index'));

        $this->assertDatabaseHas('dues', [
            'id' => $due->id,
            'status' => 'paid',
            'remaining_amount' => 0,
        ]);
    }

    public function test_due_show_uses_the_shared_heading(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'type' => Account::TYPE_TENANT,
            'name' => 'Tekin İdigü',
            'is_active' => true,
        ]);
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $account->id,
            'due_type' => 'aidat',
            'description' => 'Mayıs aidatı',
            'amount' => 750,
            'remaining_amount' => 750,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.show', $due))
            ->assertOk()
            ->assertSee('Aidatlar')
            ->assertSee(route('dues.index'), false)
            ->assertSee('Tekin İdigü')
            ->assertSee('Mayıs aidatı')
            ->assertSee('text-xl font-bold text-slate-900', false)
            ->assertDontSee('<span>Detaylar</span>', false)
            ->assertSee('Borç Türü')
            ->assertSee('(Kiracı Öncelikli)')
            ->assertDontSee('<details class="group" open>', false)
            ->assertSee('Daire 01')
            ->assertSee('Aidatlara Dön')
            ->assertDontSee('Aidat Detayı');
    }

    public function test_due_detail_page_shows_transfer_button_for_open_due(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $tenantAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Kiracı', 'is_active' => true]);
        $ownerAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Kat Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $tenantAccount->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.show', $due))
            ->assertStatus(200)
            ->assertSee('Borç Aktar')
            ->assertSee('Kat Maliki')
            ->assertSee('Kiracı');
    }

    public function test_due_detail_page_hides_transfer_button_for_paid_due(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $tenantAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Kiracı', 'is_active' => true]);
        Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Kat Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $tenantAccount->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 0,
            'due_date' => '2026-05-31',
            'status' => 'paid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.show', $due))
            ->assertStatus(200)
            ->assertDontSee('Borç Aktar');
    }

    public function test_user_can_transfer_unpaid_due_to_another_unit_account(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $tenantAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Kiracı', 'is_active' => true]);
        $ownerAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Kat Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $tenantAccount->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
        ]);
        AccountTransaction::create([
            'apartment_id' => $apartment->id,
            'account_id' => $tenantAccount->id,
            'transactionable_type' => Due::class,
            'transactionable_id' => $due->id,
            'type' => 'debit',
            'description' => 'Mayıs aidatı',
            'amount' => 500,
            'transaction_date' => '2026-05-31',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.transfer', $due), ['target_account_id' => $ownerAccount->id])
            ->assertRedirect(route('accounts.show', $tenantAccount->id));

        $this->assertDatabaseHas('dues', [
            'id' => $due->id,
            'account_id' => $ownerAccount->id,
            'unit_id' => $unit->id,
        ]);
        $this->assertDatabaseHas('account_transactions', [
            'transactionable_type' => Due::class,
            'transactionable_id' => $due->id,
            'account_id' => $ownerAccount->id,
            'type' => 'debit',
            'amount' => 500,
        ]);
        $this->assertDatabaseMissing('account_transactions', [
            'transactionable_type' => Due::class,
            'transactionable_id' => $due->id,
            'account_id' => $tenantAccount->id,
        ]);
    }

    public function test_due_transfer_rejects_paid_due(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $tenantAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Kiracı', 'is_active' => true]);
        $ownerAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Kat Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $tenantAccount->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 0,
            'due_date' => '2026-05-31',
            'status' => 'paid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->from(route('dues.show', $due))
            ->post(route('dues.transfer', $due), ['target_account_id' => $ownerAccount->id])
            ->assertRedirect(route('dues.show', $due))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dues', [
            'id' => $due->id,
            'account_id' => $tenantAccount->id,
        ]);
    }

    public function test_due_transfer_rejects_target_account_from_other_unit(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 2]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unitOne = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $unitTwo = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $tenantAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitOne->id, 'type' => Account::TYPE_TENANT, 'name' => 'Kiracı', 'is_active' => true]);
        $otherUnitOwner = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitTwo->id, 'type' => Account::TYPE_OWNER, 'name' => '2. Daire Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unitOne->id,
            'account_id' => $tenantAccount->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->from(route('dues.show', $due))
            ->post(route('dues.transfer', $due), ['target_account_id' => $otherUnitOwner->id])
            ->assertRedirect(route('dues.show', $due))
            ->assertSessionHasErrors('target_account_id');

        $this->assertDatabaseHas('dues', [
            'id' => $due->id,
            'account_id' => $tenantAccount->id,
        ]);
    }

    public function test_due_detail_page_shows_transfer_button_for_passive_account_due(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $inactiveTenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Eski Kiracı', 'is_active' => false]);
        Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Kat Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $inactiveTenant->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.show', $due))
            ->assertStatus(200)
            ->assertSee('Borç Aktar')
            ->assertSee('Kat Maliki');
    }

    public function test_user_can_transfer_unpaid_due_from_passive_account_to_active_account(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $inactiveTenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Eski Kiracı', 'is_active' => false]);
        $ownerAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Kat Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $inactiveTenant->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.transfer', $due), ['target_account_id' => $ownerAccount->id])
            ->assertRedirect(route('accounts.show', $inactiveTenant->id));

        $this->assertDatabaseHas('dues', [
            'id' => $due->id,
            'account_id' => $ownerAccount->id,
            'unit_id' => $unit->id,
        ]);
    }

    public function test_due_detail_page_shows_transfer_button_when_account_lacks_unit_id(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $inactiveTenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => null, 'type' => Account::TYPE_TENANT, 'name' => 'Eski Kiracı', 'is_active' => false]);
        Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Kat Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $inactiveTenant->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.show', $due))
            ->assertStatus(200)
            ->assertSee('Borç Aktar')
            ->assertSee('Kat Maliki');
    }

    public function test_user_can_transfer_imported_due_from_passive_account(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $inactiveTenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Eski Kiracı', 'is_active' => false]);
        $ownerAccount = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Kat Maliki', 'is_active' => true]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $due = Due::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'account_id' => $inactiveTenant->id,
            'category_id' => $category->id,
            'created_at_manual' => '2026-05-01', 'period' => '2026-05',
            'amount' => 500,
            'remaining_amount' => 500,
            'due_date' => '2026-05-31',
            'status' => 'unpaid',
            'is_imported' => true,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.transfer', $due), ['target_account_id' => $ownerAccount->id])
            ->assertRedirect(route('accounts.show', $inactiveTenant->id));

        $this->assertDatabaseHas('dues', [
            'id' => $due->id,
            'account_id' => $ownerAccount->id,
            'unit_id' => $unit->id,
            'is_imported' => true,
        ]);
    }

    public function test_batch_due_does_not_appear_as_deleted_plan_in_due_plans_page(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 2]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $this->grantPaidFeatures($apartment);
        $unitOne = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $unitTwo = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $accountOne = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitOne->id, 'type' => Account::TYPE_OWNER, 'name' => '1. Daire Maliki', 'is_active' => true]);
        $accountTwo = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitTwo->id, 'type' => Account::TYPE_OWNER, 'name' => '2. Daire Maliki', 'is_active' => true]);
        $unitOne->update(['owner_account_id' => $accountOne->id, 'occupant_account_id' => $accountOne->id]);
        $unitTwo->update(['owner_account_id' => $accountTwo->id, 'occupant_account_id' => $accountTwo->id]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        DuePlan::create([
            'apartment_id' => $apartment->id,
            'category_id' => null,
            'name' => 'Aidat Kararı',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'due_type' => \App\Enums\DueType::Aidat,
            'amount_type' => DuePlan::AMOUNT_TYPE_MONTHLY,
            'monthly_amount' => 1000,
            'distribution_type' => DuePlan::DISTRIBUTION_EQUAL,
            'due_day' => 1,
            'generate_day' => 1,
            'is_active' => true,
            'auto_generate' => false,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_MANUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_EQUAL,
                'created_at_manual' => '2026-05-01', 'period' => '2026-05',
                'due_date' => '2026-05-31',
                'due_type' => \App\Enums\DueType::Aidat->value,
                'category_id' => $category->id,
                'source_amount' => 1200,
                'description' => 'Mayıs aidatı',
            ])
            ->assertRedirect(route('dues.index'));

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('due-plans.index'))
            ->assertStatus(200)
            ->assertSee('Aidat Planı')
            ->assertDontSee('Silinmiş Plan')
            ->assertSee('Mayıs 2026')
            ->assertSee('Oluşturulmadı');
    }

    public function test_plan_generated_month_appears_in_due_plans_page(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 2]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $this->grantPaidFeatures($apartment);
        $unitOne = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $unitTwo = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $accountOne = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitOne->id, 'type' => Account::TYPE_OWNER, 'name' => '1. Daire Maliki', 'is_active' => true]);
        $accountTwo = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unitTwo->id, 'type' => Account::TYPE_OWNER, 'name' => '2. Daire Maliki', 'is_active' => true]);
        $unitOne->update(['owner_account_id' => $accountOne->id, 'occupant_account_id' => $accountOne->id]);
        $unitTwo->update(['owner_account_id' => $accountTwo->id, 'occupant_account_id' => $accountTwo->id]);
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $plan = DuePlan::create([
            'apartment_id' => $apartment->id,
            'category_id' => null,
            'name' => 'Aidat Kararı',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'due_type' => \App\Enums\DueType::Aidat,
            'amount_type' => DuePlan::AMOUNT_TYPE_MONTHLY,
            'monthly_amount' => 1000,
            'distribution_type' => DuePlan::DISTRIBUTION_EQUAL,
            'due_day' => 1,
            'generate_day' => 1,
            'is_active' => true,
            'auto_generate' => false,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('due-plans.generate-month', $plan), [
                'period' => '2026-06',
                'description' => 'Haziran 2026 aidatı',
            ])
            ->assertRedirect(route('dues.index'));

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('due-plans.index'))
            ->assertStatus(200)
            ->assertSee('Aidat Planı')
            ->assertSee('Plan Ayları')
            ->assertSee('Haziran 2026')
            ->assertSee('Tamamlandı');
    }

    public function test_incomplete_period_can_be_regenerated_from_plan_page(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 4]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $this->grantPaidFeatures($apartment);
        $units = [];
        $accounts = [];
        for ($i = 1; $i <= 4; $i++) {
            $units[$i] = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => (string) $i]);
            $accounts[$i] = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $units[$i]->id, 'type' => Account::TYPE_OWNER, 'name' => "{$i}. Daire Maliki", 'is_active' => true]);
            $units[$i]->update(['owner_account_id' => $accounts[$i]->id, 'occupant_account_id' => $accounts[$i]->id]);
        }
        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $plan = DuePlan::create([
            'apartment_id' => $apartment->id,
            'category_id' => null,
            'name' => 'Aidat Kararı',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'due_type' => \App\Enums\DueType::Aidat,
            'amount_type' => DuePlan::AMOUNT_TYPE_MONTHLY,
            'monthly_amount' => 1000,
            'distribution_type' => DuePlan::DISTRIBUTION_EQUAL,
            'due_day' => 1,
            'generate_day' => 1,
            'is_active' => true,
            'auto_generate' => false,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('due-plans.generate-month', $plan), ['period' => '2026-06'])
            ->assertRedirect(route('dues.index'));

        $batch = DueBatch::query()->where('due_plan_id', $plan->id)->forMonth('2026-06')->first();
        $this->assertNotNull($batch);
        $this->assertIsArray($batch->distribution_snapshot);
        $this->assertCount(4, $batch->distribution_snapshot);

        // Bir dairenin aidatını sil (soft delete)
        $dueToDelete = $batch->dues()->first();
        $dueToDelete->transactions()->delete();
        $dueToDelete->delete();

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('due-plans.index'))
            ->assertStatus(200)
            ->assertSee('Haziran 2026')
            ->assertSee('Eksik')
            ->assertSee('3 / 4');

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('due-plans.regenerate-period', $plan), ['period' => '2026-06'])
            ->assertRedirect(route('due-plans.index', ['year' => 2026]));

        $this->assertCount(4, $batch->fresh()->dues);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('due-plans.index'))
            ->assertStatus(200)
            ->assertSee('Haziran 2026')
            ->assertSee('Tamamlandı');
    }

    public function test_plan_uses_system_aidat_category(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-01-15 12:00:00'));
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $this->grantPaidFeatures($apartment);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Maliki', 'is_active' => true]);
        $unit->update(['owner_account_id' => $account->id, 'occupant_account_id' => $account->id]);
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $otherCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Başka Kategori', 'allow_malik_payi' => true]);
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        $page = $this->get(route('due-plans.index', ['year' => 2026, 'new' => 1]));
        $page->assertOk()->assertSeeTextInOrder([
            'Oluşacak Aidat Açıklaması',
            'Borç Türü: Daire Sakini Borcu',
            'Kategori: Genel Aidat',
            'Borçlanacak Kişiler',
            'Daire Sakinleri',
            'İlgili dönemde dairede kiracı varsa borç kiracıya, yoksa kat malikine yazılır.',
        ]);
        $this->assertSame(\App\Enums\DueType::Aidat, $page->viewData('plan')->due_type);
        $this->assertSame($apartment->default_aidat_category_id, $page->viewData('plan')->category_id);


        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->saveAidatPlan([
                'plan_year' => 2026,
                'current_month_action' => 'create',
                'due_type' => 'malik_payi',
                'category_id' => $otherCategory->id,
                'monthly_amount' => 1000,
                'distribution_type' => 'equal',
                'due_day' => 1,
                'generate_day' => 1,
                'generation_mode' => 'on_schedule',
                'is_active' => true,
            ])
            ->assertRedirect(route('due-plans.index', ['year' => 2026]));

        $plan = DuePlan::query()->where('apartment_id', $apartment->id)->first();
        $this->assertNotNull($plan);
        $this->assertNotNull($plan->category_id);

        $category = Category::query()->find($plan->category_id);
        $this->assertNotNull($category);
        $this->assertEquals('Genel Aidat', $category->name);
        $this->assertEquals(Category::TYPE_INCOME, $category->type);
        $this->assertTrue($category->is_system);
        $this->assertSame(\App\Enums\DueType::Aidat, $plan->due_type);
        $this->assertSame($apartment->default_aidat_category_id, $plan->category_id);
        $due = Due::where('due_batch_id', $plan->batches()->firstOrFail()->id)->firstOrFail();
        $this->assertSame(\App\Enums\DueType::Aidat, $due->due_type);
        $this->assertSame($category->id, $due->category_id);
        $this->assertSame(\App\Enums\DueType::Aidat, $due->batch->due_type);

    }

    public function test_auto_generate_skips_partial_period(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 4]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $units = [];
        $accounts = [];
        for ($i = 1; $i <= 4; $i++) {
            $units[$i] = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => (string) $i]);
            $accounts[$i] = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $units[$i]->id, 'type' => Account::TYPE_OWNER, 'name' => "{$i}. Daire Maliki", 'is_active' => true]);
            $units[$i]->update(['owner_account_id' => $accounts[$i]->id, 'occupant_account_id' => $accounts[$i]->id]);
        }

        // Service kullanarak sistem Aidat kategorisini al
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $reconciliation = new \App\Support\AidatPeriodReconciliation();
        $category = $reconciliation->categoryFor($apartment);

        $plan = DuePlan::create([
            'apartment_id' => $apartment->id,
            'category_id' => $category->id,
            'name' => 'Aidat Kararı',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
            'due_type' => \App\Enums\DueType::Aidat,
            'amount_type' => DuePlan::AMOUNT_TYPE_MONTHLY,
            'monthly_amount' => 1000,
            'distribution_type' => DuePlan::DISTRIBUTION_EQUAL,
            'due_day' => 1,
            'generate_day' => 1,
            'is_active' => true,
            'auto_generate' => true,
        ]);

        // Bir hesaba manuel Aidat borcu oluştur
        Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $accounts[1]->id,
            'unit_id' => $units[1]->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-06-01', 'period' => '2026-06',
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => '2026-06-01',
            'status' => 'unpaid',
        ]);

        // Kısmi dönem kontrolünde yalnızca bu planın kendi kaydı dikkate alınır.
        $batch = DueBatch::create([
            'apartment_id' => $apartment->id,
            'due_plan_id' => $plan->id,
            'due_type' => 'aidat',
            'category_id' => $category->id,
            'source_type' => 'manual',
            'distribution_type' => 'equal',
            'created_at_manual' => '2026-06-01', 'period' => '2026-06',
            'source_amount' => 1000,
        ]);
        Due::where('account_id', $accounts[1]->id)->update(['due_batch_id' => $batch->id]);

        // Komut generate_day kontrolü nedeniyle çalışmaz, reconciliation mantığını test edelim
        $reconciliationResult = $reconciliation->reconcile($plan, '2026-06');
        $this->assertGreaterThan(0, count($reconciliationResult['completed_account_ids']));
        $this->assertGreaterThan(0, $reconciliationResult['target_accounts']->count());

        // createDuesForPeriod ile allowPartial=false çağrısı
        $controller = new \App\Http\Controllers\DuePlanController($reconciliation);
        $count = $controller->createDuesForPeriod($plan, '2026-06', null, false);

        // Yeni borç oluşturulmamalı (kısmi dönem, allowPartial=false)
        $this->assertEquals(0, $count);

        // Sadece 1 borç olmalı (manuel olan)
        $this->assertDatabaseCount('dues', 1);
        $this->assertDatabaseHas('dues', [
            'account_id' => $accounts[1]->id,
            'created_at_manual' => '2026-06-01 00:00:00',
        ]);
    }

    public function test_dashboard_popup_shows_for_manager_on_partial_period(): void
    {
        $this->markTestSkipped('SQLite does not support DATE_FORMAT function');

        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 4]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $units = [];
        $accounts = [];
        for ($i = 1; $i <= 4; $i++) {
            $units[$i] = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => (string) $i]);
            $accounts[$i] = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $units[$i]->id, 'type' => Account::TYPE_OWNER, 'name' => "{$i}. Daire Maliki", 'is_active' => true]);
            $units[$i]->update(['owner_account_id' => $accounts[$i]->id, 'occupant_account_id' => $accounts[$i]->id]);
        }

        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'is_system' => true, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $plan = DuePlan::create([
            'apartment_id' => $apartment->id,
            'category_id' => $category->id,
            'name' => 'Aidat Kararı',
            'start_date' => now()->subMonth()->startOfMonth()->toDateString(),
            'end_date' => now()->addMonth()->endOfMonth()->toDateString(),
            'due_type' => \App\Enums\DueType::Aidat,
            'amount_type' => DuePlan::AMOUNT_TYPE_MONTHLY,
            'monthly_amount' => 1000,
            'distribution_type' => DuePlan::DISTRIBUTION_EQUAL,
            'due_day' => 1,
            'generate_day' => now()->day,
            'is_active' => true,
            'auto_generate' => true,
        ]);

        // Bir hesaba manuel Aidat borcu oluştur
        Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $accounts[1]->id,
            'unit_id' => $units[1]->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'period' => now()->format('Y-m'),
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => now()->format('Y-m-d'),
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Eksik Aidat Oluşturulsun mu?')
            ->assertSee('1 hesapta Aidat borcu zaten bulunuyor')
            ->assertSee('Kalan 3 hesap');
    }

    public function test_dashboard_popup_creates_only_missing_dues(): void
    {
        $this->markTestSkipped('SQLite does not support DATE_FORMAT function');

        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 4]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $units = [];
        $accounts = [];
        for ($i = 1; $i <= 4; $i++) {
            $units[$i] = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => (string) $i]);
            $accounts[$i] = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $units[$i]->id, 'type' => Account::TYPE_OWNER, 'name' => "{$i}. Daire Maliki", 'is_active' => true]);
            $units[$i]->update(['owner_account_id' => $accounts[$i]->id, 'occupant_account_id' => $accounts[$i]->id]);
        }

        $category = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'is_system' => true, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $plan = DuePlan::create([
            'apartment_id' => $apartment->id,
            'category_id' => $category->id,
            'name' => 'Aidat Kararı',
            'start_date' => now()->subMonth()->startOfMonth()->toDateString(),
            'end_date' => now()->addMonth()->endOfMonth()->toDateString(),
            'due_type' => \App\Enums\DueType::Aidat,
            'amount_type' => DuePlan::AMOUNT_TYPE_MONTHLY,
            'monthly_amount' => 1000,
            'distribution_type' => DuePlan::DISTRIBUTION_EQUAL,
            'due_day' => 1,
            'generate_day' => now()->day,
            'is_active' => true,
            'auto_generate' => true,
        ]);

        // Bir hesaba manuel Aidat borcu oluştur
        $manualDue = Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $accounts[1]->id,
            'unit_id' => $units[1]->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'period' => now()->format('Y-m'),
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => now()->format('Y-m-d'),
            'status' => 'unpaid',
        ]);

        $period = now()->format('Y-m');
        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('due-plans.generate-month', $plan), [
                'period' => $period,
            ])
            ->assertRedirect(route('dues.index'));

        // Toplam 4 borç olmalı (1 manuel + 3 plan)
        $this->assertDatabaseCount('dues', 4);

        // Manuel borç değişmemeli
        $this->assertDatabaseHas('dues', [
            'id' => $manualDue->id,
            'account_id' => $accounts[1]->id,
            'amount' => 250,
        ]);

        // Diğer 3 hesapta plan borcu olmalı
        for ($i = 2; $i <= 4; $i++) {
            $this->assertDatabaseHas('dues', [
                'account_id' => $accounts[$i]->id,
                'created_at_manual' => $period.'-01', 'period' => $period,
                'due_type' => \App\Enums\DueType::Aidat,
                'category_id' => $category->id,
            ]);
        }
    }

    public function test_aidat_uniqueness_prevents_duplicate_manual_creation(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Maliki', 'is_active' => true]);
        $unit->update(['owner_account_id' => $account->id, 'occupant_account_id' => $account->id]);

        // Service kullanarak sistem Aidat kategorisini al
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $reconciliation = new \App\Support\AidatPeriodReconciliation();
        $category = $reconciliation->categoryFor($apartment);

        // İlk Aidat borcu
        Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-06-01', 'period' => '2026-06',
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => '2026-06-01',
            'status' => 'unpaid',
        ]);

        // Aynı hesap/dönem için ikinci Aidat borcu oluşturmaya çalış (manuel batch)
        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_MANUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_EQUAL,
                'created_at_manual' => '2026-06-01', 'period' => '2026-06',
                'due_date' => '2026-06-01',
                'due_type' => \App\Enums\DueType::Aidat->value,
                'category_id' => $category->id,
                'source_amount' => 500,
            ])
            ->assertSessionHasErrors('category_id')
            ->assertSessionMissing('status');

        $this->assertDatabaseCount('due_batches', 0);
        $this->assertDatabaseCount('dues', 1);
    }

    public function test_aidat_uniqueness_prevents_duplicate_on_update(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 2]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit1 = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $unit2 = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $account1 = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit1->id, 'type' => Account::TYPE_OWNER, 'name' => 'Maliki 1', 'is_active' => true]);
        $account2 = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit2->id, 'type' => Account::TYPE_OWNER, 'name' => 'Maliki 2', 'is_active' => true]);
        $unit1->update(['owner_account_id' => $account1->id, 'occupant_account_id' => $account1->id]);
        $unit2->update(['owner_account_id' => $account2->id, 'occupant_account_id' => $account2->id]);

        // Service kullanarak sistem Aidat kategorisini al
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $reconciliation = new \App\Support\AidatPeriodReconciliation();
        $category = $reconciliation->categoryFor($apartment);

        $due1 = Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account1->id,
            'unit_id' => $unit1->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-06-01', 'period' => '2026-06',
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => '2026-06-01',
            'status' => 'unpaid',
        ]);

        Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account2->id,
            'unit_id' => $unit2->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-06-01', 'period' => '2026-06',
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => '2026-06-01',
            'status' => 'unpaid',
        ]);

        // İlk borcu hesap2'ye taşımaya çalış (hesap2'de zaten Aidat borcu var)
        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->patch(route('dues.update', $due1), [
                'account_id' => $account2->id,
                'unit_id' => $unit2->id,
                'due_type' => \App\Enums\DueType::Aidat->value,
                'category_id' => $category->id,
                'created_at_manual' => '2026-06-01', 'period' => '2026-06',
                'due_date' => '2026-06-01',
                'amount' => 250,
            ])
            ->assertRedirect();

        // Borç değişmemeli
        $this->assertDatabaseHas('dues', [
            'id' => $due1->id,
            'account_id' => $account1->id,
        ]);
    }

    public function test_due_description_and_created_at_manual_can_be_updated(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Maliki', 'is_active' => true]);
        $unit->update(['owner_account_id' => $account->id, 'occupant_account_id' => $account->id]);

        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $reconciliation = new \App\Support\AidatPeriodReconciliation();
        $category = $reconciliation->categoryFor($apartment);

        $due = Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'period' => '2026-06',
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => '2026-06-01',
            'created_at_manual' => '2026-06-01',
            'description' => 'Eski açıklama',
            'status' => 'unpaid',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.edit', $due))
            ->assertOk()
            ->assertSeeText('Aidat, temizlik, elektrik, su, ısınma gibi kullanım ve işletme giderleri için borçlandırma.')
            ->assertSee('<strong>Varsa kiracıya, yoksa kat malikine</strong>', false);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->patch(route('dues.update', $due), [
                'account_id' => $account->id,
                'due_type' => \App\Enums\DueType::Aidat->value,
                'category_id' => $category->id,
                'period' => '2026-06',
                'due_date' => '2026-06-01',
                'amount' => 250,
                'created_at_manual' => '2026-06-15',
                'description' => 'Yeni açıklama',
            ])
            ->assertRedirect(route('dues.show', $due));

        $this->assertDatabaseHas('dues', [
            'id' => $due->id,
            'description' => 'Yeni açıklama',
            'created_at_manual' => '2026-06-15 00:00:00',
        ]);
    }

    public function test_aidat_uniqueness_prevents_duplicate_on_transfer(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account1 = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_TENANT, 'name' => 'Kiracı', 'is_active' => true]);
        $account2 = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Maliki', 'is_active' => true]);
        $unit->update(['owner_account_id' => $account2->id, 'occupant_account_id' => $account1->id]);

        // Service kullanarak sistem Aidat kategorisini al
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $reconciliation = new \App\Support\AidatPeriodReconciliation();
        $category = $reconciliation->categoryFor($apartment);

        $due1 = Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account1->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-06-01', 'period' => '2026-06',
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => '2026-06-01',
            'status' => 'unpaid',
        ]);

        Due::create([
            'apartment_id' => $apartment->id,
            'account_id' => $account2->id,
            'unit_id' => $unit->id,
            'due_type' => \App\Enums\DueType::Aidat,
            'category_id' => $category->id,
            'created_at_manual' => '2026-06-01', 'period' => '2026-06',
            'amount' => 250,
            'remaining_amount' => 250,
            'due_date' => '2026-06-01',
            'status' => 'unpaid',
        ]);

        // Kiracıdan malikiye devir yapmaya çalış (malikide zaten Aidat borcu var)
        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.transfer', $due1), ['target_account_id' => $account2->id])
            ->assertRedirect();

        // Borç değişmemeli
        $this->assertDatabaseHas('dues', [
            'id' => $due1->id,
            'account_id' => $account1->id,
        ]);
    }

    public function test_individual_due_hides_inactive_accounts_and_rejects_direct_submission(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Active Accounts', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $active = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_OWNER, 'name' => 'Visible Owner', 'is_active' => true]);
        $inactive = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_TENANT, 'name' => 'Hidden Former Tenant', 'is_active' => false]);
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        $this->get(route('dues.create', ['due_type' => 'aidat']))->assertOk()
            ->assertViewHas('accounts', fn ($accounts) => $accounts->contains('id', $active->id)
                && ! $accounts->contains('id', $inactive->id))
            ->assertDontSee('Hidden Former Tenant');
        $this->getJson(route('dues.create', ['account_id' => $inactive->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('account_id');
        $this->post(route('dues.store'), [
            'source_type' => DueBatch::SOURCE_INDIVIDUAL,
            'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL,
            'due_type' => 'aidat',
            'account_id' => $inactive->id, 'individual_amount' => 100, 'due_date' => '2026-07-31',
        ])->assertSessionHasErrors('account_id');
        $this->assertDatabaseCount('dues', 0);
        $this->assertDatabaseCount('due_batches', 0);
    }

    public function test_individual_malik_payi_rejects_tenant_and_accepts_owner(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Owners', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $owner = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_OWNER, 'name' => 'Owner', 'is_active' => true]);
        $tenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_TENANT, 'name' => 'Tenant', 'is_active' => true]);
        $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Repair',
            'type' => Category::TYPE_INCOME, 'is_active' => true, 'allow_malik_payi' => true]);
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        $data = ['source_type' => DueBatch::SOURCE_INDIVIDUAL,
            'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL, 'due_type' => 'malik_payi', 'category_id' => $category->id, 'individual_amount' => 100,
            'created_at_manual' => '2026-07-01', 'period' => '2026-07', 'due_date' => '2026-07-31'];
        $this->post(route('dues.store'), $data + ['account_id' => $tenant->id])
            ->assertSessionHasErrors('account_id');
        $this->assertDatabaseCount('due_batches', 0);
        $this->assertDatabaseCount('dues', 0);
        $this->post(route('dues.store'), $data + ['account_id' => $owner->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('dues.index'));
        $this->assertDatabaseHas('dues', ['account_id' => $owner->id, 'due_type' => 'malik_payi']);
        $tenant->tenantAssignments()->create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'move_in_date' => '2026-01-01']);
        $data['due_type'] = 'aidat';
        $data['category_id'] = $apartment->default_aidat_category_id;
        $this->post(route('dues.store'), $data + ['account_id' => $tenant->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('dues.index'));
        $this->assertDatabaseHas('dues', ['account_id' => $tenant->id, 'due_type' => 'aidat']);
    }

    public function test_batch_whole_lira_preview_and_saved_dues_preserve_the_distributed_total(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Tam TL', 'unit_count' => 4]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $this->grantPaidFeatures($apartment);
        foreach ([1, 2, 3, 4] as $number) {
            $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => (string) $number, 'square_meters' => 50 * $number]);
            if ($number === 4) {
                continue;
            }
            $owner = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
                'type' => Account::TYPE_OWNER, 'name' => 'Malik '.$number, 'is_active' => true]);
            $unit->update(['owner_account_id' => $owner->id]);
        }
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);

        $payload = [
            'source_type' => 'manual', 'distribution_type' => 'equal', 'due_type' => 'aidat',
            'source_amount' => '1000', 'round_to_integer' => 1, 'category_id' => $apartment->default_aidat_category_id,
            'created_at_manual' => '2026-07-01', 'due_date' => '2026-07-31',
        ];
        $this->postJson(route('dues.batch.preview-distribution'), [...$payload, 'source_amount' => '1000.01'])
            ->assertUnprocessable()->assertJsonValidationErrors('source_amount');
        $this->postJson(route('dues.batch.preview-distribution'), $payload)->assertOk()
            ->assertExactJson(['total' => 1000, 'counts' => [333 => 2, 334 => 1]]);
        $this->assertDatabaseCount('due_batches', 0);
        $this->post(route('dues.store'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('dues.index'));
        $this->assertSame(['334.00', '333.00', '333.00'], Due::orderBy('unit_id')->pluck('amount')->all());
        $this->assertEquals(1000, DueBatch::sole()->source_amount);

        foreach ([0, 1] as $wholeLira) {
            $duplicate = [...$payload, 'round_to_integer' => $wholeLira];
            $this->postJson(route('dues.batch.preview-distribution'), [...$duplicate, 'category_id' => null])
                ->assertUnprocessable()->assertJsonValidationErrors('category_id');
            $this->postJson(route('dues.batch.preview-distribution'), $duplicate)
                ->assertUnprocessable()->assertJsonPath('errors.category_id.0', 'Temmuz ayında bir hesapta Genel Aidat borçlandırması olduğu için işlem yapılamaz.');
            $this->post(route('dues.store'), $duplicate)
                ->assertSessionHasErrors(['category_id' => 'Temmuz ayında bir hesapta Genel Aidat borçlandırması olduğu için işlem yapılamaz.'])
                ->assertSessionMissing('status');
            $this->assertDatabaseCount('due_batches', 1);
            $this->assertDatabaseCount('dues', 3);
            $this->assertDatabaseCount('account_transactions', 3);
        }

        $decimal = [...$payload, 'round_to_integer' => 0, 'source_amount' => '1000.25',
            'created_at_manual' => '2026-10-01', 'due_date' => '2026-10-31'];
        $this->postJson(route('dues.batch.preview-distribution'), $decimal)->assertOk()
            ->assertExactJson(['total' => 1000.25, 'counts' => ['333.42' => 2, '333.41' => 1]]);
        $this->assertDatabaseCount('due_batches', 1);

        $weighted = [...$payload, 'distribution_type' => 'square_meters', 'created_at_manual' => '2026-08-01', 'due_date' => '2026-08-31'];
        $this->postJson(route('dues.batch.preview-distribution'), $weighted)->assertOk()
            ->assertExactJson(['total' => 1000, 'counts' => [167 => 1, 333 => 1, 500 => 1]]);
        $this->post(route('dues.store'), $weighted)->assertSessionHasNoErrors()->assertRedirect(route('dues.index'));
        $batch = DueBatch::latest('id')->firstOrFail();
        $this->assertSame(['167.00', '333.00', '500.00'], $batch->dues()->orderBy('unit_id')->pluck('amount')->all());
        $this->assertEquals(1000, $batch->source_amount);

        $expense = Expense::create(['apartment_id' => $apartment->id, 'description' => 'Bakım', 'amount' => '1000.25', 'expense_date' => '2026-09-02']);
        $fromExpenses = [...$payload, 'source_type' => 'expenses', 'source_amount' => null, 'source_period' => '2026-09',
            'created_at_manual' => '2026-09-01', 'due_date' => '2026-09-30', 'selected_expense_ids' => (string) $expense->id];
        $this->postJson(route('dues.batch.preview-distribution'), $fromExpenses)->assertOk()
            ->assertExactJson(['total' => 1001, 'source_total' => 1000.25, 'counts' => [333 => 1, 334 => 2]]);
        $this->assertDatabaseCount('due_batches', 2);
        $this->post(route('dues.store'), $fromExpenses)->assertSessionHasNoErrors()->assertRedirect(route('dues.index'));
        $batch = DueBatch::latest('id')->firstOrFail();
        $this->assertSame(['334.00', '334.00', '333.00'], $batch->dues()->orderBy('unit_id')->pluck('amount')->all());
        $this->assertEquals(1001, $batch->source_amount);
        $this->assertEquals(1000.25, $expense->fresh()->amount);

        $this->post(route('dues.store'), $decimal)->assertSessionHasNoErrors()->assertRedirect(route('dues.index'));
        $batch = DueBatch::latest('id')->firstOrFail();
        $this->assertSame(['333.42', '333.42', '333.41'], $batch->dues()->orderBy('unit_id')->pluck('amount')->all());
        $this->assertEquals(1000.25, $batch->source_amount);
    }

    public function test_batch_malik_payi_always_targets_owners_and_aidat_uses_tenant_priority(): void
    {
        // The batch form uses MySQL DATE_FORMAT for its expense preview.
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'sqlite') {
            \Illuminate\Support\Facades\DB::connection()->getPdo()->sqliteCreateFunction(
                'DATE_FORMAT', fn ($date, $format) => $date ? substr($date, 0, 7) : null, 2,
            );
        }
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Owners', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $owner = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_OWNER, 'name' => 'Owner', 'is_active' => true]);
        $tenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => Account::TYPE_TENANT, 'name' => 'Tenant', 'is_active' => true]);
        $unit->update(['owner_account_id' => $owner->id, 'occupant_account_id' => $tenant->id]);
        $tenant->tenantAssignments()->create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'move_in_date' => '2026-01-01']);
        $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Repair',
            'type' => Category::TYPE_INCOME, 'is_active' => true, 'allow_malik_payi' => true]);
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        $this->get(route('dues.create'))->assertOk()->assertViewIs('dues.select-type')
            ->assertSee('data-due-picker-type="aidat"', false)
            ->assertSee('data-due-picker-type="malik_payi"', false);
        $this->get(route('dues.create', ['account_id' => $tenant->id]))
            ->assertOk()->assertViewHas('pickerTenant', true);
        $this->get(route('dues.batch.create'))->assertOk()->assertViewIs('dues.select-type')
            ->assertSee('data-due-picker-method="expenses"', false);
        $this->get(route('dues.create', ['due_type' => 'malik_payi']))->assertOk()
            ->assertViewHas('accounts', fn ($accounts) => $accounts->contains('id', $owner->id) && ! $accounts->contains('id', $tenant->id))
            ->assertViewHas('categories', fn ($categories) => $categories->every(fn ($category) => $category->allow_malik_payi));
        $this->get(route('dues.batch.create', ['due_type' => 'aidat']))->assertOk()
            ->assertSee('Aidat, temizlik, elektrik, su, ısınma gibi kullanım ve işletme giderleri için borçlandırma.')
            ->assertSee('<strong>Varsa kiracıya, yoksa kat malikine</strong> borç yazılır.', false)
            ->assertSee('type="hidden" name="due_type" value="aidat"', false)
            ->assertDontSee('type="radio" name="due_type"', false)
            ->assertDontSee('<select id="due_type"', false)
            ->assertDontSee('type="radio" name="target_audience"', false);

        foreach (['fixed' => 'Sabit Tutar', 'manual' => 'Tutardan Hesapla', 'expenses' => 'Giderden Hesapla'] as $source => $label) {
            $this->get(route('dues.batch.create', ['source_type' => $source, 'due_type' => 'aidat']))->assertOk()
                ->assertSee('id="batch-source-options" class="hidden md:flex', false)
                ->assertSee('name="source_type" value="'.$source.'" class="peer sr-only" checked', false)
                ->assertSee($label);
        }

        foreach ([DueBatch::SOURCE_MANUAL, DueBatch::SOURCE_FIXED] as $source) {
            $this->post(route('dues.store'), [
                'source_type' => $source, 'distribution_type' => DueBatch::DISTRIBUTION_EQUAL,
                'due_type' => 'malik_payi',
                'category_id' => $category->id, 'created_at_manual' => '2026-07-01', 'period' => '2026-07', 'due_date' => '2026-07-31',
                'source_amount' => 100, 'fixed_amount' => 100,
            ])->assertSessionHasNoErrors()->assertRedirect(route('dues.index'));
            $batch = DueBatch::latest('id')->firstOrFail();
            $this->assertSame('malik_payi', $batch->due_type->value);
            $this->assertDatabaseHas('dues', ['due_batch_id' => $batch->id,
                'account_id' => $owner->id, 'due_type' => 'malik_payi']);
            $this->assertDatabaseMissing('dues', ['due_batch_id' => $batch->id, 'account_id' => $tenant->id]);
        }

        $secondUnit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $secondOwner = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $secondUnit->id,
            'type' => Account::TYPE_OWNER, 'name' => 'Kiracısız Malik', 'is_active' => true]);
        $secondUnit->update(['owner_account_id' => $secondOwner->id, 'occupant_account_id' => $secondOwner->id]);
        foreach ([DueBatch::SOURCE_MANUAL => '2026-08', DueBatch::SOURCE_FIXED => '2026-09'] as $source => $period) {
            $this->post(route('dues.store'), [
                'source_type' => $source, 'distribution_type' => DueBatch::DISTRIBUTION_EQUAL,
                'due_type' => 'aidat', 'category_id' => $apartment->default_aidat_category_id,
                'created_at_manual' => $period.'-01', 'period' => $period, 'due_date' => $period.'-28', 'source_amount' => 100, 'fixed_amount' => 100,
            ])->assertSessionHasNoErrors()->assertRedirect(route('dues.index'));
            $batch = DueBatch::latest('id')->firstOrFail();
            $this->assertSame('aidat', $batch->due_type->value);
            $this->assertDatabaseHas('dues', ['due_batch_id' => $batch->id, 'account_id' => $tenant->id]);
            $this->assertDatabaseHas('dues', ['due_batch_id' => $batch->id, 'account_id' => $secondOwner->id]);
            $this->assertDatabaseMissing('dues', ['due_batch_id' => $batch->id, 'account_id' => $owner->id]);
        }
    }

    public function test_each_individual_due_type_requires_an_explicitly_permitted_category(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Maliki', 'is_active' => true]);
        $unit->update(['owner_account_id' => $account->id, 'occupant_account_id' => $account->id]);
        $incomeCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Gelir Kalemi', 'type' => Category::TYPE_INCOME, 'is_active' => true, 'allow_malik_payi' => true]);
        $aidatCategory = tap(Category::create(['apartment_id' => $apartment->id, 'name' => 'Aidat', 'type' => Category::TYPE_INCOME, 'is_system' => true, 'is_active' => true, 'allow_aidat' => true]), fn ($category) => $apartment->update(['default_aidat_category_id' => $category->id]));
        $expenseCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Asansör Bakımı', 'type' => Category::TYPE_EXPENSE, 'is_active' => true]);
        $allCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Ortak Kalem', 'type' => Category::TYPE_ALL, 'is_active' => true, 'allow_malik_payi' => true]);
        $cezaCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Ceza', 'type' => Category::TYPE_INCOME, 'is_active' => true, 'allow_aidat' => true]);
        $faizCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Faiz', 'type' => Category::TYPE_INCOME, 'is_active' => true, 'allow_malik_payi' => true]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dues.create', ['due_type' => 'aidat']))
            ->assertOk()
            ->assertSee('id="category-field"', false)
            ->assertSee('Gelir Kalemi')
            ->assertSee('Ortak Kalem')
            ->assertSee('Asansör Bakımı')
            ->assertSee('data-usages="aidat"', false)
            ->assertSee('data-usages="malik_payi"', false);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_INDIVIDUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL,
                'created_at_manual' => '2026-07-01', 'period' => '2026-07',
                'due_date' => '2026-07-31',
                'due_type' => \App\Enums\DueType::Aidat->value,
                'category_id' => $cezaCategory->id,
                'account_id' => $account->id,
                'individual_amount' => 100,
            ])
            ->assertRedirect(route('dues.index'));

        $this->assertDatabaseHas('dues', [
            'account_id' => $account->id,
            'due_type' => \App\Enums\DueType::Aidat->value,
            'category_id' => $cezaCategory->id,
            'amount' => 100,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_INDIVIDUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL,
                'created_at_manual' => '2026-08-01', 'period' => '2026-08',
                'due_date' => '2026-08-31',
                'due_type' => \App\Enums\DueType::MalikPayi->value,
                'category_id' => $faizCategory->id,
                'account_id' => $account->id,
                'individual_amount' => 50,
            ])
            ->assertRedirect(route('dues.index'));

        $this->assertDatabaseHas('dues', [
            'account_id' => $account->id,
            'due_type' => \App\Enums\DueType::MalikPayi->value,
            'category_id' => $faizCategory->id,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_INDIVIDUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL,
                'created_at_manual' => '2026-09-01', 'period' => '2026-09',
                'due_date' => '2026-09-30',
                'due_type' => \App\Enums\DueType::MalikPayi->value,
                'category_id' => $allCategory->id,
                'account_id' => $account->id,
                'individual_amount' => 75,
            ])
            ->assertRedirect(route('dues.index'));

        $this->assertDatabaseHas('dues', [
            'account_id' => $account->id,
            'due_type' => \App\Enums\DueType::MalikPayi->value,
            'category_id' => $allCategory->id,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_INDIVIDUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL,
                'created_at_manual' => '2026-10-01', 'period' => '2026-10',
                'due_date' => '2026-10-31',
                'due_type' => \App\Enums\DueType::MalikPayi->value,
                'category_id' => $incomeCategory->id,
                'account_id' => $account->id,
                'individual_amount' => 80,
            ])
            ->assertRedirect(route('dues.index'));

        $this->assertDatabaseHas('dues', [
            'account_id' => $account->id,
            'due_type' => \App\Enums\DueType::MalikPayi->value,
            'category_id' => $incomeCategory->id,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->from(route('dues.create'))
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_INDIVIDUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL,
                'created_at_manual' => '2026-11-01', 'period' => '2026-11',
                'due_date' => '2026-11-30',
                'due_type' => \App\Enums\DueType::MalikPayi->value,
                'category_id' => $expenseCategory->id,
                'account_id' => $account->id,
                'individual_amount' => 90,
            ])
            ->assertRedirect(route('dues.create'))
            ->assertSessionHasErrors('category_id');

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->from(route('dues.create'))
            ->post(route('dues.store'), [
                'source_type' => DueBatch::SOURCE_INDIVIDUAL,
                'distribution_type' => DueBatch::DISTRIBUTION_INDIVIDUAL,
                'created_at_manual' => '2026-12-01', 'period' => '2026-12',
                'due_date' => '2026-12-31',
                'due_type' => \App\Enums\DueType::MalikPayi->value,
                'category_id' => $aidatCategory->id,
                'account_id' => $account->id,
                'individual_amount' => 40,
            ])
            ->assertRedirect(route('dues.create'))
            ->assertSessionHasErrors('category_id');
    }
}
