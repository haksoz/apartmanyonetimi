<?php

namespace Tests\Feature\Subscriber;

use App\Models\Apartment;
use App\Models\OrderInvoice;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\HeaderNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerSubscriptionExperienceTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        return User::factory()->withMembershipDocuments()->withPaymentContact()->create();
    }

    private function order(User $user, Subscription $permanent, array $attributes = []): UserSubscription
    {
        return UserSubscription::factory()->create(array_merge([
            'user_id' => $user->id, 'subscription_id' => $permanent->id,
            'product_code' => $permanent->product_code, 'payment_method' => 'havale',
        ], $attributes));
    }

    public function test_customer_detail_groups_own_orders_and_rejects_another_customer(): void
    {
        $user = $this->member();
        $other = $this->member();
        $permanent = Subscription::create(['user_id' => $user->id, 'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT]);
        $first = $this->order($user, $permanent);
        $next = $this->order($user, $permanent, ['started_at' => now()->addMonth(), 'expires_at' => now()->addMonths(2)]);
        foreach ([$first, $next] as $order) {
            $permanent->items()->create(['subscription_id' => $order->id, 'apartment_name' => 'Çoklu Yönetim', 'unit_count' => 0, 'band_label' => 'Hesap', 'band_min_units' => 0, 'plan' => 'paid', 'status' => 'active',
                'started_at' => $order->started_at, 'expires_at' => $order->expires_at, 'amount' => 100, 'currency' => 'TRY']);
        }
        $this->actingAs($user)->get(route('subscriber.subscriptions.detail', $permanent))->assertOk()
            ->assertSee($first->order_number)->assertSee($next->order_number)->assertSee('Sonraki ödenmiş dönem');
        $this->actingAs($other)->get(route('subscriber.subscriptions.detail', $permanent))->assertNotFound();
    }

    public function test_new_manager_does_not_receive_previous_buyers_order_or_invoice(): void
    {
        $old = $this->member();
        $manager = $this->member();
        $apartment = Apartment::factory()->forUser($manager)->create();
        $apartment->members()->attach($manager->id, ['role' => 'owner', 'is_active' => true]);
        $permanent = Subscription::create(['apartment_id' => $apartment->id, 'product_code' => UserSubscription::PRODUCT_APARTMENT]);
        $order = $this->order($old, $permanent);
        $permanent->items()->create([
            'apartment_id' => $apartment->id, 'subscription_id' => $order->id,
            'apartment_name' => $apartment->name, 'unit_count' => 10, 'band_label' => 'Test', 'band_min_units' => 1,
            'plan' => SubscriptionItem::PLAN_PAID, 'status' => SubscriptionItem::STATUS_ACTIVE,
            'started_at' => now()->subMonth(), 'expires_at' => now()->subDay(), 'amount' => 100, 'currency' => 'TRY',
        ]);
        $details = route('subscriber.apartments.show', $apartment);
        $this->actingAs($manager)->get(route('subscriber.subscriptions.detail', $permanent))->assertRedirect($details);
        $this->get($details)->assertOk()->assertSeeText('Plus dönem geçmişi')
            ->assertSeeText('Ücretli Plus')->assertDontSee($order->order_number);
        $this->get(route('subscriber.subscriptions.invoice-xml', $order))->assertForbidden();
        $this->get(route('subscriber.subscriptions.receipt', $order))->assertForbidden();
    }

    public function test_invoice_download_requires_imported_xml_and_ownership(): void
    {
        $user = $this->member();
        $permanent = Subscription::create(['user_id' => $user->id, 'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT]);
        $order = $this->order($user, $permanent);
        $invoice = OrderInvoice::create(['user_subscription_id' => $order->id, 'invoice_number' => 'TEST-001',
            'invoice_date' => today(), 'snapshot' => ['lines' => []]]);
        $url = route('subscriber.subscriptions.invoice-xml', $order);
        $this->actingAs($user)->get($url)->assertNotFound();
        $xml = '<?xml version="1.0"?><Invoice>TEST-001</Invoice>';
        $invoice->update(['xml_content' => base64_encode($xml), 'xml_imported_at' => now()]);
        $this->get($url)->assertOk()->assertContent($xml)->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('subscriber.subscriptions.receipt', $order))->assertOk()->assertSee('Faturayı indir (XML)');
        $this->actingAs($this->member())->get($url)->assertForbidden();
    }

    public function test_payment_notices_are_available_without_apartments_and_extensions_suppress_expiry_warning(): void
    {
        $user = $this->member();
        $permanent = Subscription::create(['user_id' => $user->id, 'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT]);
        $pending = $this->order($user, $permanent, ['status' => 'pending', 'receipt_reference' => 'REF-1']);
        $this->order($user, $permanent, ['expires_at' => now()->addDays(2)]);
        $this->order($user, $permanent, ['started_at' => now()->addDays(2), 'expires_at' => now()->addMonth()]);
        $notices = app(HeaderNotifications::class)->forUser($user, null, false);
        $this->assertCount(1, $notices);
        $this->assertSame('Ödeme onayı bekleniyor', $notices[0]['title']);
        $this->assertSame(route('subscriber.subscriptions.receipt', $pending), $notices[0]['url']);
        $this->assertSame([], app(HeaderNotifications::class)->forUser($this->member(), null, false));
    }

    public function test_apartment_card_exposes_own_pending_card_payment_and_period_boundaries(): void
    {
        $user = $this->member();
        $apartment = Apartment::factory()->forUser($user)->create(['setup_completed_at' => now(), 'unit_count' => 10]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        $permanent = Subscription::create(['apartment_id' => $apartment->id, 'product_code' => UserSubscription::PRODUCT_APARTMENT]);
        $current = $this->order($user, $permanent);
        $next = $this->order($user, $permanent, ['started_at' => $current->expires_at, 'expires_at' => $current->expires_at->copy()->addMonth()]);
        $pending = $this->order($user, $permanent, ['status' => 'pending', 'payment_method' => 'kredi_kartı']);
        foreach ([$current, $next, $pending] as $order) {
            $permanent->items()->create(['subscription_id' => $order->id, 'apartment_id' => $apartment->id,
                'apartment_name' => $apartment->name, 'unit_count' => 10, 'band_label' => '1–14', 'band_min_units' => 1, 'plan' => 'paid', 'status' => $order->status,
                'started_at' => $order->started_at, 'expires_at' => $order->expires_at, 'amount' => 100, 'currency' => 'TRY']);
        }
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()
            ->assertSee('Kartla ödeme işleminiz var')->assertSee('Mevcut dönem bitişi')
            ->assertSee('Sonraki ödenmiş dönem:')->assertSee('Toplam ücretli kullanım bitişi:')
            ->assertSee($permanent->subscription_no)->assertSee(route('subscriber.subscriptions.card-result', $pending), false);
    }
}
