<?php

declare(strict_types=1);

namespace Studeo\Content\Tests;

abstract class HttpApiTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('content.routes.enabled', true);
    }
}
