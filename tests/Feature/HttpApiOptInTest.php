<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Studeo\Content\Content;
use Studeo\Content\ContentServiceProvider;
use Studeo\Content\Tests\Fixtures\Http\HeaderMiddleware;
use Studeo\Content\Tests\TestCase;

it('registers zero HTTP routes by default when content.routes.enabled is false', function (): void {
    $contentRoutes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();

        if (str_starts_with($name, 'content.')) {
            $contentRoutes[] = $name;
        }
    }

    expect(config('content.routes.enabled'))->toBeFalse()
        ->and($contentRoutes)->toBe([]);
});

it('suppresses route registration when Content::ignoreRoutes() is called even with routes enabled', function (): void {
    Content::flushState();
    config()->set('content.routes.enabled', true);
    Content::ignoreRoutes();

    (new ContentServiceProvider(app()))->boot();

    $contentRoutes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();

        if (str_starts_with($name, 'content.')) {
            $contentRoutes[] = $name;
        }
    }

    expect($contentRoutes)->toBe([]);
});

it('registers all 27 named HTTP JSON routes under custom prefix and middleware when opted in', function (): void {
    /** @var TestCase $this */
    Content::flushState();

    config()->set('content.routes.enabled', true);
    config()->set('content.routes.prefix', 'cms/v2/content');
    config()->set('content.routes.middleware', ['api', HeaderMiddleware::class]);

    (new ContentServiceProvider(app()))->boot();

    $namedRoutes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();

        if (str_starts_with($name, 'content.')) {
            $namedRoutes[$name] = $route->uri();
        }
    }

    $expectedNames = [
        'content.documents.published',
        'content.documents.show',
        'content.documents.draft',
        'content.documents.store',
        'content.documents.destroy',
        'content.documents.draft.start',
        'content.documents.draft.promote',
        'content.documents.draft.discard',
        'content.documents.blueprint-sync',
        'content.sections.store',
        'content.sections.update',
        'content.sections.reorder',
        'content.sections.destroy',
        'content.articles.store',
        'content.articles.stamp',
        'content.articles.update',
        'content.articles.reorder',
        'content.articles.destroy',
        'content.blocks.store',
        'content.blocks.update',
        'content.blocks.reorder',
        'content.blocks.destroy',
        'content.list-items.store',
        'content.list-items.update',
        'content.list-items.reorder',
        'content.list-items.destroy',
        'content.media.store',
    ];

    expect(array_keys($namedRoutes))->toEqualCanonicalizing($expectedNames)
        ->and($namedRoutes)->toHaveCount(27);

    foreach ($namedRoutes as $uri) {
        expect($uri)->toStartWith('cms/v2/content/');
    }

    $response = $this->getJson('/cms/v2/content/documents/published?documentable_type=page&documentable_id=missing');
    $response->assertNotFound()
        ->assertHeader('X-Content-Middleware', 'applied')
        ->assertJsonPath('error', 'not_found');
});
