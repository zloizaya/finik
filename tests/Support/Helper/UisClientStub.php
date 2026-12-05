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
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Support\Helper;

use App\Module\Uis\Application\Service\UisClientInterface;
use App\Module\Uis\Domain\Exception\UisApiException;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_file;
use function json_decode;
use function json_encode;
use function mkdir;
use function unlink;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Заглушка UIS Call API для функциональных тестов.
 *
 * Серверная копия в APP_ENV=test читает конфиг из
 * tests/_output/uis-stub.json, а Cest-ы пишут его через {@see self::configure()}.
 */
final class UisClientStub implements UisClientInterface
{
    public function __construct(
        private readonly string $filePath = '',
    ) {
    }

    public function call(string $method, array $params = []): array
    {
        $config = $this->load();

        return is_array($config['call'] ?? null) ? $config['call'] : [];
    }

    public function checkConnection(): array
    {
        $config = $this->load();
        $employees = $config['employees'] ?? [];

        return is_array($employees) ? $employees : [];
    }

    public function startEmployeeCall(string $employee, string $phone): array
    {
        $config = $this->load();
        if (($config['fail'] ?? false) === true) {
            throw UisApiException::forStatus(500, 'stub failure');
        }

        $result = $config['startCall'] ?? null;

        return is_array($result)
            ? $result
            : ['call_session_id' => 'stub-' . $employee . '-' . $phone];
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function configure(array $config): void
    {
        $path = (new self())->path();
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents(
            $path,
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    public static function clear(): void
    {
        $path = (new self())->path();
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(): array
    {
        if (!is_file($this->path())) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($this->path()), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function path(): string
    {
        return $this->filePath !== '' ? $this->filePath : dirname(__DIR__, 2) . '/_output/uis-stub.json';
    }
}
