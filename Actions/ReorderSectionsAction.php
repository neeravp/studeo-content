<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\ReorderSectionsInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\SectionsReordered;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\OrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class ReorderSectionsAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly OrderingService $ordering,
        private readonly ContentMutationGuard $guard,
    ) {}

    public function __invoke(
        Document $document,
        ReorderSectionsInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): bool {
        $this->authorize($actorId, $document);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanReorderSections();

        return DB::transaction(fn (): bool => $this->reorderWithinTransaction($document, $input, $actorId));
    }

    private function authorize(string $actorId, Document $document): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::SectionReorder, $document);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to reorder content sections.');
        }
    }

    private function reorderWithinTransaction(Document $document, ReorderSectionsInput $input, string $actorId): bool
    {
        $changed = $this->ordering->reorderSections($document->id, $input->section_ids);

        if (! $changed) {
            return false;
        }

        $this->guard->incrementDocumentVersion($document->id);
        $this->dispatchReorderedEvent($document->id, $input->section_ids, $actorId);

        return true;
    }

    /**
     * @param  list<int>  $sectionIds
     */
    private function dispatchReorderedEvent(int $documentId, array $sectionIds, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new SectionsReordered(
            documentId: $documentId,
            sectionIds: $sectionIds,
            actorId: $actorId,
        )));
    }
}
