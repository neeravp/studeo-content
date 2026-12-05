<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\FileViewFinder;
use SplFileInfo;
use Studeo\Content\Content;
use Studeo\Content\ContentServiceProvider;
use Studeo\Content\Support\Tables;
use Studeo\Content\Tests\Support\DocsInspector;

it('merges default configuration values per D-C05', function (): void {
    expect(config('content.table_prefix'))->toBe('content_')
        ->and(array_keys((array) config('content.tables')))->toBe(Tables::KEYS)
        ->and(config('content.tables'))->toBe([
            'documents' => 'documents',
            'sections' => 'sections',
            'articles' => 'articles',
            'blocks' => 'blocks',
            'text_blocks' => 'text_blocks',
            'list_blocks' => 'list_blocks',
            'list_items' => 'list_items',
            'image_blocks' => 'image_blocks',
            'cta_blocks' => 'cta_blocks',
            'embed_blocks' => 'embed_blocks',
        ])
        ->and(config('content.cache'))->toBe([
            'enabled' => true,
            'store' => null,
            'prefix' => 'studeo_content:',
            'ttl' => 3600,
        ])
        ->and(config('content.media'))->toBe([
            'default_preset' => 'image',
            'uploads_enabled' => true,
        ])
        ->and(config('content.lists'))->toBe([
            'max_depth' => 5,
        ])
        ->and(config('content.embeds'))->toBe([
            'enabled' => false,
        ])
        ->and(config('content.routes'))->toBe([
            'enabled' => false,
            'prefix' => 'api/content',
            'middleware' => ['api'],
        ]);
});

it('exposes publish tags while keeping core headless with zero views or routes', function (): void {
    $configPublishes = ServiceProvider::pathsToPublish(ContentServiceProvider::class, 'content-config');
    $migrationPublishes = ServiceProvider::pathsToPublish(ContentServiceProvider::class, 'content-migrations');

    $contentRoutes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();
        $uri = $route->uri();

        if (str_starts_with($name, 'content.') || str_contains($uri, 'content')) {
            $contentRoutes[] = "{$name}:{$uri}";
        }
    }

    $finder = View::getFinder();
    $hints = $finder instanceof FileViewFinder ? $finder->getHints() : [];

    expect($configPublishes)->toHaveCount(1)
        ->and(array_key_first($configPublishes))->toEndWith('/config/content.php')
        ->and($migrationPublishes)->toHaveCount(1)
        ->and(array_key_first($migrationPublishes))->toEndWith('/database/migrations')
        ->and(DocsInspector::registeredPublishTags())->toBe(['content-config', 'content-migrations'])
        ->and($hints)->not->toHaveKey('content')
        ->and($contentRoutes)->toBe([]);
});

it('honors Content::ignoreRoutes() before boot and rejects non-boolean routes.enabled config', function (): void {
    Content::flushState();
    config()->set('content.routes.enabled', true);

    Content::ignoreRoutes();
    (new ContentServiceProvider(app()))->boot();

    expect(Content::routesAreIgnored())->toBeTrue()
        ->and(app('router')->getRoutes()->getRoutes())->toBeEmpty()
        ->and(fn () => Content::ignoreRoutes())->toThrow(LogicException::class);

    Content::flushState();
    config()->set('content.routes.enabled', 'yes');

    expect(fn () => (new ContentServiceProvider(app()))->boot())
        ->toThrow(InvalidArgumentException::class, 'content.routes.enabled');
});

it('publishes content-migrations with canonical filenames that deduplicate against package migrations', function (): void {
    $packageMigrations = dirname(__DIR__, 2).'/database/migrations';
    $workspace = sys_get_temp_dir().'/content-publish-test-'.uniqid('', true);
    $originalBasePath = app()->basePath();
    $previousPublishes = ServiceProvider::$publishes;
    $previousPublishGroups = ServiceProvider::$publishGroups;

    File::deleteDirectory($workspace);
    File::makeDirectory("{$workspace}/database/migrations", 0755, true);

    try {
        app()->setBasePath($workspace);
        Content::flushState();
        ServiceProvider::$publishes = [];
        ServiceProvider::$publishGroups = [];
        (new ContentServiceProvider(app()))->boot();

        expect(Artisan::call('vendor:publish', ['--tag' => 'content-migrations']))->toBe(0);

        $publishedNames = array_map(
            static fn (SplFileInfo $file): string => $file->getFilename(),
            File::files("{$workspace}/database/migrations"),
        );
        $packageNames = array_map(
            static fn (SplFileInfo $file): string => $file->getFilename(),
            File::files($packageMigrations),
        );
        sort($publishedNames);
        sort($packageNames);

        expect($publishedNames)->toBe($packageNames);

        $migrator = app('migrator');
        $allFiles = $migrator->getMigrationFiles([
            ...$migrator->paths(),
            "{$workspace}/database/migrations",
        ]);
        $contentFiles = array_filter(
            $allFiles,
            static fn (string $key): bool => str_contains($key, '_create_content_'),
            ARRAY_FILTER_USE_KEY,
        );

        expect($contentFiles)->toHaveCount(10);

        foreach ($contentFiles as $file) {
            expect($file)->toStartWith("{$workspace}/database/migrations/");
        }

        expect(Artisan::call('vendor:publish', ['--tag' => 'content-migrations', '--force' => true]))->toBe(0);
        expect(File::files("{$workspace}/database/migrations"))->toHaveCount(10);
    } finally {
        Content::flushState();
        ServiceProvider::$publishes = $previousPublishes;
        ServiceProvider::$publishGroups = $previousPublishGroups;
        app()->setBasePath($originalBasePath);
        File::deleteDirectory($workspace);
    }
});
