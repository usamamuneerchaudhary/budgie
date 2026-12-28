<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Switches;

use Usamamuneerchaudhary\Budgie\Tests\TestCase;

abstract class DisabledTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('budgie.enabled', false);
    }
}
