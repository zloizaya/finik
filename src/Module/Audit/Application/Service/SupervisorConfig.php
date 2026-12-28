<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

namespace App\Module\Audit\Application\Service;

use function getenv;
use function is_string;
use function rtrim;
use function trim;

final readonly class SupervisorConfig
{
    public function __construct(
        public string $rpcUrl = 'http://127.0.0.1:9001/RPC2',
        public ?string $rpcUser = null,
        public ?string $rpcPass = null,
        public string $activityLog = '/var/log/supervisor/supervisord.log',
        public string $childLogDir = '/var/log/supervisor',
    ) {
    }

    public static function fromEnvironment(): self
    {
        $url = self::env('SUPERVISOR_RPC_URL')
            ?? self::env('dotenv:SUPERVISOR_RPC_URL')
            ?? 'http://127.0.0.1:9001/RPC2';

        return new self(
            rpcUrl: rtrim($url, '/'),
            rpcUser: self::env('SUPERVISOR_RPC_USER') ?? self::env('dotenv:SUPERVISOR_RPC_USER'),
            rpcPass: self::env('SUPERVISOR_RPC_PASS') ?? self::env('dotenv:SUPERVISOR_RPC_PASS'),
            activityLog: self::env('SUPERVISOR_ACTIVITY_LOG') ?? '/var/log/supervisor/supervisord.log',
            childLogDir: self::env('SUPERVISOR_CHILDLOG_DIR') ?? '/var/log/supervisor',
        );
    }

    private static function env(string $key): ?string
    {
        $directKey = $key;
        if (str_starts_with($key, 'dotenv:')) {
            $directKey = substr($key, 7);
        }

        $value = getenv($directKey);
        if (!is_string($value) || trim($value) === '') {
            $value = $_ENV[$directKey] ?? null;
        }
        if (!is_string($value) || trim($value) === '') {
            $value = $_SERVER[$directKey] ?? null;
        }

        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
