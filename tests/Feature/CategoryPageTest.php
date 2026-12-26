<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Apartment;
use App\Models\Category;
use App\Models\User;
use App\Support\CurrentApartment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_index_opens_for_selected_apartment(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 12,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Elektrik',
            'type' => Category::TYPE_ALL,
            'allow_aidat' => true,
            'allow_malik_payi' => true,
            'allow_expense' => true,
            'expense_relations' => ['aidat', 'malik_payi'],
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('categories.index'))
            ->assertStatus(200)
            ->assertSee('Kategoriler')
            ->assertSee('Elektrik')
            ->assertSeeInOrder([
                'bg-sky-100 text-sky-800">Aidat ve Kullanım Borcu</li>',
                'bg-violet-100 text-violet-800">Kat Maliki Borcu</li>',
                'bg-amber-100 text-amber-800">Aidat ve Kullanım Gideri</li>',
                'bg-emerald-100 text-emerald-800">Kat Maliki Gideri</li>',
            ], false)
            ->assertDontSee('>Gider</li>', false);
    }

    public function test_user_can_create_category_for_selected_apartment(): void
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
            ->post(route('categories.store'), [
                'name' => 'Yakıt',
                'type' => Category::TYPE_EXPENSE,
                'is_active' => '1',
                'allow_aidat' => '1',
                'allow_expense' => '1',
            ])
            ->assertRedirect(route('categories.index'));

        $this->assertDatabaseHas('categories', [
            'apartment_id' => $apartment->id,
            'name' => 'Yakıt',
            'type' => Category::TYPE_ALL,
            'is_active' => true,
            'allow_aidat' => true,
            'allow_expense' => true,
        ]);
    }

    public function test_supplier_popup_can_create_and_use_a_category_for_the_current_expense_type(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Akbey Apartmanı', 'unit_count' => 1]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $this->grantPaidFeatures($apartment);
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);

        foreach (['aidat' => 'Isınma', 'malik_payi' => 'Yenileme'] as $relation => $name) {
            $url = route('expenses.create', ['expense_relation' => $relation]);
            $this->get($url)->assertOk()
                ->assertSee('id="supplier-category-form"', false)
                ->assertSee('form="supplier-category-form" name="name"', false)
                ->assertSeeText('Yeni Kategori Ekle');

            $payload = ['name' => $name, 'expense_relation' => $relation];
            $id = $this->postJson(route('categories.store'), $payload)
                ->assertCreated()->assertJsonPath('category.name', $name)->json('category.id');
            $category = Category::findOrFail($id);
            $this->assertSame($apartment->id, $category->apartment_id);
            $this->assertSame([$relation], $category->expense_relations);
            $this->assertTrue($category->allow_expense);
            $this->assertTrue($category->is_active);
            $this->get($url)->assertOk()->assertViewHas('categories', fn ($categories) => $categories->contains($category));

            $this->postJson(route('accounts.store'), [
                'name' => $name.' Tedarikçisi',
                'type' => Account::TYPE_SUPPLIER,
                'default_category_id' => $id,
            ])->assertOk()->assertJsonPath('account.default_category_id', $id);
            $this->postJson(route('categories.store'), $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }

        $this->postJson(route('categories.store'), ['name' => 'Ortak Elektrik', 'expense_relation' => 'malik_payi'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(route('categories.store'), ['name' => 'Geçersiz', 'expense_relation' => 'unassigned'])
            ->assertUnprocessable()->assertJsonValidationErrors('expense_relation');
    }

    public function test_user_can_update_category(): void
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
            'name' => 'Yakıt',
            'type' => Category::TYPE_EXPENSE,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->put(route('categories.update', $category), [
                'name' => 'Doğalgaz',
                'type' => Category::TYPE_EXPENSE,
            ])
            ->assertRedirect(route('categories.index'));

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Doğalgaz',
            'is_active' => false,
        ]);
    }

    public function test_new_apartment_gets_default_categories(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 2,
        ]);

        Category::createDefaultsFor($apartment->id);

        $this->assertDatabaseHas('categories', [
            'apartment_id' => $apartment->id,
            'name' => 'Genel Aidat',
            'type' => Category::TYPE_INCOME,
            'is_system' => true,
            'allow_aidat' => true,
        ]);
        $this->assertDatabaseHas('categories', [
            'apartment_id' => $apartment->id,
            'name' => 'Demirbaş',
            'type' => Category::TYPE_ALL,
            'is_system' => true,
        ]);
        $this->assertDatabaseHas('categories', [
            'apartment_id' => $apartment->id,
            'name' => 'Ortak Elektrik',
            'type' => Category::TYPE_EXPENSE,
            'is_system' => false,
        ]);
        $this->assertSame(9, $apartment->categories()->count());
        foreach (['Ceza', 'Faiz', 'Masraf Yansıtma'] as $name) {
            $this->assertDatabaseMissing('categories', ['apartment_id' => $apartment->id, 'name' => $name]);
        }
    }
    public function test_unused_system_category_can_be_deleted(): void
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
            'name' => 'Aidat',
            'type' => Category::TYPE_INCOME,
            'is_system' => true,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->delete(route('categories.destroy', $category))
            ->assertRedirect(route('categories.index'));

        $this->assertSoftDeleted($category);
    }

    public function test_system_category_name_and_permissions_can_be_updated(): void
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
            'name' => 'Ceza',
            'type' => Category::TYPE_ALL,
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->put(route('categories.update', $category), [
                'name' => 'Ceza Güncel',
                'type' => Category::TYPE_EXPENSE,
                'is_active' => false,
                'allow_malik_payi' => true,
                'allow_expense' => true,
            ])
            ->assertRedirect(route('categories.index'));

        $category->refresh();
        $this->assertSame('Ceza Güncel', $category->name);
        $this->assertSame(Category::TYPE_ALL, $category->type);
        $this->assertFalse($category->is_active);
        $this->assertTrue($category->allow_malik_payi);
        $this->assertTrue($category->allow_expense);
    }

    public function test_non_system_category_can_be_deleted(): void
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
            'name' => 'Yakıt',
            'type' => Category::TYPE_EXPENSE,
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->delete(route('categories.destroy', $category))
            ->assertRedirect(route('categories.index'));

        $this->assertSoftDeleted($category);
    }

    public function test_category_with_related_expense_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 1,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Yakıt',
            'type' => Category::TYPE_EXPENSE,
        ]);
        \App\Models\Expense::create([
            'apartment_id' => $apartment->id,
            'category_id' => $category->id,
            'category' => $category->name,
            'amount' => 100,
            'expense_date' => '2026-10-01',
        ]);

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->delete(route('categories.destroy', $category))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('error', 'Bu kategori gider kayıtlarında kullanıldığı için silinemez.');

        $this->assertModelExists($category);
    }

    public function test_category_can_be_deleted_when_only_deleted_expenses_remain(): void
    {
        $user = User::factory()->create();
        $apartment = Apartment::create([
            'user_id' => $user->id,
            'name' => 'Akbey Apartmanı',
            'unit_count' => 1,
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner']);
        $category = Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Yakıt',
            'type' => Category::TYPE_EXPENSE,
        ]);
        $expense = \App\Models\Expense::create([
            'apartment_id' => $apartment->id,
            'category_id' => $category->id,
            'category' => $category->name,
            'amount' => 100,
            'expense_date' => '2026-10-01',
        ]);
        $expense->delete();

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->delete(route('categories.destroy', $category))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('status', 'Kategori silindi.');

        $this->assertSoftDeleted($category);
    }
}
