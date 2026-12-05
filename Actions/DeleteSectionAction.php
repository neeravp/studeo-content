<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\SectionDeleted;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\MediaReferenceCleanupService;
use Studeo\Content\Services\OrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class DeleteSectionAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly OrderingService $ordering,
        private readonly ContentMutationGuard $guard,
        private readonly MediaReferenceCleanupService $mediaCleanup,
    ) {}

    public function __invoke(
        Section $section,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): bool {
        $this->authorize($actorId, $section);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanDeleteSections();

        return DB::transaction(fn (): bool => $this->deleteWithinTransaction($section, $actorId));
    }

    private function authorize(string $actorId, Section $section): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::SectionDelete, $section);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete content sections.');
        }
    }

    private function deleteWithinTransaction(Section $section, string $actorId): bool
    {
        $locked = Section::query()->whereKey($section->id)->lockForUpdate()->first();

        if ($locked === null) {
            return false;
        }

        $this->purgeAndCompact($locked, $actorId);

        return true;
    }

    private function purgeAndCompact(Section $locked, string $actorId): void
    {
        $event = new SectionDeleted($locked->id, $locked->document_id, $locked->key, $actorId);
        $mediaSnapshot = $this->mediaCleanup->snapshotForSection($locked->id);

        $locked->delete();
        $this->ordering->compactSections($event->documentId);
        $this->guard->incrementDocumentVersion($event->documentId);
        $this->mediaCleanup->scheduleCleanup($mediaSnapshot);
        DB::afterCommit(fn () => $this->events->dispatch($event));
    }
}
