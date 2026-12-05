<?php

declare(strict_types=1);

namespace Studeo\Content\Http;

use Illuminate\Routing\Router;
use Studeo\Content\Http\Controllers\DestroyArticleController;
use Studeo\Content\Http\Controllers\DestroyBlockController;
use Studeo\Content\Http\Controllers\DestroyDocumentController;
use Studeo\Content\Http\Controllers\DestroyListItemController;
use Studeo\Content\Http\Controllers\DestroySectionController;
use Studeo\Content\Http\Controllers\DiscardDraftController;
use Studeo\Content\Http\Controllers\PromoteDraftController;
use Studeo\Content\Http\Controllers\ReorderArticlesController;
use Studeo\Content\Http\Controllers\ReorderBlocksController;
use Studeo\Content\Http\Controllers\ReorderListItemsController;
use Studeo\Content\Http\Controllers\ReorderSectionsController;
use Studeo\Content\Http\Controllers\ShowDocumentController;
use Studeo\Content\Http\Controllers\ShowDraftDocumentController;
use Studeo\Content\Http\Controllers\ShowPublishedDocumentController;
use Studeo\Content\Http\Controllers\StampRepeatableArticleController;
use Studeo\Content\Http\Controllers\StartDraftController;
use Studeo\Content\Http\Controllers\StoreArticleController;
use Studeo\Content\Http\Controllers\StoreBlockController;
use Studeo\Content\Http\Controllers\StoreDocumentController;
use Studeo\Content\Http\Controllers\StoreListItemController;
use Studeo\Content\Http\Controllers\StoreSectionController;
use Studeo\Content\Http\Controllers\SyncDocumentBlueprintController;
use Studeo\Content\Http\Controllers\UpdateArticleController;
use Studeo\Content\Http\Controllers\UpdateBlockController;
use Studeo\Content\Http\Controllers\UpdateListItemController;
use Studeo\Content\Http\Controllers\UpdateSectionController;
use Studeo\Content\Http\Controllers\UploadMediaController;
use Studeo\Content\Http\Middleware\HandleContentExceptions;
use Studeo\Content\Http\Middleware\RequireContentActor;
use Studeo\Content\Http\Middleware\ResolveContentActor;

final class ContentRoutes
{
    private function __construct(
        private readonly Router $router,
    ) {}

    public static function register(Router $router): void
    {
        $instance = new self($router);

        $router->prefix(self::prefix())
            ->middleware(self::middleware())
            ->group(static function () use ($instance): void {
                $instance->registerPublicRoutes();
                $instance->registerProtectedRoutes();
            });
    }

    private static function prefix(): string
    {
        $prefix = config('content.routes.prefix', 'api/content');

        return is_string($prefix) ? trim($prefix, '/') : 'api/content';
    }

    /**
     * @return list<mixed>
     */
    private static function middleware(): array
    {
        $configured = config('content.routes.middleware', ['api']);
        $base = is_array($configured) ? array_values($configured) : [$configured];

        return [
            ...$base,
            HandleContentExceptions::class,
            ResolveContentActor::class,
        ];
    }

    private function registerPublicRoutes(): void
    {
        $this->router->get('documents/published', ShowPublishedDocumentController::class)
            ->name('content.documents.published');

        $this->router->get('documents/{document}', ShowDocumentController::class)
            ->whereNumber('document')
            ->name('content.documents.show');
    }

    private function registerProtectedRoutes(): void
    {
        $this->router->middleware(RequireContentActor::class)
            ->group(function (): void {
                $this->registerDocumentRoutes();
                $this->registerDraftRoutes();
                $this->registerSectionRoutes();
                $this->registerArticleRoutes();
                $this->registerBlockRoutes();
                $this->registerListItemRoutes();
                $this->registerMediaRoutes();
            });
    }

    private function registerDocumentRoutes(): void
    {
        $this->router->post('documents', StoreDocumentController::class)
            ->name('content.documents.store');

        $this->router->delete('documents/{document}', DestroyDocumentController::class)
            ->whereNumber('document')
            ->name('content.documents.destroy');

        $this->router->post('documents/{document}/blueprint-sync', SyncDocumentBlueprintController::class)
            ->whereNumber('document')
            ->name('content.documents.blueprint-sync');
    }

    private function registerDraftRoutes(): void
    {
        $this->router->get('documents/draft', ShowDraftDocumentController::class)
            ->name('content.documents.draft');

        $this->router->post('documents/draft/start', StartDraftController::class)
            ->name('content.documents.draft.start');

        $this->router->post('documents/draft/promote', PromoteDraftController::class)
            ->name('content.documents.draft.promote');

        $this->router->post('documents/draft/discard', DiscardDraftController::class)
            ->name('content.documents.draft.discard');
    }

    private function registerSectionRoutes(): void
    {
        $this->router->post('documents/{document}/sections', StoreSectionController::class)
            ->whereNumber('document')
            ->name('content.sections.store');

        $this->router->patch('sections/{section}', UpdateSectionController::class)
            ->whereNumber('section')
            ->name('content.sections.update');

        $this->router->put('documents/{document}/sections/order', ReorderSectionsController::class)
            ->whereNumber('document')
            ->name('content.sections.reorder');

        $this->router->delete('sections/{section}', DestroySectionController::class)
            ->whereNumber('section')
            ->name('content.sections.destroy');
    }

    private function registerArticleRoutes(): void
    {
        $this->router->post('sections/{section}/articles', StoreArticleController::class)
            ->whereNumber('section')
            ->name('content.articles.store');

        $this->router->post('sections/{section}/articles/stamp', StampRepeatableArticleController::class)
            ->whereNumber('section')
            ->name('content.articles.stamp');

        $this->router->patch('articles/{article}', UpdateArticleController::class)
            ->whereNumber('article')
            ->name('content.articles.update');

        $this->router->put('sections/{section}/articles/order', ReorderArticlesController::class)
            ->whereNumber('section')
            ->name('content.articles.reorder');

        $this->router->delete('articles/{article}', DestroyArticleController::class)
            ->whereNumber('article')
            ->name('content.articles.destroy');
    }

    private function registerBlockRoutes(): void
    {
        $this->router->post('articles/{article}/blocks', StoreBlockController::class)
            ->whereNumber('article')
            ->name('content.blocks.store');

        $this->router->patch('blocks/{block}', UpdateBlockController::class)
            ->whereNumber('block')
            ->name('content.blocks.update');

        $this->router->put('articles/{article}/blocks/order', ReorderBlocksController::class)
            ->whereNumber('article')
            ->name('content.blocks.reorder');

        $this->router->delete('blocks/{block}', DestroyBlockController::class)
            ->whereNumber('block')
            ->name('content.blocks.destroy');
    }

    private function registerListItemRoutes(): void
    {
        $this->router->post('blocks/{block}/list-items', StoreListItemController::class)
            ->whereNumber('block')
            ->name('content.list-items.store');

        $this->router->patch('list-items/{listItem}', UpdateListItemController::class)
            ->whereNumber('listItem')
            ->name('content.list-items.update');

        $this->router->put('blocks/{block}/list-items/order', ReorderListItemsController::class)
            ->whereNumber('block')
            ->name('content.list-items.reorder');

        $this->router->delete('list-items/{listItem}', DestroyListItemController::class)
            ->whereNumber('listItem')
            ->name('content.list-items.destroy');
    }

    private function registerMediaRoutes(): void
    {
        $this->router->post('media', UploadMediaController::class)
            ->name('content.media.store');
    }
}
