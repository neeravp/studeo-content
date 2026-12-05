<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\CreateSectionInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\SectionCreated;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\OrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class CreateSectionAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly ContentMutationGuard $guard,
        private readonly OrderingService $ordering,
    ) {}

    public function __invoke(
        Document $document,
        CreateSectionInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): Section {
        $this->authorize($actorId, $document);
        $this->assertCapabilities($capabilities, $input);
        $this->validator->validateSectionFields($input->toArray());

        return DB::transaction(fn (): Section => $this->createWithinTransaction($document, $input, $actorId));
    }

    private function authorize(string $actorId, Document $document): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::SectionCreate, $document);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to create content sections.');
        }
    }

    private function assertCapabilities(?ContentCapabilities $capabilities, CreateSectionInput $input): void
    {
        $policy = $capabilities ?? ContentCapabilities::freeform();
        $policy->assertCanAddSections();
        $policy->assertVariantAllowed($input->variant);
    }

    private function createWithinTransaction(Document $document, CreateSectionInput $input, string $actorId): Section
    {
        if (! Document::query()->whereKey($document->id)->exists()) {
            throw ContentNotFoundException::document();
        }

        $this->guard->assertUniqueSectionKey($document->id, $input->key);
        $existingIds = $this->ordering->lockSectionIds($document->id);
        $section = $this->persistSection($document->id, $input, count($existingIds));
        $this->ordering->placeSection($document->id, $section->id, $existingIds, $input->position);
        $this->guard->incrementDocumentVersion($document->id);

        return $this->finalizeCreatedSection($section, $actorId);
    }

    private function persistSection(int $documentId, CreateSectionInput $input, int $position): Section
    {
        return Section::query()->create([
            'document_id' => $documentId,
            'key' => $input->key,
            'position' => $position,
            'eyebrow' => $input->eyebrow,
            'heading' => $input->heading,
            'subheading' => $input->subheading,
            'icon' => $input->icon,
            'variant' => $input->variant,
            'is_visible' => $input->is_visible,
        ]);
    }

    private function finalizeCreatedSection(Section $section, string $actorId): Section
    {
        $fresh = $section->fresh() ?? $section;

        DB::afterCommit(fn () => $this->events->dispatch(new SectionCreated(
            sectionId: $fresh->id,
            documentId: $fresh->document_id,
            key: $fresh->key,
            position: $fresh->position,
            actorId: $actorId,
        )));

        return $fresh;
    }
}
