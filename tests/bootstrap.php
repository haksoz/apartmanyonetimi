<?php

// Never let a cached development configuration redirect tests to the application DB.
$cachePrefix = sys_get_temp_dir().'/aidatcep-testing-cache-'.bin2hex(random_bytes(12));
foreach (['APP_CONFIG_CACHE' => '-config.php', 'APP_ROUTES_CACHE' => '-routes.php'] as $key => $suffix) {
    putenv($key.'='.$cachePrefix.$suffix);
    $_ENV[$key] = $_SERVER[$key] = $cachePrefix.$suffix;
}
$driver = getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? '');
$database = getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? '');
if (! (($driver === 'sqlite' && $database === ':memory:')
    || ($driver === 'mysql' && preg_match('/^aidatcep_[a-z0-9]+_test_[a-z0-9_]+$/D', $database)))) {
    throw new RuntimeException('Tests require in-memory SQLite or an explicitly named isolated aidatcep_*_test_* MySQL database. Application databases are forbidden.');
}
require dirname(__DIR__).'/vendor/autoload.php';
