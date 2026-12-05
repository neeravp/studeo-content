<?php

declare(strict_types=1);

use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Support\FrontendCatalogue;
use Studeo\Content\Support\Tables;
use Studeo\Content\Tests\Support\DocsInspector;
use Studeo\Content\Tests\Support\PackageInspector;

it('keeps generated README, SPEC, and API regions and publish tags accurate', function (): void {
    $root = DocsInspector::packageRoot();

    foreach (['README.md', 'API.md'] as $document) {
        $markdown = (string) file_get_contents("{$root}/{$document}");
        $lines = DocsInspector::extractContentsRegion($document);
        $anchors = DocsInspector::headingAnchors($markdown);

        expect($lines)->not->toBeEmpty();

        foreach ($lines as $line) {
            expect(preg_match('/^\s*- \[[^\]]+\]\(#([a-z0-9-]+)\)$/', $line, $match))->toBe(1)
                ->and($anchors)->toContain($match[1] ?? '');
        }
    }

    expect(DocsInspector::parseTableRegion('SPEC.md', 'config-keys'))
        ->toBe([['Config Key', 'Type', 'Default'], ...DocsInspector::configFacts()]);

    $readme = (string) file_get_contents("{$root}/README.md");
    $api = (string) file_get_contents("{$root}/API.md");

    foreach (DocsInspector::registeredPublishTags() as $tag) {
        expect($readme)->toContain($tag)
            ->and($api)->toContain($tag);
    }
});

it('documents all public models, tables, abilities, contracts, queries, actions, DTOs, rules, events, exceptions, HTTP API, and install command in API.md', function (): void {
    $root = DocsInspector::packageRoot();
    $api = (string) file_get_contents("{$root}/API.md");
    $readme = (string) file_get_contents("{$root}/README.md");
    $design = (string) file_get_contents("{$root}/DESIGN.md");
    $spec = (string) file_get_contents("{$root}/SPEC.md");

    // 1. All content_* table names from Tables::KEYS appear in API.md.
    foreach (Tables::KEYS as $tableKey) {
        expect($api)->toContain('content_'.$tableKey);
    }

    // 2. All 19 ContentAbility backed values appear in API.md, and no stale ability strings exist.
    $expectedAbilities = array_map(static fn (ContentAbility $ability): string => $ability->value, ContentAbility::cases());
    foreach ($expectedAbilities as $abilityValue) {
        expect($api)->toContain($abilityValue);
    }

    preg_match_all('/`content\.[a-z_]+\.[a-z_]+`/', $api, $abilityMatches);
    $documentedAbilities = array_values(array_unique(array_map(
        static fn (string $token): string => trim($token, '`'),
        $abilityMatches[0],
    )));
    expect(array_diff($documentedAbilities, $expectedAbilities))->toBe([]);

    // 3. All public layer classes appear by short name in API.md.
    $directories = ['Models', 'Contracts', 'Enums', 'Queries', 'Actions', 'Rules', 'Exceptions', 'Events', 'Data'];
    foreach ($directories as $directory) {
        foreach (DocsInspector::classesOf($directory) as $fqcn) {
            $shortName = substr($fqcn, (int) strrpos($fqcn, '\\') + 1);
            expect($api)->toContain($shortName);
        }
    }

    foreach ([
        'Content',
        'DocumentView',
        'DocumentBlueprint',
        'ContentServiceProvider',
        'InstallContentCommand',
        'ActorContext',
        'ContentExceptionResponder',
        'DefaultContentActorResolver',
        'BlueprintRegistry',
        'BlockTypeRegistry',
        'ContentCapabilities',
        'FrontendCatalogue',
    ] as $namedClass) {
        expect($api)->toContain($namedClass);
    }

    // 4. Every backticked Studeo\Content\* class reference across public docs resolves to a real type.
    foreach (['README.md', 'DESIGN.md', 'SPEC.md', 'API.md'] as $document) {
        $markdown = (string) file_get_contents("{$root}/{$document}");
        preg_match_all('/`(Studeo\\\\Content\\\\(?:[A-Z][A-Za-z0-9_]*\\\\)*[A-Z][A-Za-z0-9_]*)`/', $markdown, $classMatches);

        foreach (array_unique($classMatches[1]) as $fqcn) {
            $exists = class_exists($fqcn) || interface_exists($fqcn) || enum_exists($fqcn);
            expect($exists)->toBeTrue("Document {$document} references non-existent type {$fqcn}");
        }
    }

    // 5. FrontendCatalogue entries, content:install, and opt-in HTTP API hooks are documented accurately.
    foreach ((new FrontendCatalogue)->all() as $frontend) {
        expect($readme)->toContain($frontend->key)->toContain($frontend->package)->toContain($frontend->installCommand)
            ->and($spec)->toContain($frontend->key)
            ->and($api)->toContain($frontend->key)->toContain($frontend->package)->toContain($frontend->installCommand);
    }

    foreach ([$readme, $spec, $api] as $docContent) {
        expect($docContent)->toContain('content:install')
            ->toContain('--frontend')
            ->toContain('Content::ignoreRoutes()');
    }

    expect($api)->toContain('--force')
        ->and($spec)->toContain('--force')
        ->and($design)->toContain('Content::ignoreRoutes()')
        ->and($readme)->not->toContain('Zero views, routes, CSS, or authentication.')
        ->and($design)->not->toContain('ships zero views, zero routes, zero CSS, and zero authentication.');
});

it('maintains valid relative markdown links and zero private-path leaks in public documentation', function (): void {
    $root = PackageInspector::packageRoot();
    $documents = ['README.md', 'DESIGN.md', 'SPEC.md', 'API.md', 'CHANGELOG.md', 'CONTRIBUTING.md', 'SECURITY.md'];
    $forbidden = ['.ai/', 'dev/agent', 'dev/scratch', 'dev/reviewer', 'AGENTS.md', 'CLAUDE.md', 'CODEX.md', '/Users/', 'C:\\Users\\', '<!-- TODO(docs):'];

    foreach ($documents as $document) {
        $content = (string) file_get_contents("{$root}/{$document}");

        foreach ($forbidden as $pattern) {
            expect($content)->not->toContain($pattern);
        }

        $stripped = DocsInspector::stripGeneratedRegions($content);
        preg_match_all('/\[[^\]]+\]\(([^)#\s]+\.md)(?:#[^)\s]+)?\)/', $stripped, $linkMatches);

        foreach ($linkMatches[1] as $relativeTarget) {
            if (str_contains($relativeTarget, '://')) {
                continue;
            }

            expect(is_file("{$root}/{$relativeTarget}"))->toBeTrue("Broken relative link {$relativeTarget} in {$document}");
        }
    }
});
