<?php

namespace Tests\Feature\Admin;

use App\Models\LegalDocumentVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Kapital\ContractManagement\Models\Contract;
use Kapital\ContractManagement\Models\ContractVersion;
use Kapital\ContractManagement\Services\ContractService;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ContractPublicationConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'mysql'
            || ! preg_match('/^aidatcep_contract_test_[a-f0-9]{16}$/D', getenv('DB_DATABASE') ?: '')) {
            $this->markTestSkipped('Only the dedicated MySQL contract-test runner may run this test.');
        }
        parent::setUp();
        $this->assertSame(getenv('DB_DATABASE'), DB::connection()->getDatabaseName());
        $this->assertStringStartsWith('8.0.45', DB::selectOne('SELECT VERSION() AS version')->version);
        if (! Schema::hasTable('contracts')) {
            $this->artisan('migrate:fresh')->assertExitCode(0);
        }
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
        });
    }

    public function test_simultaneous_publications_produce_one_version_and_reject_the_stale_revision(): void
    {
        $admin = User::factory()->admin()->create();
        $contract = Contract::where('document_key', 'membership')->firstOrFail();
        app(ContractService::class)->saveDraft($contract, ['title' => 'Üyelik', 'body' => 'TEK-YAYIN', 'revision' => 0]);
        $contract->refresh();
        $barrier = sys_get_temp_dir().'/aidatcep-contract-'.bin2hex(random_bytes(12));
        $processes = [];
        try {
            foreach (['first' => '.locked', 'second' => '.started'] as $role => $marker) {
                $process = new Process([
                    PHP_BINARY, base_path('tests/Support/contract-publication-worker.php'),
                    (string) $contract->id, (string) $contract->revision, (string) $admin->id, $barrier, $role,
                ], base_path());
                $process->setTimeout(20);
                $process->start();
                $processes[] = $process;
                $deadline = microtime(true) + 10;
                while (! file_exists($barrier.$marker)) {
                    $this->assertTrue($process->isRunning(), $process->getErrorOutput());
                    $this->assertLessThan($deadline, microtime(true), 'Worker did not reach the barrier.');
                    usleep(10000);
                }
            }
            usleep(200000);
            $this->assertTrue($processes[1]->isRunning(), 'Second publication should wait on the contract row lock.');
            $this->assertSame('', $processes[1]->getOutput());
            file_put_contents($barrier.'.release', '1');
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            }
            $this->assertSame('published', $processes[0]->getOutput());
            $this->assertSame('stale', $processes[1]->getOutput());
            $this->assertSame(1, LegalDocumentVersion::count());
            $this->assertSame(1, ContractVersion::count());
            $this->assertSame(2, $contract->fresh()->revision);
        } finally {
            file_put_contents($barrier.'.release', '1');
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            foreach (['.locked', '.started', '.release'] as $suffix) {
                if (file_exists($barrier.$suffix)) {
                    unlink($barrier.$suffix);
                }
            }
        }
    }
}
