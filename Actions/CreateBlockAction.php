<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\BlockCreated;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Services\BlockOrderingService;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Support\ContentCapabilities;

final class CreateBlockAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlockTypeRegistry $registry,
        private readonly ContentInputValidator $validator,
        private readonly ContentMutationGuard $guard,
        private readonly BlockOrderingService $ordering,
    ) {}

    public function __invoke(
        Article $article,
        CreateBlockInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): Block {
        $this->authorize($actorId, $article);
        $this->assertCapabilities($capabilities, $input);
        $this->validator->validateBlockFields($input->toArray());

        $definition = $this->registry->get($input->type);
        $validatedPayload = $definition->validatePayload($input->payload);

        return DB::transaction(fn (): Block => $this->createWithinTransaction($article, $input, $definition, $validatedPayload, $actorId));
    }

    private function authorize(string $actorId, Article $article): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::BlockCreate, $article);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to create content blocks.');
        }
    }

    private function assertCapabilities(?ContentCapabilities $capabilities, CreateBlockInput $input): void
    {
        $policy = $capabilities ?? ContentCapabilities::freeform();
        $policy->assertCanAddBlocks();
        $policy->assertBlockTypeAllowed($input->type);
    }

    /**
     * @param  array<string, mixed>  $validatedPayload
     */
    private function createWithinTransaction(
        Article $article,
        CreateBlockInput $input,
        BlockTypeDefinition $definition,
        array $validatedPayload,
        string $actorId,
    ): Block {
        $documentId = $this->guard->documentIdForArticle($article->id);
        $this->guard->assertUniqueBlockKey($article->id, $input->key);
        $existingIds = $this->ordering->lockBlockIdsInSlot($article->id, $input->slot);

        $block = $this->persistBlock($article->id, $input, count($existingIds));
        $this->ordering->placeBlock($article->id, $input->slot, $block->id, $existingIds, $input->position);
        $definition->persist($block->id, $validatedPayload);
        $this->guard->incrementDocumentVersion($documentId);

        return $this->finalizeCreatedBlock($block, $documentId, $actorId);
    }

    private function persistBlock(int $articleId, CreateBlockInput $input, int $position): Block
    {
        return Block::query()->create([
            'article_id' => $articleId,
            'type' => $input->type,
            'slot' => $input->slot,
            'key' => $input->key,
            'position' => $position,
            'is_visible' => $input->is_visible,
        ]);
    }

    private function finalizeCreatedBlock(Block $block, int $documentId, string $actorId): Block
    {
        $fresh = $block->fresh() ?? $block;

        DB::afterCommit(fn () => $this->events->dispatch(new BlockCreated(
            blockId: $fresh->id,
            articleId: $fresh->article_id,
            documentId: $documentId,
            type: $fresh->type,
            slot: $fresh->slot,
            key: $fresh->key,
            position: $fresh->position,
            actorId: $actorId,
        )));

        return $fresh;
    }
}
