<?php

declare(strict_types=1);

use Studeo\Content\Support\Frontend;
use Studeo\Content\Support\FrontendCatalogue;
use Studeo\Content\Support\InstalledPackages;

it('lists the supported optional frontend packages without requiring them in core', function (): void {
    $catalogue = new FrontendCatalogue;
    $all = $catalogue->all();

    expect($all)->toHaveCount(2)
        ->and($catalogue->keys())->toBe(['livewire', 'inertia'])
        ->and($catalogue->find('livewire'))->toBeInstanceOf(Frontend::class)
        ->and($catalogue->find('livewire')?->package)->toBe('studeo/content-livewire')
        ->and($catalogue->find('livewire')?->installCommand)->toBe('content-livewire:install')
        ->and($catalogue->find('inertia')?->package)->toBe('studeo/content-inertia-vue')
        ->and($catalogue->find('inertia')?->installCommand)->toBe('content-inertia-vue:install')
        ->and($catalogue->find('unknown'))->toBeNull();
});

it('checks installed packages using composer metadata or explicit test overrides', function (): void {
    $real = new InstalledPackages;
    $override = new InstalledPackages(['studeo/content-livewire']);

    expect($real->has('studeo/content-livewire'))->toBeFalse()
        ->and($real->has('studeo/images'))->toBeTrue()
        ->and($real->has('symfony/yaml'))->toBeTrue()
        ->and($override->has('studeo/content-livewire'))->toBeTrue()
        ->and($override->has('studeo/content-inertia-vue'))->toBeFalse();
});
