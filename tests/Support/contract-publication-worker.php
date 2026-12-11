<?php

require __DIR__.'/contract-test-bootstrap.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kapital\ContractManagement\Models\Contract;
use Kapital\ContractManagement\Services\ContractService;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || ! preg_match('/^aidatcep_contract_test_[a-f0-9]{16}$/D', getenv('DB_DATABASE') ?: '')) {
    throw new RuntimeException('An explicit isolated contract-test database is required.');
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== getenv('DB_DATABASE') || DB::connection()->getDriverName() !== 'mysql') {
    throw new RuntimeException('Unexpected database connection.');
}
[$script, $contractId, $revision, $userId, $barrier, $role] = $argv;
$waitForRelease = function () use ($barrier) {
    $deadline = microtime(true) + 12;
    while (! file_exists($barrier.'.release')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Barrier timed out.');
        }
        usleep(10000);
    }
};
try {
    $publish = fn () => app(ContractService::class)->publish(Contract::findOrFail($contractId), (int) $revision, 'minor', (int) $userId);
    if ($role === 'first') {
        DB::transaction(function () use ($contractId, $barrier, $waitForRelease, $publish) {
            Contract::query()->lockForUpdate()->findOrFail($contractId);
            file_put_contents($barrier.'.locked', '1');
            $waitForRelease();
            $publish();
        });
    } else {
        file_put_contents($barrier.'.started', '1');
        $publish();
    }
    echo 'published';
} catch (ValidationException $e) {
    if (! array_key_exists('revision', $e->errors())) {
        throw $e;
    }
    echo 'stale';
}
