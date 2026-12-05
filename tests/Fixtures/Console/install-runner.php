<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Events\EventServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Studeo\Content\ContentServiceProvider;
use Studeo\Content\Support\InstalledPackages;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;

$packageRoot = dirname(__DIR__, 3);
require $packageRoot.'/vendor/autoload.php';

$args = array_slice($_SERVER['argv'] ?? [], 1);

if (count($args) < 2) {
    fwrite(STDERR, "Usage: install-runner.php <targetBaseDir> <installedPackagesCsv> [artisan args...]\n");
    exit(2);
}

$targetBaseDir = $args[0];
$installedCsv = $args[1];
$artisanArgs = array_values(array_map(strval(...), array_slice($args, 2)));

$app = new Application($targetBaseDir);
$app->instance('config', new Repository([]));
Container::setInstance($app);
Facade::setFacadeApplication($app);
$app->register(FilesystemServiceProvider::class);
$app->register(EventServiceProvider::class);

if ($installedCsv !== 'default') {
    $packages = $installedCsv === 'none'
        ? []
        : array_values(array_filter(explode(',', $installedCsv), static fn (string $value): bool => $value !== ''));
    $app->instance(InstalledPackages::class, new InstalledPackages($packages));
}

$app->register(ContentServiceProvider::class);
$app->boot();

/** @var Dispatcher $events */
$events = $app->make('events');
$console = new ConsoleApplication($app, $events, $app->version());
$exitCode = $console->run(
    new ArgvInput(['artisan', 'content:install', ...$artisanArgs]),
    new ConsoleOutput,
);

exit($exitCode);
