<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Collection;
use Studeo\Content\Data\BlueprintSyncResultData;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\Section;
use Studeo\Content\Support\Blueprints\SectionBlueprint;

final class BlueprintSyncService
{
    public function __construct(
        private readonly BlueprintArticleSynchronizer $articleSync,
        private readonly BlueprintOrphanCollector $orphans = new BlueprintOrphanCollector,
    ) {}

    public function sync(Document $lockedDocument, DocumentBlueprint $blueprint): BlueprintSyncResultData
    {
        $blueprintKeyChanged = $this->assignBlueprintKey($lockedDocument, $blueprint);
        $sections = $this->loadSections($lockedDocument->id);
        $orphaned = $this->orphans->collect($sections, $blueprint);
        $counts = ['sections' => 0, 'articles' => 0, 'blocks' => 0];

        $this->syncSections($lockedDocument->id, $sections, $blueprint, $counts);

        return $this->buildResult($lockedDocument, $blueprint, $counts, $orphaned, $blueprintKeyChanged);
    }

    private function assignBlueprintKey(Document $document, DocumentBlueprint $blueprint): bool
    {
        if ($document->blueprint_key === $blueprint->key()) {
            return false;
        }

        $document->forceFill(['blueprint_key' => $blueprint->key()])->save();

        return true;
    }

    /**
     * @return Collection<int, Section>
     */
    private function loadSections(int $documentId): Collection
    {
        return Section::query()
            ->where('document_id', $documentId)
            ->ordered()
            ->with([
                'articles' => static fn ($relation) => $relation->orderBy('position')->orderBy('id'),
                'articles.blocks' => static fn ($relation) => $relation->orderBy('slot')->orderBy('position')->orderBy('id'),
            ])
            ->get();
    }

    /**
     * @param  Collection<int, Section>  $sections
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function syncSections(int $documentId, Collection $sections, DocumentBlueprint $blueprint, array &$counts): void
    {
        $byKey = $sections->filter(static fn (Section $s): bool => $s->key !== null)->keyBy('key');
        $nextPos = $sections->isEmpty() ? 0 : ((int) $sections->max('position')) + 1;

        foreach ($blueprint->sections() as $sectionBlueprint) {
            /** @var Section|null $existing */
            $existing = $byKey->get($sectionBlueprint->key());
            $this->syncOrCreateSection($documentId, $existing, $sectionBlueprint, $nextPos, $counts);
        }
    }

    /**
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function syncOrCreateSection(
        int $documentId,
        ?Section $existing,
        SectionBlueprint $sectionBlueprint,
        int &$nextPos,
        array &$counts,
    ): void {
        $section = $existing ?? $this->createSection($documentId, $sectionBlueprint, $nextPos++, $counts);
        $articles = $existing === null ? new Collection : $section->articles;

        $this->articleSync->syncSectionContents($section->id, $articles, $sectionBlueprint, $counts);
    }

    /**
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function createSection(int $documentId, SectionBlueprint $sectionBlueprint, int $position, array &$counts): Section
    {
        $counts['sections']++;

        return Section::query()->create([
            'document_id' => $documentId,
            'key' => $sectionBlueprint->key(),
            'position' => $position,
            'eyebrow' => $sectionBlueprint->getEyebrow(),
            'heading' => $sectionBlueprint->getHeading(),
            'subheading' => $sectionBlueprint->getSubheading(),
            'icon' => $sectionBlueprint->getIcon(),
            'variant' => $sectionBlueprint->getVariant(),
            'is_visible' => $sectionBlueprint->isVisible(),
        ]);
    }

    /**
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     * @param  array{sections: list<string>, articles: list<string>, blocks: list<string>}  $orphaned
     */
    private function buildResult(
        Document $document,
        DocumentBlueprint $blueprint,
        array $counts,
        array $orphaned,
        bool $blueprintKeyChanged,
    ): BlueprintSyncResultData {
        return new BlueprintSyncResultData(
            blueprintKey: $blueprint->key(),
            documentId: $document->id,
            createdSections: $counts['sections'],
            createdArticles: $counts['articles'],
            createdBlocks: $counts['blocks'],
            orphanedSections: $orphaned['sections'],
            orphanedArticles: $orphaned['articles'],
            orphanedBlocks: $orphaned['blocks'],
            changed: $this->hasChanges($counts, $blueprintKeyChanged),
        );
    }

    /**
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function hasChanges(array $counts, bool $blueprintKeyChanged): bool
    {
        return $blueprintKeyChanged
            || $counts['sections'] > 0
            || $counts['articles'] > 0
            || $counts['blocks'] > 0;
    }
}
