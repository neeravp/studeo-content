<?php

declare(strict_types=1);

namespace Studeo\Content\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Studeo\Content\Content;
use Studeo\Content\ContentServiceProvider;
use Studeo\Content\Tests\Support\TestDatabase;
use Studeo\Images\ImagesServiceProvider;

abstract class BaseTestCase extends Orchestra
{
    protected function setUp(): void
    {
        Content::flushState();

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        Content::flushState();
    }

    protected function getPackageProviders($app): array
    {
        return [
            ImagesServiceProvider::class,
            ContentServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $connection = TestDatabase::connection();
        TestDatabase::assertSafe($connection['host'], $connection['database']);

        $app['config']->set('database.default', TestDatabase::driver());
        $app['config']->set('database.connections.'.TestDatabase::driver(), $connection);

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }
}
