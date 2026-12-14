<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\ApartmentQuotaRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApartmentQuotaRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_requests_additional_quota_and_an_admin_resolves_it(): void
    {
        $manager = User::factory()->withMembershipDocuments()->withApartmentQuota(5)->create();
        $apartments = Apartment::factory()->count(5)->forUser($manager)->create(['is_active' => true]);
        foreach ($apartments as $apartment) {
            $apartment->members()->attach($manager->id, ['role' => 'owner', 'is_active' => true]);
        }
        $dashboard = route('subscriber.dashboard');
        $submission = route('subscriber.apartment-quota-requests.store');
        $inbox = route('admin.apartment-quota-requests.index');
        $payload = ['additional_apartments' => 2, 'quota_message' => 'İki apartman daha yönetmek istiyorum.'];

        $this->actingAs($manager)->get($dashboard)
            ->assertOk()->assertSee('5 / 5')->assertSee('Ek apartman hakkı talep edin')
            ->assertSee('<dialog id="apartment-quota-request-dialog"', false);
        $this->from($dashboard)->post($submission, ['additional_apartments' => 0])
            ->assertRedirect($dashboard)->assertSessionHasErrors(['additional_apartments', 'quota_message']);
        $this->post($submission, $payload)->assertRedirect($dashboard);
        $this->post($submission, $payload)->assertRedirect($dashboard);
        $quotaRequest = ApartmentQuotaRequest::query()->sole();
        $this->assertEquals($manager->id, $quotaRequest->user_id);
        $this->assertEquals(2, $quotaRequest->additional_apartments);
        $this->get($dashboard)->assertOk()->assertSee('İnceleniyor')->assertDontSee('Talebi gönder');
        $this->get($inbox)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->get($inbox)
            ->assertOk()->assertSee($payload['quota_message'])->assertSee($manager->email)
            ->assertSee(route('admin.customers.show', $manager).'#customer-quota-form', false);
        $this->from($inbox)->patch(route('admin.apartment-quota-requests.resolve', $quotaRequest))
            ->assertRedirect($inbox);
        $this->assertNotNull($quotaRequest->fresh()->resolved_at);
        $this->assertEquals(5, $manager->fresh()->quotaOverride->max_apartments);
        $this->actingAs($manager)->get($dashboard)->assertOk()->assertSee('Sonuçlandırıldı');
    }

    public function test_apartment_quota_request_requires_management_and_an_exhausted_limit(): void
    {
        $manager = User::factory()->withMembershipDocuments()->withApartmentQuota(2)->create();
        $apartment = Apartment::factory()->forUser($manager)->create(['is_active' => true]);
        $apartment->members()->attach($manager->id, ['role' => 'owner', 'is_active' => true]);
        $resident = User::factory()->withMembershipDocuments()->create(['role' => 'user']);
        $apartment->members()->attach($resident->id, ['role' => 'member', 'is_active' => true]);
        $payload = ['additional_apartments' => 1, 'quota_message' => 'Bir apartman daha eklemek istiyorum.'];

        foreach ([$manager, $resident] as $user) {
            $this->actingAs($user)->post(route('subscriber.apartment-quota-requests.store'), $payload)
                ->assertForbidden();
        }

        $this->assertDatabaseCount('apartment_quota_requests', 0);
    }
}
