<?php

declare(strict_types=1);

namespace Studeo\Content\Console;

use Illuminate\Filesystem\Filesystem;
use SplFileInfo;

final class ContentAssetPublisher
{
    public function __construct(
        private readonly Filesystem $files,
    ) {}

    public function publishConfig(string $targetPath, bool $force): bool
    {
        if ($this->shouldSkipConfig($targetPath, $force)) {
            return false;
        }

        $this->files->ensureDirectoryExists(dirname($targetPath));
        $this->files->copy($this->packageConfigPath(), $targetPath);

        return true;
    }

    /**
     * @return array{published: list<string>, skipped: list<string>}
     */
    public function publishMigrations(string $targetDirectory): array
    {
        $existingSuffixes = $this->existingMigrationSuffixes($targetDirectory);
        $this->files->ensureDirectoryExists($targetDirectory);

        $published = [];
        $skipped = [];

        foreach ($this->packageMigrationFiles() as $sourceFile) {
            $this->publishMigrationFile($sourceFile, $targetDirectory, $existingSuffixes, $published, $skipped);
        }

        return ['published' => $published, 'skipped' => $skipped];
    }

    private function shouldSkipConfig(string $targetPath, bool $force): bool
    {
        return $this->files->exists($targetPath) && ! $force;
    }

    private function packageConfigPath(): string
    {
        return dirname(__DIR__).'/config/content.php';
    }

    /**
     * @return list<SplFileInfo>
     */
    private function packageMigrationFiles(): array
    {
        $files = $this->files->files(dirname(__DIR__).'/database/migrations');

        usort(
            $files,
            static fn (SplFileInfo $a, SplFileInfo $b): int => strcmp($a->getFilename(), $b->getFilename()),
        );

        return $files;
    }

    /**
     * @return array<string, bool>
     */
    private function existingMigrationSuffixes(string $targetDirectory): array
    {
        if (! $this->files->isDirectory($targetDirectory)) {
            return [];
        }

        $suffixes = [];

        foreach ($this->files->files($targetDirectory) as $file) {
            $suffixes[$this->migrationSuffix($file->getFilename())] = true;
        }

        return $suffixes;
    }

    /**
     * @param  array<string, bool>  $existingSuffixes
     * @param  list<string>  $published
     * @param  list<string>  $skipped
     */
    private function publishMigrationFile(
        SplFileInfo $sourceFile,
        string $targetDirectory,
        array $existingSuffixes,
        array &$published,
        array &$skipped,
    ): void {
        $filename = $sourceFile->getFilename();
        $targetPath = $targetDirectory.'/'.$filename;
        $suffix = $this->migrationSuffix($filename);

        if ($this->migrationAlreadyExists($targetPath, $suffix, $existingSuffixes)) {
            $skipped[] = $filename;

            return;
        }

        $this->files->copy($sourceFile->getPathname(), $targetPath);
        $published[] = $filename;
    }

    /**
     * @param  array<string, bool>  $existingSuffixes
     */
    private function migrationAlreadyExists(string $targetPath, string $suffix, array $existingSuffixes): bool
    {
        return $this->files->exists($targetPath) || isset($existingSuffixes[$suffix]);
    }

    private function migrationSuffix(string $filename): string
    {
        return preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $filename) ?? $filename;
    }
}
