<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\UpdateSectionInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\SectionUpdated;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\BlueprintFieldGuard;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Support\ContentCapabilities;

final class UpdateSectionAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly ContentMutationGuard $guard,
        private readonly BlueprintFieldGuard $fieldGuard,
    ) {}

    public function __invoke(
        Section $section,
        UpdateSectionInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): Section {
        $this->authorize($actorId, $section);
        $policy = $capabilities ?? ContentCapabilities::freeform();
        $policy->assertCanEditContent();

        $provided = $this->extractProvidedFields($input);
        $this->validator->validateSectionFields($provided, partial: true);

        return DB::transaction(fn (): Section => $this->updateWithinTransaction($section, $input, $provided, $policy, $actorId));
    }

    private function authorize(string $actorId, Section $section): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::SectionUpdate, $section);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update content sections.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractProvidedFields(UpdateSectionInput $input): array
    {
        return array_filter(
            $input->toArray(),
            static fn (mixed $value, string $field): bool => $input->has($field),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    private function updateWithinTransaction(
        Section $section,
        UpdateSectionInput $input,
        array $provided,
        ContentCapabilities $policy,
        string $actorId,
    ): Section {
        $locked = Section::query()->whereKey($section->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw ContentNotFoundException::section();
        }

        $this->guardFieldPolicies($locked, $input, $policy, $provided);
        $locked->fill($provided);

        if (! $locked->isDirty()) {
            return $locked;
        }

        return $this->persistAndDispatch($locked, $actorId);
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    private function guardFieldPolicies(Section $locked, UpdateSectionInput $input, ContentCapabilities $policy, array $provided): void
    {
        $this->guardVisibilityChange($locked, $input, $policy);
        $this->guardVariantAndKeyChanges($locked, $input, $policy);
        $this->fieldGuard->assertSectionFieldsAllowed($locked, $provided);
    }

    private function guardVisibilityChange(Section $locked, UpdateSectionInput $input, ContentCapabilities $policy): void
    {
        if ($this->isChangingVisibility($input, $locked)) {
            $policy->assertCanToggleVisibility();
        }
    }

    private function guardVariantAndKeyChanges(Section $locked, UpdateSectionInput $input, ContentCapabilities $policy): void
    {
        if ($this->isChangingVariant($input, $locked)) {
            $policy->assertCanChangeSectionVariant();
            $policy->assertVariantAllowed($input->variant);
        }

        if ($this->isChangingKey($input, $locked)) {
            $this->guard->assertUniqueSectionKey($locked->document_id, $input->key, $locked->id);
        }
    }

    private function isChangingVisibility(UpdateSectionInput $input, Section $locked): bool
    {
        return $input->has('is_visible') && (bool) $input->is_visible !== $locked->is_visible;
    }

    private function isChangingVariant(UpdateSectionInput $input, Section $locked): bool
    {
        return $input->has('variant') && $input->variant !== $locked->variant;
    }

    private function isChangingKey(UpdateSectionInput $input, Section $locked): bool
    {
        return $input->has('key') && $input->key !== $locked->key;
    }

    private function persistAndDispatch(Section $locked, string $actorId): Section
    {
        $locked->save();
        $this->guard->incrementDocumentVersion($locked->document_id);

        DB::afterCommit(fn () => $this->events->dispatch(new SectionUpdated(
            sectionId: $locked->id,
            documentId: $locked->document_id,
            key: $locked->key,
            actorId: $actorId,
        )));

        return $locked;
    }
}
