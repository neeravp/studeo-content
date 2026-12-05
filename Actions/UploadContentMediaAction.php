<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Data\StoredMediaData;
use Studeo\Content\Data\UploadContentMediaInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ContentMediaUploaded;

final class UploadContentMediaAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentMediaResolver $mediaResolver,
    ) {}

    public function __invoke(UploadContentMediaInput $input, string $actorId): StoredMediaData
    {
        $this->authorize($actorId, $input);
        $stored = $this->mediaResolver->store($input->source, $input->preset);
        $this->dispatchUploadedEvent($stored, $actorId);

        return $stored;
    }

    private function authorize(string $actorId, UploadContentMediaInput $input): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::MediaUpload, $this->resolveSubject($input));

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to upload content media.');
        }
    }

    /**
     * @return array{documentable_type: string, documentable_id: string}|null
     */
    private function resolveSubject(UploadContentMediaInput $input): ?array
    {
        if (! $this->hasDocumentableTarget($input)) {
            return null;
        }

        /** @var string $type */
        $type = $input->documentable_type;
        /** @var string $id */
        $id = $input->documentable_id;

        return [
            'documentable_type' => $type,
            'documentable_id' => $id,
        ];
    }

    private function hasDocumentableTarget(UploadContentMediaInput $input): bool
    {
        return $input->documentable_type !== null && $input->documentable_id !== null;
    }

    private function dispatchUploadedEvent(StoredMediaData $stored, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ContentMediaUploaded(
            mediaRef: $stored->mediaRef,
            preset: $stored->preset,
            url: $stored->url,
            width: $stored->width,
            height: $stored->height,
            mimeType: $stored->mimeType,
            actorId: $actorId,
        )));
    }
}
