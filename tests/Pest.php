<?php

declare(strict_types=1);

use Studeo\Content\Tests\BaseTestCase;
use Studeo\Content\Tests\HttpApiTestCase;
use Studeo\Content\Tests\TestCase;

require_once __DIR__.'/Support/DatabaseAssertions.php';

uses(TestCase::class)->in('Feature', 'Unit');
uses(HttpApiTestCase::class)->in('HttpApi');
uses(BaseTestCase::class)->in('Schema');
