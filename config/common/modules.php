<?php

declare(strict_types=1);

/**
 * Module registry: core modules plus build-time installed package modules.
 *
 * `core.php` is edited by hand. `generated.php` is produced by
 * `bin/finik-modules generate` from package manifests and must not be edited manually.
 */
return array_merge(
    require __DIR__ . '/../modules/core.php',
    require __DIR__ . '/../modules/generated.php',
);
