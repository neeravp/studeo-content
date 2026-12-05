<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

$packageRoot = dirname(__DIR__, 3);
require $packageRoot.'/vendor/autoload.php';

$args = array_slice($_SERVER['argv'] ?? [], 1);

if ($args === []) {
    fwrite(STDERR, "Usage: verify-published.php <targetBaseDir>\n");
    exit(2);
}

$targetBaseDir = $args[0];
$configPath = $targetBaseDir.'/config/content.php';

if (! is_file($configPath)) {
    fwrite(STDERR, "Published config missing at {$configPath}\n");
    exit(1);
}

/** @var mixed $config */
$config = require $configPath;

/** @var array<string, mixed> $expectedConfig */
$expectedConfig = require $packageRoot.'/config/content.php';

if ($config !== $expectedConfig) {
    fwrite(STDERR, "Published config does not match package defaults.\n");
    exit(1);
}

$migrationFiles = glob($targetBaseDir.'/database/migrations/*.php') ?: [];
sort($migrationFiles, SORT_STRING);

if (count($migrationFiles) !== 10) {
    fwrite(STDERR, 'Expected 10 published migrations, found '.count($migrationFiles)."\n");
    exit(1);
}

foreach ($migrationFiles as $migrationFile) {
    /** @var mixed $migration */
    $migration = require $migrationFile;

    if (! $migration instanceof Migration) {
        fwrite(STDERR, "Published migration {$migrationFile} did not return a Migration instance.\n");
        exit(1);
    }
}

echo "OK\n";
exit(0);
