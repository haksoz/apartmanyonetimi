<?php

namespace Tests\Feature\Admin;

use App\Models\LegalAcceptance;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Support\LegalConsent;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Kapital\ContractManagement\Models\Contract;
use Tests\TestCase;

class ContractManagementMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // DDL implicitly commits on MySQL. Do not wrap this test in a transaction,
        // or invoke unrelated legacy migration down() methods during teardown.
        if (! Schema::hasTable('contracts')) {
            $this->artisan('migrate:fresh')->assertExitCode(0);
        }
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_management_migration_preserves_legacy_publications_and_can_be_rolled_back(): void
    {
        $migration = require database_path('migrations/2026_12_11_120000_create_contract_management_tables.php');
        $migration->down();
        $old = LegalDocumentVersion::publish(LegalConsent::MEMBERSHIP, '1', 'ESKI', 'ESKI-METIN');
        $latest = LegalDocumentVersion::publish(LegalConsent::MEMBERSHIP, '2', 'SON', 'SON-METIN');
        $user = User::factory()->create();
        app(LegalConsent::class)->recordMembership($user, Request::create('/'));
        $migration->up();
        $contract = Contract::where('document_key', LegalConsent::MEMBERSHIP)->firstOrFail();
        $this->assertSame('SON-METIN', $contract->body);
        $this->assertSame(2, $contract->versions()->count());
        $this->assertSame($latest->id, LegalAcceptance::sole()->legal_document_version_id);
        $migration->down();
        $this->assertSame('ESKI-METIN', $old->fresh()->body);
        $this->assertSame($latest->id, LegalAcceptance::sole()->legal_document_version_id);
        $migration->up();
    }
}
