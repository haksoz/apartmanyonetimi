<?php

// Separate MySQL process, datadir and port. Never reads .env or connects to the app server.
require dirname(__DIR__).'/vendor/autoload.php';

use Symfony\Component\Process\Process;

$root = dirname(__DIR__);
$runId = bin2hex(random_bytes(8));
$directory = $root.'/storage/framework/testing/contracts-mysql-'.$runId;
mkdir($directory, 0700, true);
file_put_contents($directory.'/.gitignore', "*\n!.gitignore\n");
$dataDirectory = $directory.'/data';
mkdir($dataDirectory, 0700);
$binaries = 'C:/Program Files/MySQL/MySQL Server 8.0/bin';
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (! $socket) {
    throw new RuntimeException('Cannot allocate isolated test port.');
}
$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
fclose($socket);
if ($port === 3306 || $port < 1024) {
    throw new RuntimeException('Unsafe test port.');
}
$initialize = new Process([$binaries.'/mysqld.exe', '--no-defaults', '--initialize-insecure', '--basedir='.dirname($binaries), '--datadir='.$dataDirectory, '--console']);
$initialize->setTimeout(120);
$initialize->mustRun();
$server = new Process([$binaries.'/mysqld.exe', '--no-defaults', '--basedir='.dirname($binaries), '--datadir='.$dataDirectory,
    '--port='.$port, '--bind-address=127.0.0.1', '--mysqlx=0', '--skip-log-bin', '--innodb-flush-log-at-trx-commit=2', '--console']);
$server->setTimeout(null);
$server->start();
$pdo = null;
$exitCode = 1;
try {
    $deadline = microtime(true) + 45;
    while ($pdo === null) {
        if (! $server->isRunning() || microtime(true) > $deadline) {
            throw new RuntimeException('Isolated MySQL did not start: '.$server->getErrorOutput());
        }
        try {
            $pdo = new PDO('mysql:host=127.0.0.1;port='.$port.';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $e) {
            usleep(100000);
        }
    }
    $identity = $pdo->query('SELECT @@datadir AS datadir, @@port AS port, VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
    if (realpath($identity['datadir']) !== realpath($dataDirectory) || (int) $identity['port'] !== $port || ! preg_match('/^8\.0\.45(?:$|-)/', $identity['version'])) {
        throw new RuntimeException('Test server identity mismatch.');
    }
    $database = 'aidatcep_contract_test_'.$runId;
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $environment = [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '',
        'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $port, 'DB_DATABASE' => $database,
        'DB_USERNAME' => 'root', 'DB_PASSWORD' => '',
        'CONTRACT_TEST_MYSQL_DATADIR' => realpath($dataDirectory),
        'APP_CONFIG_CACHE' => $directory.'/unused-config.php', 'APP_ROUTES_CACHE' => $directory.'/unused-routes.php',
    ];
    echo 'Motor: MySQL '.$identity['version'].'; ayrı sunucu portu: '.$port.'; test veritabanı: '.$database.PHP_EOL;
    $process = new Process([
        PHP_BINARY, 'vendor/bin/phpunit', '--bootstrap', 'tests/Support/contract-test-bootstrap.php',
        '--stop-on-error', '--log-junit', $directory.'/junit.xml',
        ...isset($argv[1]) ? ['--filter', $argv[1]] : [],
        ...in_array('--debug', $argv, true) ? ['--debug'] : [],
        'tests/Feature/Admin/ContractManagementTest.php',
        'tests/Feature/Admin/ManagementProductPricingTest.php',
        'tests/Feature/Admin/FeatureAccessCatalogTest.php',
        'tests/Feature/Admin/ManagementNetPricingMigrationTest.php',
        'tests/Feature/CustomerBankTransferPermissionTest.php',
        'tests/Feature/CommercialBillingTest.php',
        'tests/Feature/ApartmentPlusPortfolioTest.php',
        'tests/Feature/ApartmentPlusConcurrencyTest.php',
        'tests/Feature/UnifiedCheckoutTest.php',
        'tests/Feature/PaytrIframeTest.php',
        'tests/Feature/MembershipDocumentFlowTest.php',
        'tests/Feature/UserInvitationTest.php',
        'tests/Feature/AidatCepAccountUserTest.php',
        'tests/Feature/ManagementOfferTest.php',
        'tests/Feature/ManagementTransferTest.php',
        'tests/Feature/ApartmentManagementHistoryTest.php',
        'tests/Feature/ApartmentResetTest.php',
        'tests/Feature/ApartmentRenewSetupCleanupTest.php',
        'tests/Feature/ApartmentCreateQuotaTest.php',
        'tests/Feature/ApartmentCreationTest.php',
        'tests/Feature/ApartmentWizardTest.php',
        'tests/Feature/SubscriberPanelTest.php',
        'tests/Feature/ContactAddressNotificationTest.php',
        'tests/Feature/DashboardSubscriptionTest.php',
        'tests/Feature/PlanReminderTest.php',
        'tests/Feature/Subscriber/SubscriptionOrderTest.php',
        'tests/Feature/Subscriber/CustomerSubscriptionExperienceTest.php',
        'tests/Feature/SubscriberDashboardPresentationTest.php',
        'tests/Feature/ApartmentQuotaRequestTest.php',
        'tests/Feature/Auth/RegistrationPackageTest.php',
        'tests/Feature/LegalDocumentVersionTest.php',
        'tests/Feature/LegalPlaceholderTest.php',
        'tests/Feature/ProductLegalPlaceholderTest.php',
        'tests/Feature/Subscription/PermanentSubscriptionTest.php',
        'tests/Feature/Subscription/PermanentSubscriptionMigrationTest.php',
        'tests/Feature/Subscription/SubscriptionIdentityTest.php',
        'tests/Feature/Admin/SubscriptionItemListTest.php',
        'tests/Feature/Admin/SubscriptionItemDetailTest.php',
        'tests/Feature/Admin/OrderManagementTest.php',
        'tests/Feature/Admin/OrderInvoicingTest.php',
        'tests/Feature/LegalConsentTest.php',
        'tests/Feature/PublishedSaleDocumentsTest.php',
    ], $root, $environment);
    $process->setTimeout(600);
    $exitCode = $process->run(function ($type, $output) use ($directory) {
        file_put_contents($directory.'/test-output.txt', $output, FILE_APPEND);
        echo $output;
    });
} finally {
    if ($pdo) {
        try {
            $pdo->exec('SHUTDOWN');
        } catch (PDOException $e) {
        }
    }
    if ($server->isRunning()) {
        $server->wait();
    }
    file_put_contents($directory.'/server-output.txt', $server->getErrorOutput());
    echo 'Ayrı test sunucusu kapatıldı; uygulama sunucusuna bağlanılmadı.'.PHP_EOL;
}
exit($exitCode);
