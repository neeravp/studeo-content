<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\BlockUpdated;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Models\Block;
use Studeo\Content\Services\BlockPayloadUpdater;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Support\ContentCapabilities;

final class UpdateBlockAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlockTypeRegistry $registry,
        private readonly ContentInputValidator $validator,
        private readonly ContentMutationGuard $guard,
        private readonly BlockPayloadUpdater $payloadUpdater,
    ) {}

    public function __invoke(
        Block $block,
        UpdateBlockInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): Block {
        $this->authorize($actorId, $block);
        $policy = $capabilities ?? ContentCapabilities::freeform();
        $policy->assertCanEditContent();

        $metadata = $this->extractMetadataFields($input);
        $this->validator->validateBlockFields($metadata, partial: true);

        return DB::transaction(fn (): Block => $this->updateWithinTransaction($block, $input, $metadata, $policy, $actorId));
    }

    private function authorize(string $actorId, Block $block): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::BlockUpdate, $block);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update content blocks.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractMetadataFields(UpdateBlockInput $input): array
    {
        $fields = [];

        if ($input->has('key')) {
            $fields['key'] = $input->key;
        }

        if ($input->has('is_visible')) {
            $fields['is_visible'] = $input->is_visible;
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function updateWithinTransaction(
        Block $block,
        UpdateBlockInput $input,
        array $metadata,
        ContentCapabilities $policy,
        string $actorId,
    ): Block {
        $locked = Block::query()->whereKey($block->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw ContentNotFoundException::block();
        }

        $this->guardVisibilityChange($locked, $input, $policy);
        $this->guardUniqueKey($locked, $input);
        $locked->fill($metadata);

        return $this->commitChanges($locked, $input, $actorId);
    }

    private function guardVisibilityChange(Block $locked, UpdateBlockInput $input, ContentCapabilities $policy): void
    {
        if ($this->isChangingVisibility($input, $locked)) {
            $policy->assertCanToggleVisibility();
        }
    }

    private function isChangingVisibility(UpdateBlockInput $input, Block $locked): bool
    {
        return $input->has('is_visible') && (bool) $input->is_visible !== $locked->is_visible;
    }

    private function guardUniqueKey(Block $locked, UpdateBlockInput $input): void
    {
        if ($this->isChangingKey($input, $locked)) {
            $this->guard->assertUniqueBlockKey($locked->article_id, $input->key, $locked->id);
        }
    }

    private function isChangingKey(UpdateBlockInput $input, Block $locked): bool
    {
        return $input->has('key') && $input->key !== $locked->key;
    }

    private function commitChanges(Block $locked, UpdateBlockInput $input, string $actorId): Block
    {
        $metaDirty = $locked->isDirty();
        $payloadChanged = $this->applyPayloadIfProvided($locked, $input);

        if ($this->hasNoChanges($metaDirty, $payloadChanged)) {
            return $locked;
        }

        if ($metaDirty) {
            $locked->save();
        }

        return $this->finalizeUpdatedBlock($locked, $actorId);
    }

    private function applyPayloadIfProvided(Block $locked, UpdateBlockInput $input): bool
    {
        if (! $this->hasPayloadUpdate($input)) {
            return false;
        }

        $definition = $this->registry->get($locked->type);

        /** @var array<string, mixed> $payload */
        $payload = $input->payload;

        return $this->payloadUpdater->apply($locked, $definition, $payload);
    }

    private function hasPayloadUpdate(UpdateBlockInput $input): bool
    {
        return $input->has('payload') && $input->payload !== null;
    }

    private function hasNoChanges(bool $metaDirty, bool $payloadChanged): bool
    {
        return ! $metaDirty && ! $payloadChanged;
    }

    private function finalizeUpdatedBlock(Block $locked, string $actorId): Block
    {
        $documentId = $this->guard->documentIdForArticle($locked->article_id);
        $this->guard->incrementDocumentVersion($documentId);

        DB::afterCommit(fn () => $this->events->dispatch(new BlockUpdated(
            blockId: $locked->id,
            articleId: $locked->article_id,
            documentId: $documentId,
            type: $locked->type,
            slot: $locked->slot,
            key: $locked->key,
            actorId: $actorId,
        )));

        return $locked;
    }
}
