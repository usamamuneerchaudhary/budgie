<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Slipway: CI pipeline for the budgie package
|--------------------------------------------------------------------------
|
| .github/workflows/slipway.yml is GENERATED from this file. Never edit it by hand.
| After changing this file run:
|
|   composer slipway:compile
|
| and commit both files. The slipway-guard job fails if they disagree.
|
*/

/*
 * The test stage installs the newest Laravel, Livewire and Filament. The older
 * stage runs the suite on the other majors composer.json allows. It works in a
 * copy of the repository, so the shared vendor/ cache keeps the newest versions.
 */
$testWith = static fn (string ...$constraints): string => implode("\n", [
    'dir="$(mktemp -d)"',
    'git checkout-index --all --prefix="$dir/"',
    'cd "$dir"',
    'composer update --no-interaction --no-progress --prefer-dist '.implode(' ', array_map(
        static fn (string $constraint): string => "--with '{$constraint}'",
        $constraints,
    )),
    'vendor/bin/pest',
]);

return [
    'name' => 'CI',

    'drivers' => [
        'github' => [
            'enabled' => true,
            'options' => [
                'pins' => [
                    'actions/cache' => '55cc8345863c7cc4c66a329aec7e433d2d1c52a9', // v6.1.0
                    'actions/checkout' => '3d3c42e5aac5ba805825da76410c181273ba90b1', // v7.0.1
                    'shivammathur/setup-php' => 'c91f2a269170e088f7ac26baf75b2ed61772ce8a', // v2.41.0
                ],
            ],
        ],
    ],

    'strict' => false,
    'guard' => true,

    'lockfile' => false,
    'artisan' => 'vendor/bin/testbench',

    'php' => ['8.3', '8.4', '8.5'],
    'node' => null,

    'triggers' => [
        'push' => ['main'],
        'tags' => [],
        'pull_request' => true,
        'schedule' => ['0 3 * * 1'],
        'manual' => true,
        'paths_ignore' => [],
    ],

    'concurrency' => ['cancel_superseded' => true],
    'timeouts' => ['default' => 15],
    'cache' => true,
    'env' => [],

    'stages' => [
        'quality' => ['pint', 'larastan', 'composer-validate', 'composer-audit', 'secret-scan'],

        'test' => [
            'matrix' => true,
            'steps' => ['pest' => ['prepare_env' => false]],
        ],

        'older' => [
            'parallel' => true,
            'php' => '8.3',
            // Laravel 11 no longer gets security fixes, so Composer may refuse to install it.
            'env' => ['COMPOSER_NO_BLOCKING' => '1', 'COMPOSER_NO_AUDIT' => '1'],
            'steps' => [
                [
                    'name' => 'Laravel 11, Livewire 3, Filament 4',
                    'run' => $testWith('laravel/framework:^11.0', 'livewire/livewire:^3.6', 'filament/filament:^4.0'),
                ],
                [
                    'name' => 'Laravel 12, Livewire 4, Filament 5',
                    'run' => $testWith('laravel/framework:^12.0', 'livewire/livewire:^4.0', 'filament/filament:^5.0'),
                ],
            ],
        ],
    ],

    'environments' => [],
    'policies' => [],
    'secrets' => [],
];
