<?php

declare(strict_types=1);

use Illuminate\Routing\Router;
use Studeo\Content\Http\ContentRoutes;

ContentRoutes::register(app(Router::class));
