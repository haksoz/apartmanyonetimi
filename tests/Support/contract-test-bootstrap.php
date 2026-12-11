<?php

require dirname(__DIR__).'/bootstrap.php';
$driver = getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? '');
$database = getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? '');
if (! (($driver === 'sqlite' && $database === ':memory:')
    || ($driver === 'mysql' && preg_match('/^aidatcep_contract_test_[a-f0-9]{16}$/D', $database)))) {
    throw new RuntimeException('Only in-memory SQLite or an isolated contract-test MySQL database may run these tests.');
}
if ($driver === 'mysql') {
    $port = (int) getenv('DB_PORT');
    $dataDirectory = realpath(getenv('CONTRACT_TEST_MYSQL_DATADIR') ?: '');
    $testRoot = realpath(dirname(__DIR__, 2).'/storage/framework/testing');
    if ($port === 3306 || $port < 1024 || ! $dataDirectory || ! $testRoot
        || ! str_starts_with($dataDirectory, $testRoot.DIRECTORY_SEPARATOR.'contracts-mysql-')
        || getenv('DB_HOST') !== '127.0.0.1') {
        throw new RuntimeException('Contract MySQL tests require an isolated local server and data directory.');
    }
    $pdo = new PDO('mysql:host=127.0.0.1;port='.$port.';dbname='.$database, getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $identity = $pdo->query('SELECT @@datadir AS datadir, @@port AS port')->fetch(PDO::FETCH_ASSOC);
    if (realpath($identity['datadir']) !== $dataDirectory || (int) $identity['port'] !== $port) {
        throw new RuntimeException('Contract MySQL server identity mismatch.');
    }
    unset($pdo);
}
