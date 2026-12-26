<?php

namespace Tests\Feature\Subscription;

use App\Models\OrderInvoice;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PermanentSubscriptionMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // MySQL DDL commits implicitly. This migration test must not use RefreshDatabase transactions.
        $this->artisan('migrate:fresh')->assertExitCode(0);
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_backfill_and_rollback_preserve_orders_periods_and_frozen_invoice_content(): void
    {
        $migration = require database_path('migrations/2026_12_14_180000_unify_permanent_subscriptions.php');
        $migration->down();
        $user = User::factory()->create();
        $buildingRecord = Subscription::create(['subscription_no' => 'ABN-26-123456']);
        $orders = collect();
        foreach (['active', 'cancelled', 'pending'] as $status) {
            $order = UserSubscription::factory()->create(['user_id' => $user->id, 'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT,
                'status' => $status, 'notes' => 'HISTORY-UNCHANGED']);
            $order->items()->create(['apartment_name' => 'Çoklu Apartman Yönetimi', 'unit_count' => 0, 'band_min_units' => 0, 'band_label' => 'HISTORY',
                'amount' => 500, 'plan' => 'paid', 'status' => $status, 'started_at' => now()->subDay(), 'expires_at' => now()->addMonth(), 'currency' => 'TRY']);
            $orders->push($order);
        }
        $orders->last()->delete();
        $invoice = OrderInvoice::create(['user_subscription_id' => $orders->first()->id, 'created_by' => $user->id,
            'snapshot' => ['lines' => [['description' => 'ESKI-SAKLANMIS-ACIKLAMA', 'net_amount' => 100, 'tax_rate' => 20, 'amount' => 120]]]]);
        $frozen = $invoice->fresh()->getRawOriginal('snapshot');
        $original = $orders->mapWithKeys(fn ($order) => [$order->id => UserSubscription::withTrashed()->findOrFail($order->id)->getAttributes()]);
        $migration->up();
        $record = Subscription::where('product_code', UserSubscription::PRODUCT_MULTI_APARTMENT)->sole();
        $this->assertSame($user->id, $record->user_id);
        $this->assertSame('ABN-26-123456', $buildingRecord->fresh()->subscription_no);
        foreach ($orders as $old) {
            $order = UserSubscription::withTrashed()->findOrFail($old->id);
            $this->assertSame($record->id, $order->subscription_id);
            $this->assertSame($record->id, $order->items()->sole()->apartment_subscription_id);
            $this->assertSame(collect($original[$old->id])->except('subscription_id')->all(), collect($order->getAttributes())->except('subscription_id')->all());
        }
        $this->assertSame($frozen, $invoice->fresh()->getRawOriginal('snapshot'));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('subscriptions', 'user_id'));
        $this->assertSame(3, UserSubscription::withTrashed()->count());
        $this->assertSame($frozen, $invoice->fresh()->getRawOriginal('snapshot'));
        $migration->up();
        $this->assertSame(1, Subscription::where('product_code', UserSubscription::PRODUCT_MULTI_APARTMENT)->count());
    }

    public function test_simultaneous_checkout_and_free_apartment_selection_are_serialized_on_mysql(): void
    {
        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Real concurrent row locking is verified on isolated MySQL 8.0.45.');
        }
        $user = User::factory()->withMembershipDocuments()->withBankTransfer()->create();
        $this->billingSelection($user);
        $this->assertSame(['accepted', 'rejected'], $this->race($user, 'checkout', [0, 0]));
        $this->assertSame(1, Subscription::where('user_id', $user->id)->count());
        $this->assertSame(1, UserSubscription::where('user_id', $user->id)->count());
        UserSubscription::where('user_id', $user->id)->update(['status' => 'active', 'is_active' => true,
            'started_at' => now()->subMonths(2), 'expires_at' => now()->subMonth()]);
        $ids = [];
        foreach (range(1, 2) as $index) {
            $building = \App\Models\Apartment::factory()->forUser($user)->create();
            $building->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
            $ids[] = $building->id;
        }
        $this->assertSame(['accepted', 'rejected'], $this->race($user, 'choose', $ids));
        $this->assertContains($user->fresh()->free_management_apartment_id, $ids);
    }

    private function race(User $user, string $mode, array $choices): array
    {
        $barrier = storage_path('framework/testing/subscription-race-'.bin2hex(random_bytes(8)));
        $processes = [];
        try {
            foreach ($choices as $choice) {
                $process = new \Symfony\Component\Process\Process([PHP_BINARY, base_path('tests/Support/permanent-subscription-worker.php'),
                    (string) $user->id, $barrier, $mode, (string) $choice], base_path());
                $process->setTimeout(40);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 30;
            while (count(glob($barrier.'.ready.*')) < 2) {
                if (microtime(true) > $deadline || collect($processes)->contains(fn ($p) => ! $p->isRunning())) {
                    $this->fail('Concurrent worker startup failed: '.collect($processes)->map(fn ($p) => $p->getErrorOutput())->join(' '));
                }
                usleep(20000);
            }
            touch($barrier);
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $results[] = trim($process->getOutput());
            }
            sort($results);
            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) $process->stop();
            }
            foreach (glob($barrier.'*') as $file) unlink($file);
        }
    }
}
