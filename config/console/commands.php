<?php

declare(strict_types=1);

/**
 * Console commands: core commands plus commands shipped by installed packages.
 *
 * `commands.core.php` is edited by hand. `commands.generated.php` is produced by
 * `bin/finik-modules generate` and must not be edited manually.
 */
return array_merge(
    require __DIR__ . '/commands.core.php',
    require __DIR__ . '/commands.generated.php',
);
