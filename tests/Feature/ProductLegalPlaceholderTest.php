<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\LegalAcceptance;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\LegalConsent;
use App\Support\CheckoutQuote;
use App\Support\LegalPlaceholders;
use App\Support\SubscriptionCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ProductLegalPlaceholderTest extends TestCase
{
    use RefreshDatabase;

    private const TEMPLATE = "Ürün: {{product_name}}\nHak: {{service_scope}}\n{{service_details}}\nBedel: {{price}}";

    private function buyer(): User
    {
        return User::factory()->withMembershipDocuments()->withBankTransfer()->create();
    }

    private function publish(): void
    {
        foreach (LegalConsent::SALE_DOCUMENTS as $key) {
            LegalDocumentVersion::publish($key, '1.0.0', LegalConsent::label($key), self::TEMPLATE);
        }
    }

    public function test_apartment_product_fields_use_order_item_snapshots_and_match_checkout_preview(): void
    {
        $this->publish();
        $user = $this->buyer();
        $apartment = Apartment::factory()->forUser($user)->create(['name' => 'İlk Apartman', 'unit_count' => 10, 'setup_completed_at' => now()]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        $checkout = app(SubscriptionCheckout::class);
        $checkout->openFree($user, $apartment);
        $billing = $this->billingSelection($user);
        $profile = $user->billingProfiles()->findOrFail($billing['billing_profile_id']);
        $page = $this->actingAs($user)->get(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]));
        $page->assertOk()->assertSee('data-legal-token="product_name"', false)
            ->assertSee('AidatCep Apartman Yazılım Aboneliği')->assertSee('İlgili apartman: İlk Apartman')->assertSee('Daire sayısı: 10');
        $order = $checkout->openPending($user, collect([$apartment]), 'monthly', 'havale', $profile);
        $apartment->update(['name' => 'Sonradan Değişen Apartman', 'unit_count' => 80]);
        $values = LegalPlaceholders::fromOrder($order);
        $preview = LegalPlaceholders::preview(['product_code' => UserSubscription::PRODUCT_APARTMENT,
            'apartment_name' => 'İlk Apartman', 'unit_count' => 10]);
        foreach (['product_name', 'service_scope', 'service_details'] as $key) {
            $this->assertSame($preview[$key], $values[$key]);
        }
        $this->assertSame('İlgili apartman: İlk Apartman'."\nDaire sayısı: 10", $values['service_details']);
        app(LegalConsent::class)->recordSale($user, $order, Request::create('/'));
        $acceptance = LegalAcceptance::where('user_subscription_id', $order->id)->where('document_key', 'distance_sales')->sole();
        $this->assertStringContainsString('Ürün: AidatCep Apartman Yazılım Aboneliği', $acceptance->accepted_content);
        $this->assertStringNotContainsString('Sonradan Değişen Apartman', $acceptance->accepted_content);
        $this->assertStringNotContainsString('Toplam 5 apartman', $acceptance->accepted_content);
    }

    public function test_multi_product_is_account_scoped_and_freezes_the_rendered_text_for_both_sale_documents(): void
    {
        $this->publish();
        $user = $this->buyer();
        $billing = $this->billingSelection($user);
        $page = $this->actingAs($user)->get(route('subscriber.subscriptions.create', ['product' => UserSubscription::PRODUCT_MULTI_APARTMENT]));
        $page->assertOk()->assertSee('data-legal-token="service_details"', false)
            ->assertSee('Yönetim kapasitesi: Toplam 5 apartmana kadar.')
            ->assertDontSee('Daire sayısı: 0')->assertDontSee('İlgili apartman: AidatCep Çoklu Apartman Yönetimi Aboneliği');
        $this->post(route('subscriber.subscriptions.store'), $billing + [
            'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT, 'period' => 'monthly',
            'payment_method' => 'havale', 'accept_sales' => 1,
            'product_name' => 'FORGED-PRODUCT', 'service_scope' => 'Sınırsız hak', 'service_details' => '100 apartman',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $order = $user->subscriptions()->sole();
        $values = LegalPlaceholders::fromOrder($order);
        $preview = LegalPlaceholders::preview(['product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT]);
        foreach (['product_name', 'service_scope', 'service_details'] as $key) {
            $this->assertSame($preview[$key], $values[$key]);
        }
        $accepted = LegalAcceptance::where('user_subscription_id', $order->id)->get();
        $this->assertCount(2, $accepted);
        foreach ($accepted as $acceptance) {
            $this->assertStringContainsString('Ürün: AidatCep Çoklu Apartman Yönetimi Aboneliği', $acceptance->accepted_content);
            $this->assertStringContainsString('Apartmanlara ait ücretli özellikleri kapsamaz.', $acceptance->accepted_content);
            $this->assertStringContainsString('Yönetim kapasitesi: Toplam 5 apartmana kadar.', $acceptance->accepted_content);
            $this->assertStringNotContainsString('Daire sayısı:', $acceptance->accepted_content);
            $this->assertStringNotContainsString('İlgili apartman:', $acceptance->accepted_content);
            $this->assertStringNotContainsString('FORGED-PRODUCT', $acceptance->accepted_content);
            $this->assertStringNotContainsString('{{', $acceptance->accepted_content);
        }
        $original = $accepted->first()->accepted_content;
        $user->quotaOverride()->updateOrCreate([], ['max_apartments' => 99]);
        LegalDocumentVersion::publish('distance_sales', '2.0.0', 'Yeni metin', 'DEGISEN-SOZLESME');
        $this->get(route('subscriber.subscriptions.receipt', $order))->assertOk()->assertSee('Toplam 5 apartmana kadar.')
            ->assertDontSee('DEGISEN-SOZLESME')->assertDontSee('FORGED-PRODUCT');
        $this->assertSame($original, $accepted->first()->fresh()->accepted_content);
        $this->assertDatabaseCount('apartments', 0);
    }

    public function test_changed_product_details_require_checkout_to_be_reviewed_again_before_acceptance(): void
    {
        $this->publish();
        $user = $this->buyer();
        $apartment = Apartment::factory()->forUser($user)->create(['name' => 'Görüntülenen Apartman', 'unit_count' => 10, 'setup_completed_at' => now()]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        app(SubscriptionCheckout::class)->openFree($user, $apartment);
        $billing = $this->billingSelection($user);
        $quote = app(CheckoutQuote::class)->signature($user, $apartment);
        $apartment->update(['name' => 'Sonradan Değişen İsim']);
        $this->actingAs($user)->post(route('subscriber.subscriptions.store'), $billing + [
            'apartment_ids' => [$apartment->id], 'period' => 'monthly', 'payment_method' => 'havale',
            'quote_signature' => $quote, 'accept_sales' => 1,
        ])->assertSessionHasErrors('quote_signature');
        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->assertSame(0, LegalAcceptance::whereNotNull('user_subscription_id')->count());
    }

    public function test_shared_draft_contains_only_supported_fields_and_escapes_product_details_in_html(): void
    {
        $draft = file_get_contents(base_path('docs/legal/aidatcep-mesafeli-satis-sozlesmesi-taslak.txt'));
        $html = LegalPlaceholders::html($draft, null);
        $this->assertStringContainsString('Siparişte satın alınan ürünün adı', $html);
        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringNotContainsString('{{apartment_name}}', $draft);
        $this->assertStringNotContainsString('{{unit_count}}', $draft);
        $values = LegalPlaceholders::preview(['apartment_name' => '<script>bad()</script>', 'unit_count' => 10]);
        $this->assertStringContainsString('&lt;script&gt;', LegalPlaceholders::html(self::TEMPLATE, $values));
        $this->assertStringNotContainsString('<script>', LegalPlaceholders::html(self::TEMPLATE, $values));
    }
}
