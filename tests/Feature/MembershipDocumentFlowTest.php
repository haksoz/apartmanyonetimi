<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Apartment;
use App\Models\LegalAcceptance;
use App\Models\LegalDocumentVersion;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\LegalConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class MembershipDocumentFlowTest extends TestCase
{
    use RefreshDatabase;

    private function tokens($response): array
    {
        $response->assertOk();
        preg_match_all('/name="membership_documents\[([a-z_]+)\]" value="([^"]+)"/', $response->getContent(), $matches, PREG_SET_ORDER);
        $tokens = [];
        foreach ($matches as $match) {
            $tokens[$match[1]] = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
        }

        return $tokens;
    }

    private function publish(): array
    {
        return [
            LegalDocumentVersion::publish('membership', '1', 'Üyelik', 'GORULEN-UYELIK-V1'),
            LegalDocumentVersion::publish('privacy', '1', 'Aydınlatma', 'GORULEN-AYDINLATMA-V1'),
        ];
    }

    private function registration(array $tokens): array
    {
        return ['name' => 'Yeni Üye', 'email' => 'new-member@example.test', 'phone' => '5551234567',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'human_answer' => 5, 'accept_membership' => '1', 'accept_privacy' => '1', 'membership_documents' => $tokens];
    }

    private function challenge(): array
    {
        return ['register_challenge' => ['a' => 2, 'b' => 3, 'sum' => 5, 'opened_at' => now()->subSeconds(10)->timestamp]];
    }

    public function test_document_need_is_user_based_for_member_roles_and_does_not_follow_new_publications(): void
    {
        $consent = app(LegalConsent::class);
        foreach (['user', 'resident', 'manager'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->assertSame(['membership', 'privacy'], $consent->missingMembershipDocuments($user));
            $consent->recordMembership($user, Request::create('/'));
            $this->assertSame(['privacy'], $consent->missingMembershipDocuments($user));
            $consent->recordPrivacy($user, Request::create('/'));
            $this->assertSame([], $consent->missingMembershipDocuments($user));
            $user->update(['role' => 'manager']);
            $this->assertSame([], $consent->missingMembershipDocuments($user));
        }
        $this->publish();
        $this->assertSame([], $consent->missingMembershipDocuments($user));
    }

    public function test_internal_management_roles_are_exempt_without_creating_acceptance_records(): void
    {
        $this->publish();
        $consent = app(LegalConsent::class);
        foreach (User::adminRoles() as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->assertFalse($consent->needsMembership($user));
            $this->assertFalse($consent->needsPrivacy($user));
            $this->assertSame([], $consent->missingMembershipDocuments($user));
            $this->actingAs($user)->get(route('profile.edit'))->assertOk()
                ->assertDontSee('id="legal-consent-prompt"', false)
                ->assertDontSee('name="accept_membership"', false)
                ->assertDontSee('name="accept_privacy"', false);
            $this->patch(route('profile.update'), [
                'name' => 'İç Yönetim', 'phone' => '5551234567', 'address' => 'Yönetim adresi',
            ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
            $this->assertSame('İç Yönetim', $user->fresh()->name);
        }
        $this->assertDatabaseCount('legal_acceptances', 0);
    }

    public function test_exemption_follows_internal_role_and_preserves_existing_document_history(): void
    {
        $consent = app(LegalConsent::class);
        $user = User::factory()->create(['role' => 'manager', 'email' => 'admin@aidatcep.com']);
        $this->assertSame(['membership', 'privacy'], $consent->missingMembershipDocuments($user));
        $consent->recordMembership($user, Request::create('/'));
        $acceptanceId = LegalAcceptance::sole()->id;
        $user->update(['role' => 'admin']);
        $this->assertSame([], $consent->missingMembershipDocuments($user));
        $user->update(['role' => 'manager']);
        $this->assertSame(['privacy'], $consent->missingMembershipDocuments($user));
        $this->assertSame($acceptanceId, LegalAcceptance::sole()->id);
    }

    public function test_registration_stores_exactly_the_versions_displayed_even_after_a_new_publication(): void
    {
        [$membership, $privacy] = $this->publish();
        $page = $this->withSession($this->challenge())->get(route('register'));
        $page->assertSee('GORULEN-UYELIK-V1')->assertSee('GORULEN-AYDINLATMA-V1')->assertSee('Aydınlatma Metni’ni okudum.');
        $tokens = $this->tokens($page);
        LegalDocumentVersion::publish('membership', '2', 'Üyelik 2', 'GORULMEYEN-UYELIK-V2');
        LegalDocumentVersion::publish('privacy', '2', 'Aydınlatma 2', 'GORULMEYEN-AYDINLATMA-V2');
        $this->withSession($this->challenge())->post(route('register'), $this->registration($tokens))
            ->assertSessionHasNoErrors()->assertRedirect(route('subscriber.dashboard'));
        $this->assertSame($membership->id, LegalAcceptance::where('document_key', 'membership')->sole()->legal_document_version_id);
        $this->assertSame($privacy->id, LegalAcceptance::where('document_key', 'privacy')->sole()->legal_document_version_id);
        $this->assertSame('GORULEN-UYELIK-V1', LegalAcceptance::where('document_key', 'membership')->sole()->accepted_content);
        $this->assertDatabaseCount('legal_acceptances', 2);
    }

    public function test_document_metadata_follows_the_displayed_and_accepted_version_instead_of_the_latest_publication(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-01-10 09:30:00', config('app.timezone')));
        $first = LegalDocumentVersion::publish('membership', '1.0.0', 'Üyelik', 'ILK-METIN');
        $user = User::factory()->create();
        app(LegalConsent::class)->recordMembership($user, Request::create('/'));
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-02-11 10:45:00', config('app.timezone')));
        LegalDocumentVersion::publish('membership', '2.0.0', 'Üyelik', 'YENI-METIN');

        $this->get(route('legal.membership'))->assertOk()
            ->assertSee('Sürüm: 2.0.0')->assertSee('Yayın tarihi: 11.02.2026 10:45');
        $this->view('legal.version-body', [
            'documentKey' => 'membership', 'legalDocumentSnapshot' => ['version' => $first],
        ])->assertSee('Sürüm: 1.0.0')->assertSee('Yayın tarihi: 10.01.2026 09:30')
            ->assertDontSee('2.0.0')->assertDontSee('YENI-METIN');
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('Sürüm: 1.0.0')->assertSee('Yayın tarihi: 10.01.2026 09:30')
            ->assertDontSee('Yayın tarihi: 11.02.2026 10:45');
        $this->assertSame('ILK-METIN', LegalAcceptance::sole()->accepted_content);
        $this->travelBack();
    }

    public function test_invalid_or_missing_published_document_tokens_create_no_user_or_acceptance(): void
    {
        $this->publish();
        $tokens = $this->tokens($this->withSession($this->challenge())->get(route('register')));
        $tokens['membership'] = 'tampered';
        $this->post(route('register'), $this->registration($tokens))->assertSessionHasErrors('membership_documents.membership');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('legal_acceptances', 0);
        $this->post(route('register'), $this->registration([]))->assertSessionHasErrors('membership_documents.membership');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_redisplayed_form_does_not_carry_old_checks_to_new_document_versions(): void
    {
        $this->publish();
        $tokens = $this->tokens($this->withSession($this->challenge())->get(route('register')));
        LegalDocumentVersion::publish('membership', '2', 'Üyelik 2', 'YENI-UYELIK-V2');
        $page = $this->withSession(['_old_input' => $this->registration($tokens)])->get(route('register'));
        $page->assertOk()->assertSee('YENI-UYELIK-V2');
        preg_match_all('/<input\b[^>]*name="accept_(?:membership|privacy)"[^>]*>/', $page->getContent(), $inputs);
        $this->assertCount(2, $inputs[0]);
        foreach ($inputs[0] as $input) {
            $this->assertDoesNotMatchRegularExpression('/\schecked(?:\s|=|>)/', $input);
        }
        $this->assertDatabaseCount('legal_acceptances', 0);
    }

    public function test_tokens_cannot_be_swapped_between_documents_or_sessions(): void
    {
        $this->publish();
        $tokens = $this->tokens($this->withSession($this->challenge())->get(route('register')));
        $swapped = ['membership' => $tokens['privacy'], 'privacy' => $tokens['membership']];
        $this->post(route('register'), $this->registration($swapped))->assertSessionHasErrors('membership_documents.membership');
        $this->withSession(['membership_document_context' => 'another-session'])
            ->post(route('register'), $this->registration($tokens))->assertSessionHasErrors('membership_documents.membership');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_placeholder_cannot_turn_into_an_unseen_published_contract_on_submit(): void
    {
        $tokens = $this->tokens($this->withSession($this->challenge())->get(route('register')));
        $this->publish();
        $this->post(route('register'), $this->registration($tokens))->assertSessionHasErrors('membership_documents.membership');
        $this->assertDatabaseCount('legal_acceptances', 0);
    }

    public function test_only_missing_privacy_is_shown_and_repeated_submission_is_idempotent(): void
    {
        $this->publish();
        $user = User::factory()->create();
        app(LegalConsent::class)->recordMembership($user, Request::create('/'));
        $page = $this->actingAs($user)->get(route('legal.membership.accept'));
        $page->assertOk()->assertDontSee('name="accept_membership"', false)->assertSee('name="accept_privacy"', false);
        $tokens = $this->tokens($page);
        $data = ['accept_privacy' => '1', 'membership_documents' => $tokens];
        $this->post(route('legal.membership.accept.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('legal.membership.accept.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('legal_acceptances', 2);
    }

    public function test_an_authenticated_user_cannot_submit_another_users_document_token(): void
    {
        $this->publish();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $tokens = $this->tokens($this->actingAs($first)->get(route('legal.membership.accept')));
        $this->actingAs($second)->post(route('legal.membership.accept.store'), [
            'accept_membership' => '1', 'accept_privacy' => '1', 'membership_documents' => $tokens,
        ])->assertSessionHasErrors('membership_documents.membership');
        $this->assertDatabaseCount('legal_acceptances', 0);
    }

    public function test_five_apartments_do_not_require_or_create_new_document_acceptances(): void
    {
        $user = User::factory()->withMembershipDocuments()->withApartmentQuota(5)->create();
        $this->actingAs($user)->get(route('apartments.create'))->assertOk()->assertDontSee('accept_resident_data')->assertDontSee('name="accept_privacy"', false);
        foreach (range(1, 5) as $index) {
            $this->post(route('apartments.store'), ['name' => 'Apartman '.$index, 'address' => 'Test adresi',
                'unit_count' => 1, 'account_opening_date' => now()->toDateString()])->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertDatabaseCount('apartments', 5);
        $this->assertDatabaseCount('legal_acceptances', 2);
        $this->post(route('apartments.store'), ['name' => 'Altıncı', 'address' => 'Adres',
            'unit_count' => 1, 'account_opening_date' => now()->toDateString()])->assertSessionHasErrors();
        $this->assertDatabaseCount('apartments', 5);
    }

    public function test_profile_excludes_order_and_apartment_documents_without_deleting_history(): void
    {
        $user = User::factory()->withMembershipDocuments()->create();
        $apartment = Apartment::factory()->forUser($user)->create();
        foreach ([['privacy', $apartment->id, 'APARTMAN-KVKK-GECMISI'], ['resident_data', $apartment->id, 'ESKI-BILDIRIM'],
            ['distance_sales', null, 'SIPARIS-SATIS-METNI'], ['pre_information', null, 'SIPARIS-ONBILGI']] as [$key, $id, $text]) {
            LegalAcceptance::create(['user_id' => $user->id, 'apartment_id' => $id, 'document_key' => $key,
                'document_version' => '1', 'accepted_content' => $text, 'accepted_at' => now()]);
        }
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertViewHas('acceptances', fn ($records) => $records->count() === 2)
            ->assertDontSee('APARTMAN-KVKK-GECMISI')->assertDontSee('ESKI-BILDIRIM')->assertDontSee('SIPARIS-SATIS-METNI')->assertDontSee('SIPARIS-ONBILGI');
        $this->assertDatabaseCount('legal_acceptances', 6);
    }

    public function test_first_invitation_uses_the_same_pinned_documents_as_registration(): void
    {
        [$membership] = $this->publish();
        $user = User::factory()->create(['role' => 'user', 'activated_at' => null]);
        $token = UserInvitation::issue($user);
        $tokens = $this->tokens($this->get(route('invite.show', $token)));
        LegalDocumentVersion::publish('membership', '2', 'Üyelik 2', 'DAVETTEN-SONRA-YAYIN');
        $this->post(route('invite.accept', $token), ['password' => 'invitation-pass', 'password_confirmation' => 'invitation-pass',
            'accept_membership' => '1', 'accept_privacy' => '1', 'membership_documents' => $tokens])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotNull($user->fresh()->activated_at);
        $this->assertSame('user', $user->fresh()->role);
        $this->assertSame($membership->id, LegalAcceptance::where('user_id', $user->id)->where('document_key', 'membership')->sole()->legal_document_version_id);
        $this->assertSame(2, LegalAcceptance::where('user_id', $user->id)->count());
    }

    public function test_existing_members_accept_multiple_apartment_invitations_without_repeating_documents(): void
    {
        $user = User::factory()->withMembershipDocuments()->create(['role' => 'user']);
        $manager = User::factory()->withMembershipDocuments()->create();
        foreach (range(1, 2) as $index) {
            $apartment = Apartment::factory()->forUser($manager)->create();
            $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
            $account = Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER,
                'name' => 'Davetli üye', 'email' => $user->email]);
            $token = UserInvitation::issueForAccount($account);
            $this->actingAs($user)->get(route('invite.show', $token))->assertOk()
                ->assertDontSee('name="accept_membership"', false)->assertDontSee('name="accept_privacy"', false);
            $this->post(route('invite.accept', $token))->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($user->id, $account->fresh()->user_id);
        }
        $this->assertSame(2, LegalAcceptance::where('user_id', $user->id)->count());
        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_missing_documents_are_completed_centrally_instead_of_on_apartment_operations(): void
    {
        $user = User::factory()->withApartmentQuota(1)->create();
        app(LegalConsent::class)->recordMembership($user, Request::create('/'));
        $data = ['name' => 'Eksik belge', 'address' => 'Adres', 'unit_count' => 1, 'account_opening_date' => now()->toDateString(), 'accept_privacy' => '1'];
        $this->actingAs($user)->post(route('apartments.store'), $data)->assertSessionHasErrors('accept_privacy');
        $this->assertDatabaseCount('apartments', 0);
        $this->post(route('legal.membership.accept.store'), ['accept_privacy' => '1'])->assertSessionHasNoErrors();
        $this->post(route('apartments.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('apartments', 1);
        $this->assertDatabaseCount('legal_acceptances', 2);
    }

    public function test_first_setup_keeps_membership_records_without_apartment_document_steps(): void
    {
        $user = User::factory()->withMembershipDocuments()->withApartmentQuota(1)->create();
        $this->actingAs($user)->post(route('onboarding.store'), ['name' => 'İlk kurulum', 'address' => 'Adres',
            'unit_count' => 2, 'manager_type' => 'external'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('apartments', 1);
        $this->assertDatabaseCount('legal_acceptances', 2);
    }
}
