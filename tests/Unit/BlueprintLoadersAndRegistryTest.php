<?php

declare(strict_types=1);

use Studeo\Content\Contracts\BlueprintLoader;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Services\JsonBlueprintLoader;
use Studeo\Content\Services\PhpBlueprintLoader;
use Studeo\Content\Services\YamlBlueprintLoader;
use Studeo\Content\Support\ContentCapabilities;

it('loads blueprints from PHP, JSON, and YAML files and rejects malformed or missing sources', function (): void {
    $phpLoader = app(PhpBlueprintLoader::class);
    $jsonLoader = app(JsonBlueprintLoader::class);
    $yamlLoader = app(YamlBlueprintLoader::class);

    expect($phpLoader)->toBeInstanceOf(BlueprintLoader::class)
        ->and($jsonLoader)->toBeInstanceOf(BlueprintLoader::class)
        ->and($yamlLoader)->toBeInstanceOf(BlueprintLoader::class);

    $fluxnrg = $phpLoader->load(__DIR__.'/../Fixtures/Blueprints/fluxnrg_landing.php');
    $kjkce = $jsonLoader->load(__DIR__.'/../Fixtures/Blueprints/kjkce_department.json');
    $pmctquest = $yamlLoader->load(__DIR__.'/../Fixtures/Blueprints/pmctquest_tracks.yaml');

    expect($fluxnrg->key())->toBe('fluxnrg.landing')
        ->and($kjkce->key())->toBe('kjkce.department')
        ->and($pmctquest->key())->toBe('pmctquest.tracks')
        ->and($pmctquest->findSection('tracks')?->repeatableTemplate()?->findBlock('level')?->slot)->toBe('aside');

    $tempDir = sys_get_temp_dir().'/studeo_content_bp_'.uniqid('', true);
    mkdir($tempDir, 0777, true);

    try {
        $phpArrayPath = "{$tempDir}/array.php";
        $phpBadPath = "{$tempDir}/bad.php";
        $jsonBadPath = "{$tempDir}/bad.json";
        $jsonScalarPath = "{$tempDir}/scalar.json";
        $yamlBadPath = "{$tempDir}/bad.yaml";

        file_put_contents($phpArrayPath, "<?php return ['key' => 'php.array', 'sections' => []];");
        file_put_contents($phpBadPath, "<?php return 'not-a-blueprint';");
        file_put_contents($jsonBadPath, '{invalid json');
        file_put_contents($jsonScalarPath, '"scalar"');
        file_put_contents($yamlBadPath, "key: valid\nsections: [unclosed");

        expect($phpLoader->load($phpArrayPath)->key())->toBe('php.array')
            ->and(static fn (): DocumentBlueprint => $phpLoader->load("{$tempDir}/missing.php"))
            ->toThrow(InvalidBlueprintException::class)
            ->and(static fn (): DocumentBlueprint => $phpLoader->load($phpBadPath))
            ->toThrow(InvalidBlueprintException::class)
            ->and(static fn (): DocumentBlueprint => $jsonLoader->load($jsonBadPath))
            ->toThrow(InvalidBlueprintException::class)
            ->and(static fn (): DocumentBlueprint => $jsonLoader->load($jsonScalarPath))
            ->toThrow(InvalidBlueprintException::class)
            ->and(static fn (): DocumentBlueprint => $yamlLoader->load($yamlBadPath))
            ->toThrow(InvalidBlueprintException::class);
    } finally {
        array_map('unlink', glob("{$tempDir}/*") ?: []);
        @rmdir($tempDir);
    }
});

it('registers eager and lazy blueprints in BlueprintRegistry and binds singletonIf in the container', function (): void {
    $registry = app(BlueprintRegistry::class);

    expect(app(BlueprintRegistry::class))->toBe($registry);

    $calls = 0;
    $eager = DocumentBlueprint::make('site.home');

    $registry->register($eager);
    $registry->registerLazy('site.faq', static function () use (&$calls): DocumentBlueprint {
        $calls++;

        return DocumentBlueprint::make('site.faq');
    });

    expect($registry->has('site.home'))->toBeTrue()
        ->and($registry->has('site.faq'))->toBeTrue()
        ->and($calls)->toBe(0)
        ->and($registry->get('site.faq')->key())->toBe('site.faq')
        ->and($registry->get('site.faq')->key())->toBe('site.faq')
        ->and($calls)->toBe(1)
        ->and($registry->keys())->toBe(['site.home', 'site.faq'])
        ->and($registry->capabilitiesFor('site.home'))->toEqual(ContentCapabilities::locked())
        ->and($registry->capabilitiesFor('unregistered.key'))->toEqual(ContentCapabilities::freeform())
        ->and($registry->capabilitiesFor(null))->toEqual(ContentCapabilities::freeform())
        ->and(static fn (): DocumentBlueprint => $registry->get('missing.key'))
        ->toThrow(ContentNotFoundException::class)
        ->and(static fn (): null => $registry->register(DocumentBlueprint::make('site.home')))
        ->toThrow(InvalidBlueprintException::class);

    $registry->registerLazy('mismatched.key', static fn (): DocumentBlueprint => DocumentBlueprint::make('other.key'));
    expect(static fn (): DocumentBlueprint => $registry->get('mismatched.key'))
        ->toThrow(InvalidBlueprintException::class);
});
