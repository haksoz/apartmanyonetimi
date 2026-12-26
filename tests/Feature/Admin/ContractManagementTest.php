<?php

namespace Tests\Feature\Admin;

use App\Models\LegalAcceptance;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Support\LegalConsent;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Kapital\ContractManagement\Models\Contract;
use Kapital\ContractManagement\Models\ContractVersion;
use Kapital\ContractManagement\Services\ContractService;
use Tests\TestCase;

class ContractManagementTest extends TestCase
{
    use RefreshDatabase;

    private function contract(string $key = LegalConsent::MEMBERSHIP): Contract
    {
        return Contract::query()->where('document_key', $key)->firstOrFail();
    }

    private function draft(Contract $contract, string $body = 'Yeni sözleşme metni'): array
    {
        return ['revision' => $contract->revision, 'title' => 'Sözleşme başlığı', 'body' => $body, 'change_note' => 'Metin güncellendi'];
    }

    private function publish(Contract $contract, array $overrides = [])
    {
        return $this->post(route('admin.contracts.publish', $contract), array_merge([
            'revision' => $contract->fresh()->revision, 'strategy' => 'minor', 'confirm' => '1',
        ], $overrides));
    }

    public function test_admin_can_manage_drafts_preview_and_publish_without_changing_old_acceptances(): void
    {
        $admin = User::factory()->withMembershipDocuments()->admin()->create();
        $customer = User::factory()->create();
        $contract = $this->contract();
        $old = LegalDocumentVersion::publish($contract->document_key, '1', 'Eski başlık', 'ESKI-METIN');
        app(LegalConsent::class)->recordMembership($customer, Request::create('/'));
        $acceptance = LegalAcceptance::where('user_id', $customer->id)->firstOrFail();

        $this->actingAs($admin)->get(route('admin.contracts.index'))->assertOk()->assertSee('Sözleşmeler');
        $this->get(route('admin.contracts.edit', $contract))->assertOk()->assertSee('Sürüm geçmişi');
        $this->post(route('admin.contracts.preview', $contract), $this->draft($contract, '<script>alert(1)</script>'))
            ->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Taslak önizlemesi')->assertSee('yayınlama sırasında belirlenir');
        $this->assertNull($contract->fresh()->body);
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract))->assertRedirect();
        $this->assertSame($old->id, LegalDocumentVersion::current($contract->document_key)->id);
        $this->publish($contract)->assertRedirect()->assertSessionHasNoErrors();
        $current = LegalDocumentVersion::current($contract->document_key);
        $this->assertSame('1.1.0', $current->version);
        $this->assertSame('Yeni sözleşme metni', $current->body);
        $this->assertSame($old->id, $acceptance->fresh()->legal_document_version_id);
        $this->assertSame('ESKI-METIN', $acceptance->fresh()->accepted_content);
        $this->assertSame($admin->id, ContractVersion::sole()->created_by);
        $this->get(route('legal.membership'))->assertOk()->assertSee('Yeni sözleşme metni');
        app(LegalConsent::class)->recordMembership($customer, Request::create('/'));
        $this->assertSame($current->id, LegalAcceptance::latest('id')->first()->legal_document_version_id);
        $this->get(route('admin.contracts.versions.show', [$contract, $old]))->assertOk()->assertSee('ESKI-METIN');
    }

    public function test_retired_resident_notice_is_hidden_and_cannot_be_published(): void
    {
        $contract = $this->contract(LegalConsent::RESIDENT_DATA);
        $published = LegalDocumentVersion::publish($contract->document_key, '1', 'Önceki bildirim', 'ARŞİV METNİ');

        $this->actingAs(User::factory()->withMembershipDocuments()->admin()->create());
        $this->get(route('admin.contracts.index'))->assertOk()
            ->assertDontSee(route('admin.contracts.edit', $contract), false);
        $this->get(route('admin.contracts.edit', $contract))->assertNotFound();
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract))->assertNotFound();
        $this->post(route('admin.contracts.preview', $contract), $this->draft($contract))->assertNotFound();
        $this->publish($contract)->assertNotFound();
        $this->get('/yasal/daire-sakini-verisi')->assertNotFound();
        $this->assertSame($published->id, LegalDocumentVersion::current($contract->document_key)->id);
    }

    public function test_non_admins_cannot_read_or_write_contracts(): void
    {
        $contract = $this->contract();
        $version = LegalDocumentVersion::publish($contract->document_key, '1', 'Başlık', 'METIN');
        $this->get(route('admin.contracts.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->withMembershipDocuments()->create());
        $this->get(route('admin.contracts.index'))->assertForbidden();
        $this->get(route('admin.contracts.edit', $contract))->assertForbidden();
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract))->assertForbidden();
        $this->post(route('admin.contracts.preview', $contract), $this->draft($contract))->assertForbidden();
        $this->publish($contract)->assertForbidden();
        $this->get(route('admin.contracts.versions.show', [$contract, $version]))->assertForbidden();
    }

    public function test_stale_save_or_publish_cannot_overwrite_a_newer_draft(): void
    {
        $this->actingAs(User::factory()->withMembershipDocuments()->admin()->create());
        $contract = $this->contract();
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract, 'SON-METIN'))->assertSessionHasNoErrors();
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract, 'ESKI-TASLAK'))->assertSessionHasErrors('revision');
        $this->publish($contract, ['revision' => 0])->assertSessionHasErrors('revision');
        $this->assertSame('SON-METIN', $contract->fresh()->body);
        $this->assertSame(0, LegalDocumentVersion::count());
    }

    public function test_unknown_fields_and_order_fields_in_common_documents_are_rejected(): void
    {
        $this->actingAs(User::factory()->withMembershipDocuments()->admin()->create());
        $contract = $this->contract();
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract, '{{price}}'))->assertSessionHasErrors('body');
        $sale = $this->contract(LegalConsent::DISTANCE_SALES);
        $this->put(route('admin.contracts.update', $sale), $this->draft($sale, '{{password}}'))->assertSessionHasErrors('body');
        $this->post(route('admin.contracts.preview', $sale), $this->draft($sale, 'Tutar: {{price}}'))
            ->assertOk()->assertSee('vergiler dahil toplam bedel');
        $this->put(route('admin.contracts.update', $sale), $this->draft($sale, 'Tutar: {{price}}'))->assertSessionHasNoErrors();
        $this->post(route('admin.contracts.preview', $sale), $this->draft($sale, '{{product_name}} / {{service_scope}} / {{service_details}}'))
            ->assertOk()->assertSee('Siparişte satın alınan ürünün adı')->assertSee('Satın alınan ürünün sağladığı kullanım hakkı');
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract, '{{product_name}}'))->assertSessionHasErrors('body');
    }

    public function test_publication_requires_confirmation_and_cannot_repeat_or_use_another_contracts_version(): void
    {
        $this->actingAs(User::factory()->withMembershipDocuments()->admin()->create());
        $contract = $this->contract();
        $this->publish($contract)->assertSessionHasErrors('body');
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract))->assertSessionHasNoErrors();
        $this->publish($contract, ['confirm' => '0'])->assertSessionHasErrors('confirm');
        $this->publish($contract)->assertSessionHasNoErrors();
        $version = LegalDocumentVersion::sole();
        $this->assertSame('1.0.0', $version->version);
        $this->publish($contract)->assertSessionHasErrors('body');
        $this->assertSame(1, LegalDocumentVersion::count());
        $other = $this->contract(LegalConsent::PRIVACY);
        $this->get(route('admin.contracts.versions.show', [$other, $version]))->assertNotFound();
    }

    public function test_publication_rolls_back_if_its_audit_record_cannot_be_created(): void
    {
        $contract = $this->contract();
        $service = app(ContractService::class);
        $service->saveDraft($contract, $this->draft($contract));
        try {
            $service->publish($contract, 1, 'minor', 999999999);
            $this->fail('Publication should fail when the creator foreign key is invalid.');
        } catch (QueryException $e) {
            $this->assertSame(0, LegalDocumentVersion::count());
            $this->assertSame(0, ContractVersion::count());
            $this->assertSame(1, $contract->fresh()->revision);
        }
    }

    public function test_an_old_version_can_be_republished_without_rewriting_historical_acceptances(): void
    {
        $this->actingAs(User::factory()->withMembershipDocuments()->admin()->create());
        $contract = $this->contract();
        $old = LegalDocumentVersion::publish($contract->document_key, '1', 'Eski başlık', 'ESKI-METIN');
        $customer = User::factory()->create();
        app(LegalConsent::class)->recordMembership($customer, Request::create('/'));
        $this->put(route('admin.contracts.update', $contract), $this->draft($contract))->assertSessionHasNoErrors();
        $this->publish($contract)->assertSessionHasNoErrors();
        $this->put(route('admin.contracts.update', $contract), [
            ...$this->draft($contract->fresh(), $old->body), 'title' => $old->title,
        ])->assertSessionHasNoErrors();
        $this->publish($contract, ['strategy' => 'major'])->assertSessionHasNoErrors();
        $current = LegalDocumentVersion::current($contract->document_key);
        $this->assertSame('2.0.0', $current->version);
        $this->assertSame($old->body, $current->body);
        $this->assertNotSame($old->id, $current->id);
        $this->assertSame($old->id, LegalAcceptance::where('user_id', $customer->id)->sole()->legal_document_version_id);
        $this->assertSame('ESKI-METIN', LegalAcceptance::where('user_id', $customer->id)->sole()->accepted_content);
    }
}
