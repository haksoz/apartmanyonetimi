<?php
$port = (int) ($argv[1] ?? 0);
$runId = $argv[2] ?? '';
if ($port === 3306 || $port < 1024 || ! preg_match('/^[a-f0-9]{16}$/D', $runId)) {
    throw new RuntimeException('An isolated test run is required.');
}
$directory = realpath(dirname(__DIR__).'/storage/framework/testing/contracts-mysql-'.$runId.'/data');
if (! $directory) {
    throw new RuntimeException('No test data directory.');
}
$pdo = new PDO('mysql:host=127.0.0.1;port='.$port, 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = $pdo->query('SELECT @@datadir AS datadir, @@port AS port')->fetch(PDO::FETCH_ASSOC);
if (realpath($identity['datadir']) !== $directory || (int) $identity['port'] !== $port) {
    throw new RuntimeException('Wrong test server.');
}
echo json_encode($pdo->query('SELECT ID, DB, COMMAND, TIME, STATE FROM information_schema.PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC), JSON_PRETTY_PRINT).PHP_EOL;
$database = 'aidatcep_contract_test_'.$runId;
$count = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?');
$count->execute([$database]);
echo 'Test tables: '.$count->fetchColumn().PHP_EOL;
try {
    echo json_encode($pdo->query('SELECT migration FROM `'.$database.'`.migrations ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC)).PHP_EOL;
} catch (PDOException $e) {
    echo 'Migration table not yet available.'.PHP_EOL;
}
