<?php

declare(strict_types=1);

use Studeo\Content\Tests\Support\PackageInspector;
use Symfony\Component\Process\Process;

function createContentInspectorFixtureDir(): string
{
    $tempDir = sys_get_temp_dir().'/content_pkg_inspector_'.bin2hex(random_bytes(8));
    mkdir($tempDir, 0777, true);
    mkdir($tempDir.'/Support', 0777, true);
    mkdir($tempDir.'/vendor/acme', 0777, true);
    mkdir($tempDir.'/.pest', 0777, true);
    mkdir($tempDir.'/.ai', 0777, true);
    mkdir($tempDir.'/dev/agent', 0777, true);

    file_put_contents($tempDir.'/composer.json', '{}');
    file_put_contents($tempDir.'/Support/Keys.php', '<?php');
    file_put_contents($tempDir.'/vendor/acme/Autoload.php', '<?php');
    file_put_contents($tempDir.'/composer.lock', '{}');
    file_put_contents($tempDir.'/.DS_Store', '');
    file_put_contents($tempDir.'/.pest/cache.txt', '');
    file_put_contents($tempDir.'/.ai/CHARTER.md', '');
    file_put_contents($tempDir.'/dev/agent/plan.md', '');
    file_put_contents($tempDir.'/AGENTS.md', '');
    file_put_contents($tempDir.'/.gaterc.json', '{}');

    return $tempDir;
}

function removeContentInspectorFixtureDir(string $directory): void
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

it('scans package files returning sorted relative paths and skipping generated and private entries', function (): void {
    $directory = createContentInspectorFixtureDir();

    try {
        expect(PackageInspector::scanFiles($directory))->toBe([
            'Support/Keys.php',
            'composer.json',
        ]);
    } finally {
        removeContentInspectorFixtureDir($directory);
    }
});

it('falls back to scanning files when trackedFiles runs outside a git repository', function (): void {
    $directory = createContentInspectorFixtureDir();

    try {
        expect(PackageInspector::trackedFiles($directory))->toBe([
            'Support/Keys.php',
            'composer.json',
        ]);
    } finally {
        removeContentInspectorFixtureDir($directory);
    }
});

it('falls back to scanning files in a git repository with zero tracked files and uses git ls-files once files are staged', function (): void {
    $gitDirectory = createContentInspectorFixtureDir();

    try {
        $init = new Process(['git', 'init'], $gitDirectory);
        $init->setInput('');
        $init->mustRun();

        expect(PackageInspector::trackedFiles($gitDirectory))->toBe([
            'Support/Keys.php',
            'composer.json',
        ]);

        $add = new Process(['git', 'add', '--', 'composer.json'], $gitDirectory);
        $add->setInput('');
        $add->mustRun();

        expect(PackageInspector::trackedFiles($gitDirectory))->toBe([
            'composer.json',
        ]);
    } finally {
        removeContentInspectorFixtureDir($gitDirectory);
    }
});
