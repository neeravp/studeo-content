<?php

declare(strict_types=1);

use Studeo\Content\Content;

it('evaluates route registration hooks and rejects late ignoreRoutes calls', function (): void {
    expect(Content::routesAreIgnored())->toBeFalse()
        ->and(Content::shouldRegisterRoutes(false))->toBeFalse();

    expect(fn () => Content::ignoreRoutes())->toThrow(LogicException::class);

    Content::flushState();

    expect(Content::routesAreIgnored())->toBeFalse()
        ->and(Content::shouldRegisterRoutes(true))->toBeTrue();

    Content::flushState();
    Content::ignoreRoutes();

    expect(Content::routesAreIgnored())->toBeTrue()
        ->and(Content::shouldRegisterRoutes(true))->toBeFalse();

    Content::flushState();

    expect(Content::routesAreIgnored())->toBeFalse();
});
