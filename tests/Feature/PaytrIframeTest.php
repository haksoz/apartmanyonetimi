<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\SubscriptionPaymentAttempt;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\LegalConsent;
use App\Support\Paytr\StartIframe;
use App\Support\SubscriptionCheckout;
use App\Support\SubscriptionPaymentAttempts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaytrIframeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.card_enabled' => true, 'paytr.merchant_id' => '123456', 'paytr.merchant_key' => 'iframe-test-key',
            'paytr.merchant_salt' => 'iframe-test-salt', 'paytr.public_url' => 'https://payments.example.com',
            'paytr.test_mode' => true, 'paytr.allow_test_settlement' => true]);
        Http::preventStrayRequests();
    }

    private function order(): UserSubscription
    {
        $user = User::factory()->withMembershipDocuments()->withPaymentContact()->create();
        $apartment = Apartment::factory()->forUser($user)->create(['unit_count' => 10, 'setup_completed_at' => now()]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        $checkout = app(SubscriptionCheckout::class);
        $checkout->openFree($user, $apartment);
        $profile = $user->billingProfiles()->create(['label' => 'Ev', 'party_type' => 'individual', 'legal_name' => 'Ad Soyad', 'identity_number' => '12345678901', 'address' => 'Adres', 'is_active' => true]);
        $order = $checkout->openPending($user, collect([$apartment]), 'monthly', 'kredi_kartı', $profile);
        app(LegalConsent::class)->recordSale($user, $order, Request::create('/'));
        app(SubscriptionPaymentAttempts::class)->open($order)->update(['payer_snapshot' => [
            'payer_name' => 'Ad Soyad', 'payer_email' => 'payer@example.com', 'payer_phone' => '5551112233', 'payer_address' => 'Adres',
        ]]);
        $this->actingAs($user);

        return $order;
    }

    private function start(UserSubscription $order): SubscriptionPaymentAttempt
    {
        return app(StartIframe::class)->start($order, '8.8.8.8');
    }

    private function assertUnpaid(UserSubscription $order): void
    {
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertFalse($order->fresh()->is_active);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_token_request_is_signed_from_snapshots_and_sent_once_outside_reservation_transaction(): void
    {
        $order = $this->order();
        $level = DB::transactionLevel();
        Http::fake(function ($request) use ($order, $level) {
            $this->assertSame($level, DB::transactionLevel());
            $attempt = $order->paymentAttempts()->sole();
            $this->assertNotNull($attempt->submitted_at);
            $this->assertSame('unknown', $attempt->status);
            $this->assertSame(StartIframe::ENDPOINT, $request->url());
            $this->assertSame((string) $attempt->amount_minor, $request['payment_amount']);
            $this->assertSame('1', $request['no_installment']);
            $this->assertSame('TL', $request['currency']);
            $this->assertSame('1', $request['test_mode']);
            $this->assertSame('0', $request['debug_on']);
            $this->assertStringStartsWith('https://payments.example.com/', $request['merchant_ok_url']);
            $this->assertSame($request['merchant_ok_url'], $request['merchant_fail_url']);
            $basket = json_decode(base64_decode($request['user_basket']), true);
            $this->assertSame($order->price, $basket[0][1]);
            $input = '123456'.'8.8.8.8'.$attempt->merchant_oid.'payer@example.com'.$attempt->amount_minor.$request['user_basket'].'1'.'0'.'TL'.'1'.'iframe-test-salt';
            $this->assertSame(base64_encode(hash_hmac('sha256', $input, 'iframe-test-key', true)), $request['paytr_token']);

            return Http::response(['status' => 'success', 'token' => str_repeat('a', 56)]);
        });
        $attempt = $this->start($order);
        $this->assertSame('pending', $attempt->status);
        $this->assertSame(str_repeat('a', 56), $attempt->iframe_token);
        $this->assertNotSame($attempt->iframe_token, $attempt->getRawOriginal('iframe_token'));
        $this->assertArrayNotHasKey('iframe_token', $attempt->toArray());
        $this->assertArrayNotHasKey('payer_snapshot', $attempt->toArray());
        $this->start($order);
        Http::assertSentCount(1);
        $this->assertUnpaid($order);
    }

    public function test_local_token_request_uses_public_override_in_payload_and_signature(): void
    {
        app()->instance('env', 'local');
        config(['paytr.local_test_ip' => '78.177.167.115']);
        $order = $this->order();
        Http::fake(function ($request) {
            $this->assertSame('78.177.167.115', $request['user_ip']);
            $input = '';
            foreach (['merchant_id', 'user_ip', 'merchant_oid', 'email', 'payment_amount', 'user_basket', 'no_installment', 'max_installment', 'currency', 'test_mode'] as $field) {
                $input .= $request[$field];
            }
            $this->assertSame(base64_encode(hash_hmac('sha256', $input.'iframe-test-salt', 'iframe-test-key', true)), $request['paytr_token']);

            return Http::response(['status' => 'success', 'token' => str_repeat('f', 56)]);
        });
        app(StartIframe::class)->start($order, '127.0.0.1');
        Http::assertSentCount(1);
        $this->assertUnpaid($order);
    }

    public function test_new_checkout_replaces_old_pending_card_order_and_duplicate_post_reuses_new_order(): void
    {
        $order = $this->order();
        $apartment = $order->items()->first()->apartment;
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => str_repeat('e', 56)])]);
        $payload = ['apartment_ids' => [$apartment->id], 'period' => 'monthly', 'payment_method' => 'kredi_kartı',
            'billing_mode' => 'existing', 'billing_profile_id' => $order->billing_profile_id,
            'checkout_token' => (string) \Illuminate\Support\Str::uuid(),
            'quote_signature' => app(\App\Support\CheckoutQuote::class)->signature($order->user, $apartment),
            'payer_name' => 'Ad Soyad', 'payer_email' => 'payer@example.com', 'payer_phone' => '5551112233', 'payer_address' => 'Adres', 'accept_sales' => 1, 'checkout_return' => 'dashboard'];
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->post(route('subscriber.subscriptions.store'), $payload)->assertRedirect();
        $new = UserSubscription::where('checkout_token', $payload['checkout_token'])->sole();
        $this->assertNotSame($order->id, $new->id);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->post(route('subscriber.subscriptions.store'), $payload)
            ->assertRedirect(route('subscriber.subscriptions.card', $new));
        $this->get(route('subscriber.subscriptions.card', $new))->assertOk()->assertSee('PayTR güvenli kart ödeme formu')
            ->assertSee('id="apartment-setup-close" href="'.route('dashboard').'"', false);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('user_subscriptions', 2);
        $this->assertUnpaid($new);
    }

    public function test_missing_sale_acceptance_blocks_token_request(): void
    {
        $order = $this->order();
        $order->legalAcceptances()->delete();
        try {
            $this->start($order);
            $this->fail('Sale acceptance is required before external request.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('card_payment', $exception->errors());
        }
        Http::assertNothingSent();
        $this->assertNull($order->paymentAttempts()->sole()->submitted_at);
    }

    public function test_test_mode_cannot_launch_a_preexisting_live_attempt(): void
    {
        $order = $this->order();
        $order->paymentAttempts()->sole()->update(['is_test' => false]);
        try {
            $this->start($order);
            $this->fail('An old live attempt must not bypass test-only mode.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('card_payment', $exception->errors());
        }
        Http::assertNothingSent();
        $this->get(route('subscriber.subscriptions.card-status', $order))->assertJsonPath('can_start', false);
    }

    public function test_revoked_card_permission_blocks_starting_an_existing_unsubmitted_order(): void
    {
        $order = $this->order();
        $order->load('user');
        User::whereKey($order->user_id)->update(['card_payment_allowed' => false]);
        $this->post(route('subscriber.subscriptions.card.start', $order))
            ->assertSessionHasErrors('card_payment');
        Http::assertNothingSent();
        $this->assertNull($order->paymentAttempts()->sole()->submitted_at);
    }

    public function test_timeout_remains_unknown_and_never_reissues_http_or_new_attempt(): void
    {
        $order = $this->order();
        $requests = 0;
        Http::fake(function () use (&$requests) {
            $requests++;
            throw new ConnectionException('Do not log raw transport details');
        });
        $first = $this->start($order);
        try {
            $this->start($order);
            $this->fail('An unavailable checkout must not be retried automatically.');
        } catch (ValidationException) {}
        $this->assertSame('unknown', $first->fresh()->status);
        $this->assertSame(1, $requests);
        $this->assertNull($first->iframe_token);
        $this->assertNotNull($order->fresh()->checkout_abandoned_at);
        $this->assertSame('connection_error', $first->fresh()->token_failure_code);
        $this->assertDatabaseCount('subscription_payment_attempts', 1);
        $this->assertUnpaid($order);
    }

    public function test_connection_diagnostics_do_not_log_raw_exception_or_credentials(): void
    {
        $order = $this->order();
        \Illuminate\Support\Facades\Log::spy();
        Http::fake(fn () => throw new ConnectionException('cURL error 60: raw-private-detail iframe-test-key payer@example.com'));
        $attempt = $this->start($order);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->with(
            'PayTR iframe request did not provide a usable token.',
            ['attempt_id' => $attempt->id, 'order_id' => $order->id, 'outcome' => 'unknown', 'failure_code' => 'tls_certificate_error', 'http_status' => null],
        );
        $this->get(route('subscriber.subscriptions.card-result', $order))->assertOk()
            ->assertSee('PayTR ödeme ekranı henüz açılamadı.')
            ->assertDontSee('Ödeme sonucunuz bekleniyor.')->assertDontSee('raw-private-detail');
    }

    public function test_invalid_token_response_logs_shape_without_token_value(): void
    {
        $order = $this->order();
        \Illuminate\Support\Facades\Log::spy();
        $token = str_repeat('x', 2049);
        Http::fake(fn () => Http::response(['status' => 'success', 'token' => $token]));
        $attempt = $this->start($order);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->with(
            'PayTR iframe request did not provide a usable token.',
            ['attempt_id' => $attempt->id, 'order_id' => $order->id, 'outcome' => 'unknown',
                'failure_code' => 'invalid_token_response', 'http_status' => 200,
                'response_format' => 'json', 'provider_status' => 'success', 'has_token' => true,
                'token_length' => 2049, 'token_format_valid' => false],
        );
        $this->assertNull($attempt->iframe_token);
        $this->assertUnpaid($order);
    }

    public function test_token_rejection_closes_customer_order_and_restarts_with_a_new_quote_and_oid(): void
    {
        $order = $this->order();
        Http::fakeSequence()->push(['status' => 'failed', 'reason' => 'Provider internal details'])
            ->push(['status' => 'success', 'token' => str_repeat('b', 56)]);
        $first = $this->start($order);
        $this->assertSame('failed', $first->status);
        $this->assertSame('provider_rejected', $first->token_failure_code);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->checkout_abandoned_at);
        $this->get(route('subscriber.subscriptions.index'))->assertOk()->assertDontSee($order->order_number);
        $this->get(route('subscriber.subscriptions.card-result', $order))->assertOk()
            ->assertSee('Ödeme ekranı açılamadı')->assertSee('Yeniden başla')
            ->assertDontSee('Kart bilgilerinizi kontrol')->assertDontSee('Sipariş detayı');
        $this->get(route('subscriber.subscriptions.card-status', $order))->assertJsonPath('state', 'screen_failed')
            ->assertJsonPath('can_start', false)->assertJsonPath('can_restart', true);
        $apartment = $order->items()->first()->apartment;
        $new = app(SubscriptionCheckout::class)->openPending($order->user, collect([$apartment]), 'yearly', 'kredi_kartı', $order->billingProfile);
        app(LegalConsent::class)->recordSale($order->user, $new, Request::create('/'));
        app(SubscriptionPaymentAttempts::class)->open($new)->update(['payer_snapshot' => $first->payer_snapshot]);
        $second = $this->start($new);
        $this->assertNotSame($first->merchant_oid, $second->merchant_oid);
        $this->assertSame('payer@example.com', $second->payer_snapshot['payer_email']);
        $this->assertSame('pending', $second->status);
        Http::assertSentCount(2);
        $this->assertUnpaid($new);
    }

    public function test_malformed_success_and_http_error_remain_unknown(): void
    {
        foreach ([['status' => 'success', 'token' => "invalid\ntoken"], ['status' => 'unexpected'], null] as $result) {
            $order = $this->order();
            Http::fake(fn () => Http::response($result, $result === null ? 503 : 200));
            $this->assertSame('unknown', $this->start($order)->status);
            $this->assertUnpaid($order);
        }
    }

    public function test_token_connection_failure_can_still_be_resolved_by_a_verified_callback(): void
    {
        foreach (['success', 'failed'] as $status) {
            $order = $this->order();
            Http::fake(fn () => throw new ConnectionException('Unavailable'));
            $attempt = $this->start($order);
            $this->get(route('subscriber.subscriptions.card-status', $order))
                ->assertJsonPath('state', 'screen_unavailable')->assertJsonPath('can_start', false)
                ->assertJsonPath('can_restart', false);
            $this->get(route('subscriber.subscriptions.index'))->assertOk()->assertDontSee($order->order_number);
            $this->post(route('payments.paytr.callback'), $this->callbackPayload($attempt, $status))->assertOk();
            if ($status === 'success') {
                $this->assertTrue($order->fresh()->is_active);
                $this->assertNull($order->fresh()->checkout_abandoned_at);
                $this->get(route('subscriber.subscriptions.card-status', $order))->assertJsonPath('state', 'paid');
            } else {
                $this->assertSame('cancelled', $order->fresh()->status);
                $this->assertSame('system', $order->fresh()->cancelled_by);
                $this->get(route('subscriber.subscriptions.card-status', $order))
                    ->assertJsonPath('state', 'screen_failed')->assertJsonPath('can_restart', true);
            }
        }
    }

    public function test_missing_keys_or_non_public_origin_or_private_ip_block_external_requests(): void
    {
        foreach ([['paytr.merchant_key', null], ['paytr.public_url', 'http://kapitalonlineapartmanyonetim.test'],
            ['paytr.public_url', 'https://localhost'], ['paytr.public_url', 'https://127.0.0.1'],
            ['paytr.public_url', 'https://example.com/path'], ['payments.card_enabled', false]] as [$key, $value]) {
            $order = $this->order();
            $old = config($key);
            config([$key => $value]);
            try {
                $this->start($order);
                $this->fail('Unconfigured checkout must not call PayTR.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('card_payment', $exception->errors());
            } finally {
                config([$key => $old]);
            }
        }
        try {
            app(StartIframe::class)->start($this->order(), '127.0.0.1');
            $this->fail('Private client IP is not usable for PayTR.');
        } catch (ValidationException) {}
        Http::assertNothingSent();
    }

    public function test_payment_pages_are_read_only_and_private_and_cannot_forge_success(): void
    {
        $order = $this->order();
        $this->get(route('subscriber.subscriptions.card-result', $order).'?status=success')
            ->assertOk()->assertSee('Ödeme sonucunuz doğrulanıyor.')->assertDontSee('Ödemeniz onaylandı.');
        $this->get(route('subscriber.subscriptions.card-status', $order))->assertOk()->assertJsonPath('state', 'ready');
        $this->get(route('subscriber.subscriptions.card', $order))->assertRedirect(route('subscriber.subscriptions.card-result', $order));
        $this->assertUnpaid($order);
        Http::assertNothingSent();
        $this->actingAs(User::factory()->withMembershipDocuments()->create());
        // Ownership is also checked independently of the commerce menu middleware.
        $this->get(route('subscriber.subscriptions.card-result', $order))->assertForbidden();
        $this->get(route('subscriber.subscriptions.card-status', $order))->assertForbidden();
        $this->post(route('subscriber.subscriptions.card.start', $order))->assertForbidden();
    }

    public function test_cached_iframe_is_reused_and_expired_token_never_starts_another_charge(): void
    {
        $order = $this->order();
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => str_repeat('c', 56)])]);
        $attempt = $this->start($order);
        $this->get(route('subscriber.subscriptions.card', $order))->assertOk()
            ->assertSee('https://www.paytr.com/odeme/guvenli/'.str_repeat('c', 56), false)
            ->assertSee('PayTR güvenli kart ödeme formu')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->travel(31)->minutes();
        $this->get(route('subscriber.subscriptions.card', $order))->assertRedirect(route('subscriber.subscriptions.card-result', $order));
        $this->get(route('subscriber.subscriptions.card-status', $order))->assertJsonPath('state', 'waiting')->assertJsonPath('can_start', false);
        $this->start($order);
        Http::assertSentCount(1);
        $this->assertUnpaid($order);
    }

    public function test_provider_token_with_punctuation_is_preserved_and_encoded_as_one_url_segment(): void
    {
        $order = $this->order();
        $token = '123456789:'.str_repeat('a', 60).'_+-=';
        $this->assertSame(74, strlen($token));
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => $token])]);
        $attempt = $this->start($order);
        $this->assertSame('pending', $attempt->status);
        $this->assertSame($token, $attempt->iframe_token);
        $this->get(route('subscriber.subscriptions.card', $order))->assertOk()
            ->assertSee('https://www.paytr.com/odeme/guvenli/'.rawurlencode($token), false);
        $this->start($order);
        Http::assertSentCount(1);
        $this->assertUnpaid($order);
    }

    public function test_callback_can_win_race_with_token_response_and_is_the_only_activation_source(): void
    {
        $order = $this->order();
        Http::fake(function ($request) use ($order) {
            $attempt = $order->paymentAttempts()->sole();
            $payload = ['merchant_oid' => $attempt->merchant_oid, 'status' => 'success', 'total_amount' => (string) $attempt->amount_minor,
                'payment_amount' => (string) $attempt->amount_minor, 'currency' => 'TL', 'payment_type' => 'card', 'test_mode' => '1'];
            $payload['hash'] = base64_encode(hash_hmac('sha256', $attempt->merchant_oid.'iframe-test-salt'.'success'.$attempt->amount_minor, 'iframe-test-key', true));
            $this->post(route('payments.paytr.callback'), $payload)->assertOk()->assertContent('OK');

            return Http::response(['status' => 'success', 'token' => str_repeat('d', 56)]);
        });
        $attempt = $this->start($order);
        $this->assertSame('succeeded', $attempt->status);
        $this->assertNull($attempt->iframe_token);
        $this->get(route('subscriber.subscriptions.card-status', $order))->assertJsonPath('state', 'paid')->assertJsonPath('can_start', false);
        $this->assertDatabaseCount('subscription_payments', 1);
    }

    private function callbackPayload(SubscriptionPaymentAttempt $attempt, string $status): array
    {
        $total = $status === 'success' ? (string) $attempt->amount_minor : '0';
        return ['merchant_oid' => $attempt->merchant_oid, 'status' => $status, 'total_amount' => $total,
            'payment_amount' => (string) $attempt->amount_minor, 'currency' => 'TL', 'payment_type' => 'card', 'test_mode' => '1',
            'hash' => base64_encode(hash_hmac('sha256', $attempt->merchant_oid.'iframe-test-salt'.$status.$total, 'iframe-test-key', true))];
    }

    public function test_multi_apartment_can_be_bought_before_any_building_and_opens_capacity_only_after_verified_payment(): void
    {
        $user = User::factory()->withMembershipDocuments()->withApartmentQuota(1)->withPaymentContact()
            ->create(['role' => 'user', 'address' => null]);
        $quota = app(\App\Support\UserApartmentQuota::class);
        $billing = $this->billingSelection($user, ['legal_name' => 'Test Üye', 'identity_number' => '12345678901', 'address' => 'Fatura adresi']);
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('Aylık seç')->assertSee('Yıllık seç');
        $screen = $this->get(route('subscriber.subscriptions.create', [
            'product' => UserSubscription::PRODUCT_MULTI_APARTMENT, 'period' => 'yearly',
        ]))->assertOk();
        $journey = $screen->viewData('checkoutJourney');
        $this->assertNull($journey->apartment_id);
        $this->postJson(route('subscriber.checkout-journeys.events', $journey->uuid), [
            'type' => 'changed', 'stage' => 'plan', 'period' => 'yearly',
        ])->assertNoContent();
        $this->patchJson(route('subscriber.checkout-contact.update'), [
            'checkout_journey' => $journey->uuid, 'address' => 'Sonradan tamamlanan adres',
        ])->assertOk();
        $this->assertSame('Sonradan tamamlanan adres', $user->fresh()->address);
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => 'new-member-multi-token'])]);
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->post(route('subscriber.subscriptions.store'), $billing + [
            'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT, 'period' => 'yearly',
            'payment_method' => 'kredi_kartı', 'checkout_token' => (string) \Illuminate\Support\Str::uuid(),
            'checkout_journey' => $journey->uuid, 'quote_signature' => $screen->viewData('quoteSignature'), 'accept_sales' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $order = $user->subscriptions()->sole();
        $this->assertNull($order->items()->sole()->apartment_id);
        $this->assertSame(1, $quota->definedLimit($user));
        $this->assertDatabaseCount('apartments', 0);
        $attempt = $order->paymentAttempts()->sole();
        $this->assertSame(500000, $attempt->amount_minor);
        $notification = $this->callbackPayload($attempt, 'success');
        $this->post(route('payments.paytr.callback'), $notification)->assertOk()->assertContent('OK');
        $this->post(route('payments.paytr.callback'), $notification)->assertOk()->assertContent('OK');
        $this->assertSame(5, $quota->definedLimit($user));
        $this->assertSame('user', $user->fresh()->role);
        $this->assertSame(1, $order->payments()->count());
        $this->assertDatabaseCount('apartments', 0);
        $this->get(route('subscriber.dashboard'))->assertOk()->assertSee('0 / 5')
            ->assertSee('Aktif abonelik')->assertSee(route('apartments.create'), false);
        $this->get(route('apartments.create'))->assertOk();
    }

    public function test_multi_apartment_checkout_uses_shared_paytr_and_renews_account_quota(): void
    {
        $user = User::factory()->withMembershipDocuments()->withApartmentQuota(1)->withPaymentContact()->create();
        $apartment = Apartment::factory()->forUser($user)->create(['is_active' => true, 'setup_completed_at' => now()]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        $profile = $user->billingProfiles()->create(['label' => 'Ev', 'party_type' => 'individual', 'legal_name' => 'Ad Soyad', 'identity_number' => '12345678901', 'address' => 'Adres', 'is_active' => true]);
        $product = UserSubscription::PRODUCT_MULTI_APARTMENT;
        $quota = app(\App\Support\UserApartmentQuota::class);
        $admin = User::factory()->admin()->create();
        $customerDetail = route('admin.customers.show', $user);
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => 'valid-multi-token'])]);

        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('Aylık seç')->assertSee('Yıllık seç');
        $previous = null;
        foreach (['monthly' => 50000, 'yearly' => 500000] as $period => $amountMinor) {
            $checkout = route('subscriber.subscriptions.create', ['product' => $product, 'period' => $period]);
            $screen = $this->get($checkout)->assertOk()->assertSee('AidatCep Çoklu Apartman Yönetimi Aboneliği');
            $payload = [
                'product_code' => $product,
                'period' => $period,
                'payment_method' => 'kredi_kartı',
                'checkout_token' => (string) \Illuminate\Support\Str::uuid(),
                'checkout_journey' => $screen->viewData('checkoutJourney')->uuid,
                'quote_signature' => $screen->viewData('quoteSignature'),
                'accept_sales' => '1',
                'billing_mode' => 'existing',
                'billing_profile_id' => $profile->id,
            ];
            $response = $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
                ->post(route('subscriber.subscriptions.store'), $payload);
            $response->assertSessionHasNoErrors();
            $order = UserSubscription::where('product_code', $product)->where('period', $period)->sole();
            $response->assertRedirect(route('subscriber.subscriptions.card', $order));
            $attempt = $order->paymentAttempts()->sole();
            $this->assertSame($amountMinor, $attempt->amount_minor);
            $this->assertNull($order->items()->sole()->apartment_id);
            $this->assertSame($previous === null ? 1 : 5, $quota->definedLimit($user));
            if ($previous === null) {
                $this->actingAs($admin)->get($customerDetail)->assertOk()
                    ->assertSee('customer-multi-apartment-title', false)
                    ->assertSee('Ödeme bekleniyor');
                $this->actingAs($user);
            }

            $notification = $this->callbackPayload($attempt, 'success');
            $this->post(route('payments.paytr.callback'), $notification)->assertOk()->assertContent('OK');
            $this->post(route('payments.paytr.callback'), $notification)->assertOk()->assertContent('OK');
            $order->refresh();
            $this->assertSame(UserSubscription::STATUS_ACTIVE, $order->status);
            $this->assertSame(1, $order->payments()->count());
            $this->get(route('subscriber.subscriptions.receipt', $order))->assertOk()->assertSee('AidatCep Çoklu Apartman Yönetimi Aboneliği');
            if ($previous !== null) {
                $this->assertTrue($previous->expires_at->equalTo($order->started_at));
            }
            $previous = $order;
        }

        $this->assertSame(5, $quota->definedLimit($user));
        $this->assertSame('free', $apartment->fresh()->billing_plan);
        $this->get(route('subscriber.subscriptions.index'))->assertOk()->assertSee('AidatCep Çoklu Apartman Yönetimi Aboneliği');
        $this->get(route('subscriber.dashboard'))->assertOk()->assertSee('1 / 5')->assertSee('Abonelik bitişi');
        foreach (Apartment::factory()->count(4)->forUser($user)->create(['is_active' => true]) as $additional) {
            $additional->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        }
        $this->assertSame(5, $quota->currentCount($user));
        $this->assertFalse($quota->canCreate($user));
        $this->assertFalse($quota->hasRoomForManagement($user));
        $this->actingAs($admin)
            ->get($customerDetail)->assertOk()
            ->assertSee('Abonelik dahil geçerli limit')
            ->assertSee('5 / 5')
            ->assertSee('Sonraki dönem')
            ->assertSee('Yenileme siparişi')
            ->assertSee('data-saved-value="1"', false);
        $this->travelTo($previous->expires_at->copy()->addSecond());
        $this->assertSame(1, $quota->definedLimit($user));
        $this->assertSame(5, $quota->currentCount($user));
        $this->get($customerDetail)->assertOk()->assertSee('Sona erdi')->assertSee('5 / 1')
            ->assertDontSee('Yenileme siparişi');
    }

    public function test_confirmed_exit_hides_checkout_keeps_admin_history_and_restarts_at_plan(): void
    {
        $order = $this->order();
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => 'valid-token-123'])]);
        $this->start($order);
        $this->withSession(['subscription_return.'.$order->id => 'dashboard'])
            ->postJson(route('subscriber.subscriptions.card-abandon', $order))
            ->assertOk()->assertJsonPath('redirect', route('dashboard'));
        $this->assertNotNull($order->fresh()->checkout_abandoned_at);
        $this->assertUnpaid($order);
        $this->get(route('subscriber.subscriptions.index'))->assertOk()->assertDontSee($order->order_number);
        $apartment = $order->items()->first()->apartment;
        $this->assertNull(app(\App\Support\SubscriberApartmentOverview::class)->coverageFor($apartment)['pending']);
        $this->get(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]))
            ->assertOk()->assertSee('data-pay-step="plan"', false);
        $this->get(route('subscriber.subscriptions.card', $order))
            ->assertRedirect(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]));
        $this->postJson(route('subscriber.subscriptions.card-abandon', $order))->assertOk();
        $this->get(route('subscriber.subscriptions.card-status', $order))
            ->assertJsonPath('state', 'abandoned')->assertJsonPath('can_start', false);
        Http::assertSentCount(1);
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.orders.show', $order))
            ->assertOk()->assertSee('Yarım bırakıldı')->assertDontSee('Onayla ve aktif et');
    }

    public function test_abandoned_attempt_cannot_resume_but_new_checkout_can_start_with_new_reference(): void
    {
        $order = $this->order();
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => 'valid-token-123'])]);
        $this->start($order);
        $this->postJson(route('subscriber.subscriptions.card-abandon', $order))->assertOk();
        try {
            $this->start($order);
            $this->fail('A closed checkout must not resume.');
        } catch (ValidationException) {}
        $apartment = $order->items()->first()->apartment;
        $payload = ['apartment_ids' => [$apartment->id], 'period' => 'yearly', 'payment_method' => 'kredi_kartı',
            'billing_mode' => 'existing', 'billing_profile_id' => $order->billing_profile_id,
            'checkout_token' => (string) \Illuminate\Support\Str::uuid(),
            'quote_signature' => app(\App\Support\CheckoutQuote::class)->signature($order->user, $apartment),
            'payer_name' => 'Ad Soyad', 'payer_email' => 'payer@example.com', 'payer_phone' => '5551112233', 'payer_address' => 'Adres', 'accept_sales' => 1];
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->post(route('subscriber.subscriptions.store'), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('user_subscriptions', 2);
        $this->assertSame('cancelled', $order->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_late_success_after_exit_is_not_lost_and_becomes_a_real_visible_order_once(): void
    {
        $order = $this->order();
        $attempt = $order->paymentAttempts()->sole();
        $attempt->update(['submitted_at' => now()]);
        $this->postJson(route('subscriber.subscriptions.card-abandon', $order))->assertOk();
        $payload = $this->callbackPayload($attempt, 'success');
        $this->post(route('payments.paytr.callback'), $payload)->assertOk()->assertContent('OK');
        $this->post(route('payments.paytr.callback'), $payload)->assertOk()->assertContent('OK');
        $this->assertTrue($order->fresh()->is_active);
        $this->assertNull($order->fresh()->checkout_abandoned_at);
        $this->assertStringContainsString('Ödeme ekranından çıkıldı:', $order->fresh()->notes);
        $this->assertDatabaseCount('subscription_payments', 1);
        $this->get(route('subscriber.subscriptions.index'))->assertOk()->assertSee($order->order_number);
        $this->postJson(route('subscriber.subscriptions.card-abandon', $order))->assertOk()
            ->assertJsonPath('redirect', route('subscriber.subscriptions.receipt', $order));
        $this->assertNull($order->fresh()->checkout_abandoned_at);
    }

    public function test_failed_callback_closes_abandoned_attempt_and_releases_new_checkout(): void
    {
        $order = $this->order();
        $attempt = $order->paymentAttempts()->sole();
        $attempt->update(['submitted_at' => now()]);
        $this->postJson(route('subscriber.subscriptions.card-abandon', $order))->assertOk();
        $payload = $this->callbackPayload($attempt, 'failed');
        $this->post(route('payments.paytr.callback'), $payload)->assertOk()->assertContent('OK');
        $this->post(route('payments.paytr.callback'), $payload)->assertOk()->assertContent('OK');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->checkout_abandoned_at);
        $apartment = $order->items()->first()->apartment;
        $new = app(SubscriptionCheckout::class)->openPending($order->user, collect([$apartment]), 'yearly', 'kredi_kartı', $order->billingProfile);
        $this->assertNotSame($order->id, $new->id);
        $this->assertSame('yearly', $new->period);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_exit_before_submission_cancels_immediately_and_non_owner_cannot_abandon(): void
    {
        $order = $this->order();
        $this->postJson(route('subscriber.subscriptions.card-abandon', $order))->assertOk();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('cancelled', $order->paymentAttempts()->sole()->status);
        $otherOrder = $this->order();
        $this->postJson(route('subscriber.subscriptions.card-abandon', $order))->assertForbidden();
        $this->assertNull($otherOrder->fresh()->checkout_abandoned_at);
    }

    public function test_card_screen_uses_three_minutes_and_records_renewal_without_extending_paytr_token(): void
    {
        $order = $this->order();
        app(\App\Support\CheckoutJourneyTracking::class)->attach($order, null);
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => 'valid-token-123'])]);
        $attempt = $this->start($order);
        $expiry = $attempt->token_expires_at->toIso8601String();
        $this->get(route('subscriber.subscriptions.card', $order))->assertOk()
            ->assertSee('data-duration-seconds="180"', false)->assertSee('data-response-seconds="20"', false)
            ->assertSee('3 dakika uzat')->assertSee('js/paytr-screen-timeout.js');
        foreach (['card_timeout_prompt', 'card_timeout_renewed'] as $type) {
            $this->postJson(route('subscriber.subscriptions.card-timer', $order), ['type' => $type])->assertNoContent();
            $this->assertDatabaseHas('checkout_journey_events', ['type' => $type]);
        }
        $this->assertSame($expiry, $attempt->fresh()->token_expires_at->toIso8601String());
        $this->assertNull($order->fresh()->checkout_abandoned_at);
        $this->assertUnpaid($order);
        Http::assertSentCount(1);
    }

    public function test_card_screen_timeout_records_exit_once_and_late_success_still_activates(): void
    {
        $order = $this->order();
        app(\App\Support\CheckoutJourneyTracking::class)->attach($order, null);
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => 'valid-token-123'])]);
        $attempt = $this->start($order);
        foreach ([1, 2] as $_) {
            $this->postJson(route('subscriber.subscriptions.card-abandon', $order), ['reason' => 'timeout'])->assertOk();
        }
        $this->assertNotNull($order->fresh()->checkout_abandoned_at);
        $this->assertSame(1, \App\Models\CheckoutJourneyEvent::where('type', 'card_timeout_closed')->count());
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertUnpaid($order);
        $this->postJson(route('subscriber.subscriptions.card-timer', $order), ['type' => 'card_timeout_renewed'])->assertStatus(409);
        $this->post(route('payments.paytr.callback'), $this->callbackPayload($attempt, 'success'))->assertOk()->assertContent('OK');
        $this->assertTrue($order->fresh()->is_active);
        $this->assertNull($order->fresh()->checkout_abandoned_at);
        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_card_timer_events_are_owned_validated_and_reject_expired_provider_tokens(): void
    {
        $order = $this->order();
        Http::fake([StartIframe::ENDPOINT => Http::response(['status' => 'success', 'token' => 'valid-token-123'])]);
        $this->start($order);
        $this->postJson(route('subscriber.subscriptions.card-timer', $order), ['type' => 'paid'])->assertUnprocessable();
        $this->postJson(route('subscriber.subscriptions.card-abandon', $order), ['reason' => 'paid'])->assertUnprocessable();
        $this->actingAs(User::factory()->withMembershipDocuments()->withPaymentContact()->create());
        $this->postJson(route('subscriber.subscriptions.card-timer', $order), ['type' => 'card_timeout_renewed'])->assertForbidden();
        $this->actingAs($order->user);
        $this->travel(31)->minutes();
        $this->postJson(route('subscriber.subscriptions.card-timer', $order), ['type' => 'card_timeout_renewed'])
            ->assertStatus(409)->assertJsonPath('redirect', route('subscriber.subscriptions.card-result', $order));
        $this->assertDatabaseMissing('checkout_journey_events', ['type' => 'card_timeout_renewed']);
    }

    public function test_expiry_uses_paytr_deadline_instead_of_the_early_iframe_display_cutoff(): void
    {
        $this->freezeTime();
        $order = $this->order();
        $attempt = $order->paymentAttempts()->sole();
        $attempt->update(['submitted_at' => now()->subMinutes(30)->addSeconds(5),
            'token_expires_at' => now()->subSeconds(5), 'status' => 'pending']);
        $this->artisan('paytr:expire-checkouts')->assertSuccessful();
        $this->assertNull($order->fresh()->checkout_abandoned_at);
        $this->travel(5)->seconds();
        $this->artisan('paytr:expire-checkouts')->assertSuccessful();
        $this->assertNotNull($order->fresh()->checkout_abandoned_at);
        $this->assertSame('pending', $attempt->fresh()->status);
    }

    public function test_expired_screen_is_archived_without_assuming_the_provider_payment_failed(): void
    {
        $order = $this->order();
        $attempt = $order->paymentAttempts()->sole();
        $attempt->update(['submitted_at' => now()->subMinutes(40), 'token_expires_at' => now()->subMinutes(10), 'status' => 'pending']);
        $this->artisan('paytr:expire-checkouts')->assertSuccessful();
        $this->assertNotNull($order->fresh()->checkout_abandoned_at);
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertUnpaid($order);
        $this->artisan('paytr:expire-checkouts')->assertSuccessful();
        $this->post(route('payments.paytr.callback'), $this->callbackPayload($attempt, 'success'))->assertOk();
        $this->assertTrue($order->fresh()->is_active);
        $this->assertNull($order->fresh()->checkout_abandoned_at);
    }
}
