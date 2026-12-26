<?php

namespace Tests\Feature;

use App\Models\{Account, Apartment, Category, Due, Payment, TenantAssignment, Unit, User};
use App\Support\CurrentApartment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

class DueTargetAudienceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Rule test apartment', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $this->grantPaidFeatures($apartment);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $owner = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => 'owner', 'name' => 'Owner', 'is_active' => true]);
        $unit->update(['owner_account_id' => $owner->id, 'occupant_account_id' => $owner->id]);
        $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Rule test dues',
            'type' => Category::TYPE_INCOME, 'is_active' => true, 'allow_aidat' => true]);
        $apartment->update(['default_aidat_category_id' => $category->id]);
        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])->actingAs($user);

        return [$apartment, $unit, $owner, $category];
    }

    public function test_batch_rules_include_tenant_priority_owner_fallback_and_owner_only(): void
    {
        [$apartment, $unit, $owner, $category] = $this->fixture();
        $ownerCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Malik İşleri',
            'is_active' => true, 'allow_malik_payi' => true]);
        $tenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => 'tenant', 'name' => 'Tenant', 'is_active' => true]);
        TenantAssignment::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'account_id' => $tenant->id, 'move_in_date' => '2026-06-01']);
        foreach ([['2026-06', 'aidat', $tenant->id], ['2026-07', 'malik_payi', $owner->id],
            ['2026-02', 'aidat', $owner->id]] as [$period, $type, $accountId]) {
            $this->post(route('dues.store'), [
                'source_type' => 'fixed', 'distribution_type' => 'equal', 'fixed_amount' => 100,
                'due_type' => $type,
                'category_id' => $type === 'aidat' ? $category->id : $ownerCategory->id,
                'created_at_manual' => $period.'-01', 'period' => $period, 'due_date' => $period.'-10',
            ])->assertSessionHasNoErrors()->assertRedirect();
            $due = Due::where(\Illuminate\Support\Facades\DB::raw('SUBSTR(COALESCE(created_at_manual, created_at), 1, 7)'), $period)->sole();
            $this->assertSame($type, $due->due_type->value);
            $this->assertSame($accountId, $due->account_id);
        }
    }

    #[TestWith(['aidat'])]
    #[TestWith(['malik_payi'])]
    public function test_individual_rule_is_derived_from_type_and_preserved_after_editing(string $type): void
    {
        [$apartment, $unit, $owner, $category] = $this->fixture();
        $consent = app(\App\Support\LegalConsent::class);
        $consent->recordMembership(auth()->user(), request());
        $consent->recordPrivacy(auth()->user(), request());
        $owner->update(['account_opening_date' => '2026-02-01']);
        if ($type === 'malik_payi') {
            $category = Category::create(['apartment_id' => $apartment->id, 'name' => 'Malik İşleri',
                'is_active' => true, 'allow_malik_payi' => true]);
        }
        $this->post(route('dues.store'), [
            'source_type' => 'individual', 'distribution_type' => 'individual', 'individual_amount' => 100,
            'account_id' => $owner->id,
            'due_type' => $type, 'category_id' => $category->id, 'created_at_manual' => '2026-02-01', 'period' => '2026-02', 'due_date' => '2026-02-10',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $due = Due::sole();
        $this->assertSame($type, $due->due_type->value);
        $this->assertSame($type, $due->batch->due_type->value);
        foreach (['aidat', 'malik_payi'] as $reportRule) {
            $report = $this->get(route('reports.monthly-board', [
                'month' => '2026-02', 'due_type' => $reportRule, 'type_filter' => 'all',
            ]))->assertOk();
            $this->assertEquals($reportRule === $type ? 100 : 0,
                collect($report->viewData('accountData'))->sum('selectedAmount'));
        }
        $this->editDue($due, $owner, $category);
        $this->assertSame($type, $due->fresh()->due_type->value);
    }

    public function test_individual_create_selects_type_before_form_and_preserves_account(): void
    {
        [$apartment, $unit, $owner] = $this->fixture();
        $this->get(route('dues.create'))->assertOk()->assertViewIs('dues.select-type')
            ->assertSee('Borç Türünü Seçin')
            ->assertSeeTextInOrder([
                'Aidat ve Kullanım Borcu',
                'Aidat, temizlik, elektrik, su, ısınma gibi kullanım ve işletme giderleri için borçlandırma.',
                'Varsa kiracıya, yoksa kat malikine',
                'Kat Maliki Borcu',
                'Demirbaş ve bina yatırımları gibi giderler için borçlandırma.',
                'yalnızca kat malikine',
            ])
            ->assertSee('data-due-picker-type="aidat"', false)
            ->assertSee('data-due-picker-type="malik_payi"', false);
        foreach (['aidat', 'malik_payi'] as $type) {
            $this->get(route('dues.create', ['account_id' => $owner->id, 'due_type' => $type]))
                ->assertOk()->assertViewIs('dues.create')
                ->assertViewHas('selectedAccountId', (string) $owner->id)
                ->assertViewHas('selectedDueType', $type)
                ->assertSee('type="hidden" name="due_type" value="'.$type.'"', false)
                ->assertDontSee('type="radio" name="due_type"', false)
                ->assertSee('name="account_id" value="'.$owner->id.'"', false);
        }
    }

    public function test_selection_survives_validation_and_tenant_cannot_choose_owner_share(): void
    {
        [$apartment, $unit, $owner] = $this->fixture();
        $this->withSession(['_old_input' => ['due_type' => 'malik_payi']])
            ->get(route('dues.create'))->assertOk()->assertViewHas('selectedDueType', 'malik_payi')
            ->assertSee('type="hidden" name="due_type" value="malik_payi"', false);
        $tenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => 'tenant', 'name' => 'Tenant', 'is_active' => true]);
        $this->withSession(['_old_input' => []])->get(route('dues.create', ['account_id' => $tenant->id]))
            ->assertOk()->assertViewIs('dues.select-type')->assertViewHas('pickerTenant', true)
            ->assertSee('Kiracı hesabına Kat Maliki Borcu yazılamaz.');
        $this->getJson(route('dues.create', ['account_id' => $tenant->id, 'due_type' => 'malik_payi']))
            ->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }

    public function test_both_entry_buttons_link_directly_to_individual_create(): void
    {
        [$apartment, $unit, $owner] = $this->fixture();
        $this->get(route('dues.index'))->assertOk()
            ->assertSee('href="'.route('dues.create').'"', false)
            ->assertDontSee('target_audience=tenant_priority', false)
            ->assertDontSee('target_audience=owner_only', false);
        $tenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => 'tenant', 'name' => 'Tenant', 'is_active' => true]);
        foreach ([$owner, $tenant] as $account) {
            $html = view('accounts._tabs', ['account' => $account, 'active' => 'overview'])->render();
            $url = e(route('dues.create', ['account_id' => $account->id]));
            $this->assertSame(2, substr_count($html, $url)); // Desktop and mobile.
            $this->assertStringNotContainsString('target_audience=', $html);
        }
    }

    public function test_individual_rule_does_not_depend_on_missing_or_forged_scope(): void
    {
        [$apartment, $unit, $owner, $category] = $this->fixture();
        foreach ([null, '', 'invalid', 'owner_only'] as $index => $scope) {
            $payload = ['source_type' => 'individual', 'distribution_type' => 'individual',
                'account_id' => $owner->id, 'individual_amount' => 100, 'due_type' => 'aidat',
                'category_id' => $category->id, 'period' => '2026-0'.($index + 1), 'due_date' => '2026-02-10'];
            $payload['created_at_manual'] = $payload['period'].'-01';
            // Unsupported client fields must not override the authoritative type.
            if ($scope !== null) $payload['target_audience'] = $scope;
            $this->post(route('dues.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame('aidat', Due::where(\Illuminate\Support\Facades\DB::raw('SUBSTR(COALESCE(created_at_manual, created_at), 1, 7)'), $payload['period'])->sole()->due_type->value);
        }
    }

    public function test_malik_payi_rejects_tenant_without_switching_accounts(): void
    {
        [$apartment, $unit, $owner, $category] = $this->fixture();
        $tenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => 'tenant', 'name' => 'Tenant', 'is_active' => true]);
        $malikCategory = Category::create(['apartment_id' => $apartment->id, 'name' => 'Malik İşleri',
            'is_active' => true, 'allow_malik_payi' => true]);
        $this->getJson(route('dues.create', ['account_id' => $tenant->id, 'due_type' => 'malik_payi']))
            ->assertUnprocessable()->assertJsonValidationErrors('account_id');
        $payload = ['source_type' => 'individual', 'distribution_type' => 'individual',
            'account_id' => $tenant->id, 'individual_amount' => 100,
            'due_type' => 'malik_payi', 'category_id' => $malikCategory->id, 'created_at_manual' => '2026-02-01', 'period' => '2026-02', 'due_date' => '2026-02-10'];
        $this->postJson(route('dues.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('account_id');
        foreach (['dues', 'due_batches', 'account_transactions'] as $table) $this->assertDatabaseCount($table, 0);
        $tenant->tenantAssignments()->create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'move_in_date' => '2026-01-01']);
        $payload['due_type'] = 'aidat';
        $payload['category_id'] = $category->id;
        $this->post(route('dues.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($tenant->id, Due::sole()->account_id);
        $this->assertSame('aidat', Due::sole()->due_type->value);
    }

    public function test_individual_aidat_blocks_explicit_owner_when_the_unit_has_a_tenant(): void
    {
        [$apartment, $unit, $owner, $category] = $this->fixture();
        $tenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => 'tenant', 'name' => 'Tenant', 'is_active' => true]);
        $unit->update(['occupant_account_id' => $tenant->id]);
        TenantAssignment::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'account_id' => $tenant->id, 'move_in_date' => '2026-01-01']);
        $this->post(route('dues.store'), ['source_type' => 'individual', 'distribution_type' => 'individual',
            'account_id' => $owner->id, 'individual_amount' => 100, 'due_type' => 'aidat',
            'category_id' => $category->id, 'created_at_manual' => '2026-02-01', 'period' => '2026-02', 'due_date' => '2026-02-10'])
            ->assertSessionHasErrors('account_id');
        $this->assertDatabaseCount('dues', 0);
        $this->assertDatabaseCount('due_batches', 0);
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        return new \DOMXPath($document);
    }

    private function editDue(Due $due, Account $owner, Category $category): void
    {
        $this->patch(route('dues.update', $due), [
            'account_id' => $owner->id, 'category_id' => $category->id, 'due_type' => $due->due_type?->value ?? 'aidat',
            'created_at_manual' => $due->record_date->toDateString(), 'due_date' => '2026-02-10', 'amount' => 120,
            ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(120, $due->fresh()->amount);
    }

    public function test_rule_survives_edit_transfer_and_partial_and_full_payment(): void
    {
        [$apartment, $unit, $owner, $category] = $this->fixture();
        $tenant = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'type' => 'tenant', 'name' => 'Tenant', 'is_active' => true]);
        $due = Due::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
            'account_id' => $owner->id, 'category_id' => $category->id, 'due_type' => 'aidat',
            'created_at_manual' => '2026-02-01', 'period' => '2026-02', 'due_date' => '2026-02-10', 'amount' => 100,
            'remaining_amount' => 100, 'status' => 'unpaid']);
        $this->editDue($due, $owner, $category);
        $this->assertSame('aidat', $due->fresh()->due_type->value);
        $tenant->tenantAssignments()->create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'move_in_date' => '2026-01-01']);
        $this->post(route('dues.transfer', $due), ['target_account_id' => $tenant->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $due->refresh();
        $this->assertSame($tenant->id, $due->account_id);
        $this->assertSame('aidat', $due->due_type->value);
        foreach ([20, 100] as $amount) {
            $payment = Payment::create(['apartment_id' => $apartment->id, 'account_id' => $tenant->id,
                'amount' => $amount, 'unallocated_amount' => $amount, 'payment_date' => '2026-03-01']);
            $payment->allocateToDue($due, $amount);
            $this->assertSame('aidat', $due->fresh()->due_type->value);
        }
        $this->assertEquals(0, $due->fresh()->remaining_amount);
        $this->assertEquals(120, $due->allocations()->sum('amount'));
    }

    public function test_soft_deleted_history_keeps_type_account_and_remaining_balance(): void
    {
        [$apartment, $unit, $owner] = $this->fixture();
        $due = Due::create(['apartment_id' => $apartment->id, 'account_id' => $owner->id,
            'unit_id' => $unit->id, 'due_type' => 'aidat', 'amount' => 100, 'remaining_amount' => 100,
            'due_date' => '2026-02-10', 'status' => 'unpaid']);
        $due->delete();
        $historical = Due::withTrashed()->findOrFail($due->id);
        $this->assertTrue($historical->trashed());
        $this->assertSame('aidat', $historical->due_type->value);
        $this->assertSame($owner->id, $historical->account_id);
        $this->assertEquals(100, $historical->remaining_amount);
        $this->assertNull(Due::find($due->id));
    }

    public function test_new_schema_has_no_separately_stored_targeting(): void
    {
        foreach (['dues', 'due_batches', 'due_plans', 'assessment_plans'] as $table) {
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn($table, 'target_audience'));
        }
    }

    public function test_existing_type_cannot_be_overwritten_on_the_model(): void
    {
        [$apartment, $unit, $owner] = $this->fixture();
        $due = Due::create(['apartment_id' => $apartment->id, 'account_id' => $owner->id,
            'unit_id' => $unit->id, 'amount' => 100, 'remaining_amount' => 100,
            'due_date' => '2026-02-10', 'status' => 'unpaid']);
        $this->assertSame('aidat', $due->due_type->value);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $due->update(['due_type' => 'malik_payi']);
    }
}
