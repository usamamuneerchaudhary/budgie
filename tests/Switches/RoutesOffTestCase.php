<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Switches;

use Usamamuneerchaudhary\Budgie\Tests\TestCase;

abstract class RoutesOffTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('budgie.watch.routes', false);
    }
}
