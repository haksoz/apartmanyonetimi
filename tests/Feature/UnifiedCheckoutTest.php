<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\BillingProfile;
use App\Models\LegalAcceptance;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentAttempt;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\CheckoutQuote;
use App\Support\FinalizeSubscriptionPayment;
use App\Support\LegalConsent;
use App\Support\PaymentAmount;
use App\Support\SubscriptionCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UnifiedCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_order_is_a_summary_dialog_and_list_details_are_a_full_page_despite_previous_origin(): void
    {
        [, $apartment, $payload] = $this->customer();
        $payload['checkout_return'] = 'dashboard';
        $created = $this->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasNoErrors();
        $order = UserSubscription::sole();
        $summaryUrl = route('subscriber.subscriptions.receipt', ['subscription' => $order, 'from' => 'dashboard']);
        $created->assertRedirect($summaryUrl);
        $this->get($summaryUrl)->assertOk()->assertViewHas('summaryMode', true)
            ->assertSee('id="apartment-setup-dialog"', false)->assertDontSee('id="sidebar"', false)
            ->assertSee('Sipariş özeti')->assertSee('Genel toplam')->assertSee('Ödeme Gir')
            ->assertSee('Tüm sipariş detayları')->assertSee('href="'.route('dashboard').'"', false)
            ->assertDontSee('Sipariş Anındaki Fatura Bilgileri')->assertDontSee('Sözleşme kabul kayıtları')->assertDontSee('Net tutar');
        $this->get(route('subscriber.subscriptions.receipt', $order))->assertOk()->assertViewHas('summaryMode', false)
            ->assertSee('id="sidebar"', false)->assertDontSee('id="apartment-setup-dialog"', false)
            ->assertSee('Siparişlerime dön')->assertSee('Net tutar')->assertSee('Sipariş Anındaki Fatura Bilgileri')
            ->assertSee('Sözleşme kabul kayıtları');
        $this->get(route('subscriber.subscriptions.index'))->assertOk()
            ->assertSee('href="'.route('subscriber.subscriptions.receipt', $order).'"', false);
        $this->get(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id, 'from' => 'dashboard']))->assertRedirect($summaryUrl);
    }

    public function test_summary_payment_proof_stays_in_summary_and_both_receipt_views_reject_other_users(): void
    {
        [, , $payload] = $this->customer();
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasNoErrors();
        $order = UserSubscription::sole();
        $summaryUrl = route('subscriber.subscriptions.receipt', ['subscription' => $order, 'from' => 'dashboard']);
        $this->from($summaryUrl)->post(route('subscriber.subscriptions.payment-info', $order), [])
            ->assertRedirect($summaryUrl)->assertSessionHasErrors('payment_info');
        $this->get($summaryUrl)->assertOk()->assertSee('payment-info-modal-'.$order->id);
        $this->from($summaryUrl)->post(route('subscriber.subscriptions.payment-info', $order), ['reference_code' => 'HVL-SUMMARY'])
            ->assertRedirect($summaryUrl)->assertSessionHasNoErrors();
        $this->get($summaryUrl)->assertOk()->assertSee('Onay bekliyor')->assertSee('HVL-SUMMARY')->assertDontSee('>Ödeme Gir<', false);
        $this->actingAs(User::factory()->withMembershipDocuments()->withBankTransfer()->create());
        $this->get($summaryUrl)->assertForbidden();
        $this->get(route('subscriber.subscriptions.receipt', $order))->assertForbidden();
    }

    public function test_havale_order_receipt_has_no_checkout_back_button_and_create_resumes_existing_order(): void
    {
        [, $apartment, $payload] = $this->customer();
        $payload['payment_method'] = 'havale';
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $order = UserSubscription::sole();
        $this->assertNotNull($order->order_number);
        $this->get(route('subscriber.subscriptions.receipt', $order))->assertOk()
            ->assertSee($order->order_number)->assertSee('Ödeme bekliyor')->assertDontSee('history.back()', false);
        $this->get(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]))
            ->assertRedirect(route('subscriber.subscriptions.receipt', $order));
        $this->assertDatabaseCount('user_subscriptions', 1);
    }

    public function test_account_restriction_hides_card_option_and_blocks_forged_checkout(): void
    {
        [$user, $apartment, $payload] = $this->customer();
        config(['payments.card_enabled' => true, 'paytr.allow_test_settlement' => true]);
        $user->card_payment_allowed = false;
        $user->save();
        $url = route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]);
        $this->get($url)->assertOk()->assertDontSee('value="kredi_kartı"', false);
        $payload['payment_method'] = 'kredi_kartı';
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasErrors('payment_method');
        $this->assertDatabaseCount('user_subscriptions', 0);
        $user->card_payment_allowed = true;
        $user->save();
        $this->get($url)->assertOk()->assertSee('value="kredi_kartı"', false);
    }

    public function test_saved_profile_type_cannot_be_changed_but_same_type_can_be_edited(): void
    {
        [$user] = $this->customer();
        $profile = $user->billingProfiles()->firstOrFail();
        $profile->update(['party_type' => 'individual', 'legal_name' => 'Ad Soyad', 'identity_number' => '12345678901', 'address' => 'Adres']);
        $url = route('subscriber.billing-profiles.update', $profile);
        $attributes = ['label' => $profile->label, 'party_type' => 'corporate', 'legal_name' => 'Şirket', 'identity_number' => '1234567890', 'tax_office' => 'Vergi dairesi', 'address' => 'Yeni adres'];
        $this->put($url, $attributes)->assertSessionHasErrors('party_type');
        $this->assertSame('individual', $profile->fresh()->party_type);
        $this->assertSame('Ad Soyad', $profile->fresh()->legal_name);
        $attributes['party_type'] = 'individual';
        $attributes['legal_name'] = 'Yeni Ad Soyad';
        $this->put($url, $attributes)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Yeni Ad Soyad', $profile->fresh()->legal_name);
        $this->get(route('subscriber.billing-profiles.edit', $profile))->assertOk()->assertSee('Fatura türü değiştirilemez.');
        $profile->update(['party_type' => 'corporate']);
        $this->put($url, $attributes)->assertSessionHasErrors('party_type');
        $this->assertSame('corporate', $profile->fresh()->party_type);
    }

    public function test_billing_profile_is_saved_without_order_and_retry_reuses_only_own_profile(): void
    {
        [$user] = $this->customer();
        $user->billingProfiles()->delete();
        $attributes = ['label' => 'Ev', 'party_type' => 'individual', 'legal_name' => 'Test Kullanıcı', 'identity_number' => '12345678901', 'address' => 'Fatura adresi'];
        $url = route('subscriber.billing-profiles.store');
        $id = $this->postJson($url, $attributes)->assertOk()->json('profile.id');
        $this->postJson($url, $attributes)->assertOk()->assertJsonPath('profile.id', $id);
        $this->assertDatabaseCount('billing_profiles', 1);
        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->assertSame(0, LegalAcceptance::whereNotNull('user_subscription_id')->count());
        $this->assertDatabaseCount('subscription_payment_attempts', 0);
        [$other] = $this->customer();
        $other->billingProfiles()->delete();
        $otherId = $this->postJson($url, $attributes)->assertOk()->json('profile.id');
        $this->assertNotEquals($id, $otherId);
        $this->assertDatabaseCount('billing_profiles', 2);
    }

    public function test_new_checkout_requires_explicit_billing_profile_selection_for_both_products(): void
    {
        config(['payments.card_enabled' => true, 'paytr.test_mode' => true, 'paytr.allow_test_settlement' => true]);
        [, $apartment, $payload] = $this->customer();
        $profileId = $payload['billing_profile_id'];
        \App\Models\Subscription::where('apartment_id', $apartment->id)->update(['billing_profile_id' => $profileId]);

        $products = [
            ['apartment_id' => $apartment->id],
            ['product' => UserSubscription::PRODUCT_MULTI_APARTMENT],
        ];
        foreach ($products as $query) {
            $this->get(route('subscriber.subscriptions.create', $query))
                ->assertOk()
                ->assertViewHas('selectedBillingProfileId', fn ($value) => $value === null);
        }
        foreach ($products as $query) {
            $this->withSession(['_old_input' => ['billing_mode' => 'existing', 'billing_profile_id' => $profileId]])
                ->get(route('subscriber.subscriptions.create', $query))
                ->assertOk()
                ->assertViewHas('selectedBillingProfileId', $profileId);
        }
    }

    public function test_billing_picker_combines_saved_profiles_and_new_profile_in_one_list_for_both_products(): void
    {
        [$user, $apartment, $payload] = $this->customer();
        foreach ([['apartment_id' => $apartment->id], ['product' => UserSubscription::PRODUCT_MULTI_APARTMENT]] as $query) {
            $page = $this->withSession(['_old_input' => []])->get(route('subscriber.subscriptions.create', $query))->assertOk()
                ->assertSee('data-billing-choice', false)->assertSee('+ Yeni profil oluştur')
                ->assertSee('type="hidden" name="billing_mode" value="existing"', false)
                ->assertDontSee('type="radio" name="billing_mode"', false);
            if (isset($query['product'])) {
                file_put_contents(storage_path('framework/testing/billing-picker-preview.html'), $page->getContent());
            }
            $this->withSession(['_old_input' => ['billing_mode' => 'new', 'billing_label' => 'Yeni taslak']])
                ->get(route('subscriber.subscriptions.create', $query))->assertOk()
                ->assertSee('type="hidden" name="billing_mode" value="new"', false)
                ->assertSee('value="new" selected', false)->assertSee('value="Yeni taslak"', false);
            $this->withSession(['_old_input' => ['billing_mode' => 'existing', 'billing_profile_id' => $payload['billing_profile_id']]])
                ->get(route('subscriber.subscriptions.create', $query))->assertOk()
                ->assertSee('type="hidden" name="billing_profile_id" value="'.$payload['billing_profile_id'].'"', false);
        }
        $user->billingProfiles()->delete();
        $this->withSession(['_old_input' => []])->get(route('subscriber.subscriptions.create', ['product' => UserSubscription::PRODUCT_MULTI_APARTMENT]))
            ->assertOk()->assertSee('Kayıtlı fatura profiliniz yok.')
            ->assertSee('type="hidden" name="billing_mode" value="new"', false);
        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_invalid_billing_profile_is_not_saved_before_payment_step(): void
    {
        [$user] = $this->customer();
        $user->billingProfiles()->delete();
        $this->postJson(route('subscriber.billing-profiles.store'), ['label' => 'Ev', 'party_type' => 'individual'])
            ->assertUnprocessable()->assertJsonValidationErrors(['legal_name', 'identity_number', 'address']);
        $this->assertDatabaseCount('billing_profiles', 0);
        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    private function customer(): array
    {
        $user = User::factory()->withMembershipDocuments()->withBankTransfer()->withPaymentContact()->create();
        $apartment = Apartment::factory()->forUser($user)->create(['unit_count' => 10, 'setup_completed_at' => now()]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        app(SubscriptionCheckout::class)->openFree($user, $apartment);
        $payload = [
            'apartment_ids' => [$apartment->id], 'period' => 'monthly', 'payment_method' => 'havale',
            'accept_sales' => 1, 'checkout_token' => (string) Str::uuid(),
            'quote_signature' => app(CheckoutQuote::class)->signature($user, $apartment),
        ] + $this->billingSelection($user);
        $this->actingAs($user);
        return [$user, $apartment, $payload];
    }

    public function test_all_entry_points_use_one_checkout_page_and_get_requests_create_no_order(): void
    {
        [$user, $apartment] = $this->customer();
        $this->get(route('subscriber.dashboard'))->assertOk()
            ->assertSee(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]), false)
            ->assertDontSee('data-pay-modal', false);
        $this->get(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]))
            ->assertOk()->assertSee('id="subscription-checkout"', false)
            ->assertSee('name="checkout_token"', false)->assertSee('name="quote_signature"', false)
            ->assertSee('type="hidden" name="payment_method" value="havale"', false)
            ->assertSee('Siparişi Oluştur')->assertSee('Satın Almayı İptal Et')
            ->assertSee('Sipariş Özeti')->assertSee('Fatura Bilgilerine Geç')->assertSee('Ödeme Adımına Geç')
            ->assertSee('data-pay-document="distance"', false)->assertSee('data-pay-document="pre"', false)
            ->assertSee('<main id="subscription-checkout"', false)->assertDontSee('id="sidebar"', false);
        $this->get(route('subscriber.subscriptions.create', ['type' => 'renew']))
            ->assertOk()->assertSee('id="subscription-checkout"', false);
        $this->get(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id, 'from' => 'dashboard']))
            ->assertOk()->assertSee('data-checkout-close-url="'.route('dashboard').'"', false);
        $this->get(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id, 'from' => 'https://example.com']))
            ->assertOk()->assertSee('data-checkout-close-url="'.route('subscriber.dashboard').'"', false);
        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->assertDatabaseCount('subscription_payment_attempts', 0);
    }

    public function test_repeated_post_returns_same_order_with_single_consent_pair_and_attempt(): void
    {
        [$user, $apartment, $payload] = $this->customer();
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertRedirect();
        $order = UserSubscription::sole();
        $this->post(route('subscriber.subscriptions.store'), $payload)
            ->assertRedirect(route('subscriber.subscriptions.receipt', $order));
        $this->assertDatabaseCount('user_subscriptions', 1);
        $this->assertSame(2, LegalAcceptance::whereNotNull('user_subscription_id')->count());
        $this->assertDatabaseCount('subscription_payment_attempts', 1);
        $attempt = SubscriptionPaymentAttempt::sole();
        $this->assertSame(PaymentAmount::minor($order->price), $attempt->amount_minor);
        $this->assertSame('bank_transfer', $attempt->provider);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{1,64}$/', $attempt->merchant_oid);
        $this->assertFalse($order->is_active);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_reused_token_with_changed_payload_is_rejected(): void
    {
        [, , $payload] = $this->customer();
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertRedirect();
        $payload['period'] = 'yearly';
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasErrors('checkout_token');
        $this->assertDatabaseCount('user_subscriptions', 1);
    }

    public function test_price_change_requires_new_approval_and_creates_no_financial_records(): void
    {
        [$user, $apartment, $payload] = $this->customer();
        \App\Models\PriceBand::query()->update(['monthly_price' => 999]);
        $this->assertNotSame($payload['quote_signature'], app(CheckoutQuote::class)->signature($user, $apartment));
        $this->from(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]))
            ->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasErrors('quote_signature');
        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->assertSame(0, LegalAcceptance::whereNotNull('user_subscription_id')->count());
        $this->assertDatabaseCount('subscription_payment_attempts', 0);
    }

    public function test_consent_failure_rolls_back_order_profile_and_attempt(): void
    {
        [, , $payload] = $this->customer();
        $profileCount = BillingProfile::count();
        $payload = array_merge($payload, [
            'billing_mode' => 'new', 'billing_label' => 'Yeni profil', 'billing_party_type' => 'individual',
            'billing_legal_name' => 'Ödeyen Kişi', 'billing_identity_number' => '11111111111', 'billing_address' => 'Adres',
        ]);
        $this->partialMock(LegalConsent::class)->shouldReceive('recordSale')->once()->andThrow(new \RuntimeException('Simulated consent failure'));
        $this->withoutExceptionHandling();
        try {
            $this->post(route('subscriber.subscriptions.store'), $payload);
            $this->fail('The transaction must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated consent failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->assertDatabaseCount('subscription_payment_attempts', 0);
        $this->assertSame($profileCount, BillingProfile::count());
    }

    public function test_changed_sale_document_requires_renewed_consent(): void
    {
        [, , $payload] = $this->customer();
        \App\Models\LegalDocumentVersion::publish(LegalConsent::DISTANCE_SALES, 'checkout-new', 'Güncel sözleşme', 'Yeni sözleşme metni');
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasErrors('quote_signature');
        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->assertSame(0, LegalAcceptance::whereNotNull('user_subscription_id')->count());
    }

    public function test_finalization_and_activation_are_idempotent_even_after_payment_soft_delete(): void
    {
        [, , $payload] = $this->customer();
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertRedirect();
        $order = UserSubscription::sole();
        $service = app(FinalizeSubscriptionPayment::class);
        $payment = $service->manual($order, 'havale', 'REF');
        $end = $order->fresh()->expires_at->toDateTimeString();
        $this->assertSame($payment->id, $service->manual($order, 'havale', 'REF')->id);
        app(SubscriptionCheckout::class)->activate($order);
        $this->assertSame($end, $order->fresh()->expires_at->toDateTimeString());
        $payment->delete();
        $this->assertSame($payment->id, $service->manual($order, 'havale', 'REF')->id);
        $this->assertSame(1, SubscriptionPayment::withTrashed()->count());
        $this->assertSame('succeeded', SubscriptionPaymentAttempt::sole()->status);
    }

    public function test_cancelled_order_cannot_be_settled_and_attempt_is_cancelled(): void
    {
        [, , $payload] = $this->customer();
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertRedirect();
        $order = UserSubscription::sole();
        $this->post(route('subscriber.subscriptions.cancel', $order))->assertRedirect();
        $this->assertSame('cancelled', SubscriptionPaymentAttempt::sole()->status);
        try {
            app(FinalizeSubscriptionPayment::class)->manual($order, 'havale');
            $this->fail('Cancelled orders cannot be settled.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('subscription', $exception->errors());
        }
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_minor_unit_conversion_is_exact(): void
    {
        $this->assertSame(29, PaymentAmount::minor('0.29'));
        $this->assertSame(1001, PaymentAmount::minor('10.01'));
        $this->assertSame(1190, PaymentAmount::minor('11.9'));
        $this->assertSame(100, PaymentAmount::minor('1'));
    }

    public function test_new_token_for_an_apartment_with_a_pending_order_continues_that_order(): void
    {
        [, , $payload] = $this->customer();
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertRedirect();
        $order = UserSubscription::sole();
        $payload['checkout_token'] = (string) Str::uuid();
        $this->post(route('subscriber.subscriptions.store'), $payload)
            ->assertRedirect(route('subscriber.subscriptions.receipt', $order));
        $this->assertDatabaseCount('user_subscriptions', 1);
        $this->assertDatabaseCount('subscription_payment_attempts', 1);
        $this->assertSame(2, LegalAcceptance::whereNotNull('user_subscription_id')->count());
    }

    public function test_checkout_contact_is_read_only_and_comes_from_profile_instead_of_old_form_values(): void
    {
        config(['payments.card_enabled' => true]);
        [$user, $apartment] = $this->customer();
        $user->update(['address' => 'Müşteri iletişim adresi']);
        $this->withSession(['_old_input' => ['payer_address' => 'FORGED-ADDRESS']])
            ->get(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]))->assertOk()
            ->assertSee('Ödeme İletişim Bilgileri')
            ->assertSee('Bu bilgiler PayTR ödemesi için hesap profilinizden alınır. Faturanız, Fatura adımında seçtiğiniz profile göre düzenlenir.')
            ->assertSee('Müşteri iletişim adresi')->assertDontSee('Güncellemek için')
            ->assertDontSee('FORGED-ADDRESS')->assertDontSee('Fatura adresini kullan')
            ->assertDontSee('name="payer_name"', false)->assertDontSee('name="payer_email"', false)
            ->assertDontSee('name="payer_phone"', false)->assertDontSee('name="payer_address"', false);
    }

    public function test_card_preparation_requires_payer_details_and_cannot_be_manually_settled_or_cancelled(): void
    {
        config(['payments.card_enabled' => true]);
        [$user, , $payload] = $this->customer();
        $user->update(['phone' => null, 'address' => null]);
        $payload['payment_method'] = 'kredi_kartı';
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasErrors(['payer_phone', 'payer_address']);
        $this->assertDatabaseCount('user_subscriptions', 0);
        $user->update(['phone' => '5551112233', 'address' => 'Profil adresi']);
        $payload += ['payer_name' => 'Ödeyen Kişi', 'payer_email' => 'payer@example.com', 'payer_phone' => '5551112233', 'payer_address' => 'Ödeme adresi'];
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertRedirect();
        $attempt = SubscriptionPaymentAttempt::sole();
        $this->assertSame('paytr', $attempt->provider);
        $this->assertSame($user->name, $attempt->payer_snapshot['payer_name']);
        $this->assertSame($user->email, $attempt->payer_snapshot['payer_email']);
        $this->assertSame('Profil adresi', $attempt->payer_snapshot['payer_address']);
        $this->assertStringNotContainsString('payer@example.com', $attempt->getRawOriginal('payer_snapshot'));
        $order = UserSubscription::sole();
        $this->post(route('subscriber.subscriptions.cancel', $order))->assertSessionHasErrors('subscription');
        try {
            app(FinalizeSubscriptionPayment::class)->manual($order, 'havale');
            $this->fail('Card payments need verified provider settlement.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('payment_method', $exception->errors());
        }
        $this->assertDatabaseCount('subscription_payments', 0);
        $this->assertFalse($order->fresh()->is_active);
    }

    public function test_unknown_attempt_blocks_customer_cancellation_and_survives_admin_soft_deletion(): void
    {
        [, , $payload] = $this->customer();
        $this->post(route('subscriber.subscriptions.store'), $payload)->assertRedirect();
        $order = UserSubscription::sole();
        $attempt = SubscriptionPaymentAttempt::sole();
        $attempt->update(['status' => 'unknown']);
        $this->assertSame($attempt->id, app(\App\Support\SubscriptionPaymentAttempts::class)->open($order)->id);
        $this->post(route('subscriber.subscriptions.cancel', $order))->assertSessionHasErrors('subscription');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->delete(route('admin.orders.destroy', $order), ['current_password' => 'password'])
            ->assertRedirect(route('admin.orders.index'));
        $this->assertSoftDeleted($order);
        $this->assertSame('unknown', $attempt->fresh()->status);
        $this->assertSame('pending', $order->items()->first()->status);
        $this->assertDatabaseCount('subscription_payment_attempts', 1);
    }
}
