<?php

require __DIR__.'/contract-test-bootstrap.php';
if (getenv('DB_CONNECTION') !== 'mysql') {
    throw new RuntimeException('This worker requires the isolated MySQL test server.');
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$script, $userId, $barrier, $mode, $choice] = $argv;
touch($barrier.'.ready.'.getmypid());
$deadline = microtime(true) + 30;
while (! file_exists($barrier)) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Worker barrier timed out.');
    }
    usleep(20000);
}
try {
    $user = \App\Models\User::findOrFail($userId);
    if ($mode === 'choose') {
        app(\App\Support\ManagementCapacity::class)->choose($user, (int) $choice);
    } else {
        \Illuminate\Support\Facades\DB::transaction(function () use ($user) {
            $user = \App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            app(\App\Support\SubscriptionCheckout::class)->openMultiApartmentPending($user, 'monthly', 'havale', $user->billingProfiles()->firstOrFail());
        });
    }
    echo 'accepted';
} catch (\Illuminate\Validation\ValidationException $e) {
    echo 'rejected';
}
