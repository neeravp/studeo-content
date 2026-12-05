<?php

declare(strict_types=1);

namespace Studeo\Content;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Studeo\Content\Console\InstallContentCommand;
use Studeo\Content\Contracts\ContentActorResolver;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Contracts\ContentSanitizer;
use Studeo\Content\Contracts\ContentTextRenderer;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\DefaultContentActorResolver;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\BlockTypes\CtaBlockDefinition;
use Studeo\Content\Services\BlockTypes\EmbedBlockDefinition;
use Studeo\Content\Services\BlockTypes\ImageBlockDefinition;
use Studeo\Content\Services\BlockTypes\ListBlockDefinition;
use Studeo\Content\Services\BlockTypes\TextBlockDefinition;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Services\DefaultContentTextRenderer;
use Studeo\Content\Services\HtmlAllowlistSanitizer;
use Studeo\Content\Services\NullEmbedResolver;
use Studeo\Content\Services\StudeoImagesMediaResolver;
use Studeo\Content\Support\DenyAllContentAuthorizer;

final class ContentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/config/content.php',
            'content',
        );

        $this->registerBindings();
        $this->registerBlockTypes();
        $this->registerBlueprints();
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(
            __DIR__.'/database/migrations',
        );

        $this->registerRoutes();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/config/content.php' => $this->app->configPath('content.php'),
        ], 'content-config');

        $this->publishes([
            __DIR__.'/database/migrations' => $this->app->databasePath('migrations'),
        ], 'content-migrations');

        $this->commands([
            InstallContentCommand::class,
        ]);
    }

    private function registerBindings(): void
    {
        $this->app->bindIf(ContentAuthorizer::class, DenyAllContentAuthorizer::class);
        $this->app->bindIf(ContentActorResolver::class, DefaultContentActorResolver::class);
        $this->app->scopedIf(ActorContext::class, static fn (): ActorContext => new ActorContext);
        $this->app->bindIf(ContentSanitizer::class, HtmlAllowlistSanitizer::class);
        $this->app->bindIf(ContentTextRenderer::class, DefaultContentTextRenderer::class);
        $this->app->bindIf(ContentMediaResolver::class, StudeoImagesMediaResolver::class);
        $this->app->bindIf(EmbedResolver::class, NullEmbedResolver::class);
    }

    private function registerBlockTypes(): void
    {
        $this->app->singletonIf(
            BlockTypeRegistry::class,
            fn (): BlockTypeRegistry => $this->buildBlockTypeRegistry(),
        );
    }

    private function buildBlockTypeRegistry(): BlockTypeRegistry
    {
        return new BlockTypeRegistry([
            $this->app->make(TextBlockDefinition::class),
            $this->app->make(ListBlockDefinition::class),
            $this->app->make(ImageBlockDefinition::class),
            $this->app->make(CtaBlockDefinition::class),
            $this->app->make(EmbedBlockDefinition::class),
        ]);
    }

    private function registerBlueprints(): void
    {
        $this->app->singletonIf(
            BlueprintRegistry::class,
            static fn (): BlueprintRegistry => new BlueprintRegistry,
        );
    }

    private function registerRoutes(): void
    {
        $enabled = config('content.routes.enabled', false);

        if (! is_bool($enabled)) {
            throw new InvalidArgumentException('Configuration key [content.routes.enabled] must be true or false.');
        }

        if (! Content::shouldRegisterRoutes($enabled)) {
            return;
        }

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
    }
}
