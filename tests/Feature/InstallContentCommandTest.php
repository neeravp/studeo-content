<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Testing\PendingCommand;
use Studeo\Content\Console\InstallContentCommand;
use Studeo\Content\Support\InstalledPackages;
use Studeo\Content\Tests\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

function createCycle7InstallTargetDir(): string
{
    $directory = sys_get_temp_dir().'/content_install_test_'.bin2hex(random_bytes(8));
    mkdir($directory, 0777, true);

    return $directory;
}

function removeCycle7InstallTargetDir(string $directory): void
{
    if (! is_dir($directory)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($directory);
}

/**
 * @return list<string>
 */
function listCycle7RelativeFiles(string $directory): array
{
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
    );

    foreach ($iterator as $item) {
        if ($item->isFile()) {
            $files[] = ltrim(str_replace($directory, '', $item->getPathname()), '/');
        }
    }

    sort($files, SORT_STRING);

    return $files;
}

/**
 * @param  list<string>  $artisanArgs
 */
function runCycle7InstallProcess(string $targetDir, array $artisanArgs, string $installedCsv = 'default'): Process
{
    $root = dirname(__DIR__, 2);
    $process = new Process(
        [PHP_BINARY, "{$root}/tests/Fixtures/Console/install-runner.php", $targetDir, $installedCsv, ...$artisanArgs],
        $root,
    );
    $process->setInput('');
    $process->run();

    return $process;
}

it('installs, loads in a fresh process, passes Pint, contains zero placeholders, and stays idempotent across all frontend modes', function (string $frontend, string $expectedOutputSnippet): void {
    $root = dirname(__DIR__, 2);
    $targetDir = createCycle7InstallTargetDir();

    try {
        $process = runCycle7InstallProcess($targetDir, ["--frontend={$frontend}"], 'none');

        expect($process->getExitCode())->toBe(0)
            ->and($process->getOutput())->toContain($expectedOutputSnippet);

        $expectedMigrations = array_map(
            static fn (string $path): string => 'database/migrations/'.basename($path),
            glob("{$root}/database/migrations/*.php") ?: [],
        );
        sort($expectedMigrations, SORT_STRING);
        $expectedFiles = ['config/content.php', ...$expectedMigrations];
        sort($expectedFiles, SORT_STRING);

        expect(listCycle7RelativeFiles($targetDir))->toBe($expectedFiles);

        // Fresh-process load & shape verification.
        $verify = new Process([PHP_BINARY, "{$root}/tests/Fixtures/Console/verify-published.php", $targetDir], $root);
        $verify->setInput('');
        $verify->run();

        expect($verify->getExitCode())->toBe(0)
            ->and(trim($verify->getOutput()))->toBe('OK');

        // Style-clean on first run.
        $pint = new Process([PHP_BINARY, "{$root}/vendor/bin/pint", '--test', $targetDir], $root);
        $pint->setInput('');
        $pint->run();

        expect($pint->getExitCode())->toBe(0);

        // Scan test for placeholder or private leakage.
        foreach (listCycle7RelativeFiles($targetDir) as $relativePath) {
            $contents = (string) file_get_contents("{$targetDir}/{$relativePath}");
            foreach (['TODO', 'FIXME', 'placeholder', '{{', '.ai/', 'dev/', 'AGENTS.md', '/Users/'] as $forbidden) {
                expect($contents)->not->toContain($forbidden);
            }
        }

        // Idempotency: custom edit in config/content.php survives second run without --force and creates zero duplicate migrations.
        $configPath = "{$targetDir}/config/content.php";
        $customized = str_replace("'table_prefix' => 'content_',", "'table_prefix' => 'custom_',", (string) file_get_contents($configPath));
        file_put_contents($configPath, $customized);

        $secondRun = runCycle7InstallProcess($targetDir, ["--frontend={$frontend}"], 'none');

        expect($secondRun->getExitCode())->toBe(0)
            ->and($secondRun->getOutput())->toContain('0 published, 10 skipped')
            ->and((string) file_get_contents($configPath))->toBe($customized)
            ->and(listCycle7RelativeFiles($targetDir))->toBe($expectedFiles);

        // With --force, config/content.php is overwritten while migrations still never duplicate.
        $forcedRun = runCycle7InstallProcess($targetDir, ["--frontend={$frontend}", '--force'], 'none');

        expect($forcedRun->getExitCode())->toBe(0)
            ->and((string) file_get_contents($configPath))->toBe((string) file_get_contents("{$root}/config/content.php"))
            ->and(listCycle7RelativeFiles($targetDir))->toBe($expectedFiles);
    } finally {
        removeCycle7InstallTargetDir($targetDir);
    }
})->with([
    'livewire' => ['livewire', 'studeo/content-livewire'],
    'inertia' => ['inertia', 'studeo/content-inertia-vue'],
    'none' => ['none', 'content.routes.enabled'],
]);

it('fails cleanly with closed stdin when --frontend is omitted without waiting or writing files', function (): void {
    $targetDir = createCycle7InstallTargetDir();

    try {
        $process = runCycle7InstallProcess($targetDir, [], 'none');
        $combined = $process->getOutput().$process->getErrorOutput();

        expect($process->getExitCode())->toBe(1)
            ->and($combined)->toContain('--frontend')
            ->and($combined)->toContain('php artisan content:install --frontend=livewire')
            ->and(listCycle7RelativeFiles($targetDir))->toBe([]);
    } finally {
        removeCycle7InstallTargetDir($targetDir);
    }
});

it('rejects unknown --frontend options without writing files', function (): void {
    $targetDir = createCycle7InstallTargetDir();

    try {
        $process = runCycle7InstallProcess($targetDir, ['--frontend=react'], 'none');
        $combined = $process->getOutput().$process->getErrorOutput();

        expect($process->getExitCode())->toBe(1)
            ->and($combined)->toContain('react')
            ->and($combined)->toContain('livewire')
            ->and($combined)->toContain('inertia')
            ->and($combined)->toContain('none')
            ->and(listCycle7RelativeFiles($targetDir))->toBe([]);
    } finally {
        removeCycle7InstallTargetDir($targetDir);
    }
});

it('prompts interactively when terminal input is available and reports installed companion packages accurately', function (): void {
    /** @var TestCase $this */
    $targetDir = createCycle7InstallTargetDir();
    $originalConfigPath = app()->configPath();
    $originalDatabasePath = app()->databasePath();

    try {
        mkdir("{$targetDir}/config", 0777, true);
        mkdir("{$targetDir}/database/migrations", 0777, true);
        app()->useConfigPath("{$targetDir}/config");
        app()->useDatabasePath("{$targetDir}/database");
        app()->instance(InstalledPackages::class, new InstalledPackages(['studeo/content-livewire']));

        $command = app(InstallContentCommand::class);
        $command->setLaravel(app());
        $tester = new CommandTester($command);
        $tester->setInputs(['livewire']);
        $exitCode = $tester->execute([], ['interactive' => true]);
        $display = $tester->getDisplay();

        expect($exitCode)->toBe(0)
            ->and($display)->toContain('studeo/content-livewire')
            ->and($display)->toContain('content-livewire:install')
            ->and($display)->not->toContain('composer require studeo/content-livewire')
            ->and(is_file("{$targetDir}/config/content.php"))->toBeTrue();

        app()->instance(InstalledPackages::class, new InstalledPackages([]));
        $kernel = app(Kernel::class);
        $commands = $kernel->all();

        expect($commands)->toHaveKey('content:install');

        $pending = $this->artisan('content:install', ['--frontend' => 'inertia']);
        assert($pending instanceof PendingCommand);
        $pending
            ->expectsOutputToContain('composer require studeo/content-inertia-vue')
            ->expectsOutputToContain('content-inertia-vue:install')
            ->assertSuccessful();
    } finally {
        app()->useConfigPath($originalConfigPath);
        app()->useDatabasePath($originalDatabasePath);
        removeCycle7InstallTargetDir($targetDir);
    }
});
