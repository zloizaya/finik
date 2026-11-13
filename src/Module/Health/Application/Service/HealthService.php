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

namespace App\Module\Health\Application\Service;

use App\Module\Health\Domain\Service\HealthServiceInterface;
use Cycle\Database\DatabaseInterface;
use Throwable;

/**
 * Проверки liveness/readiness поверх Cycle DBAL.
 *
 * Запросы строятся квери-билдером Cycle DBAL (без raw SQL): служебная таблица
 * `migration` не является Cycle-сущностью, поэтому читается напрямую.
 */
final readonly class HealthService implements HealthServiceInterface
{
    /**
     * @param list<string> $migrationsDirectories
     */
    public function __construct(
        private DatabaseInterface $database,
        private string $migrationsTable = 'migration',
        private array $migrationsDirectories = [],
    ) {}

    public function checkHealth(): array
    {
        return [
            'status' => 'ok',
            'db' => $this->isDatabaseReachable() ? 'ok' : 'unavailable',
            'timestamp' => $this->timestamp(),
        ];
    }

    public function checkReadiness(): array
    {
        $reachable = $this->isDatabaseReachable();
        $applied = $reachable ? $this->appliedMigrationsCount() : 0;
        $latest = $reachable ? $this->latestAppliedMigration() : null;
        $total = $this->migrationsCount();
        $upToDate = $reachable && $total > 0 && $applied >= $total;

        return [
            'status' => $upToDate ? 'ok' : 'not_ready',
            'db' => $reachable ? 'ok' : 'unavailable',
            'migrations' => [
                'applied' => $applied,
                'total' => $total,
                'latest' => $latest,
            ],
            'timestamp' => $this->timestamp(),
        ];
    }

    private function isDatabaseReachable(): bool
    {
        try {
            $this->database->select()->from($this->migrationsTable)->count();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function appliedMigrationsCount(): int
    {
        return $this->database->select()->from($this->migrationsTable)->count();
    }

    private function latestAppliedMigration(): ?string
    {
        /** @var list<array{migration?: mixed}> $rows */
        $rows = $this->database
            ->select()
            ->from($this->migrationsTable)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->fetchAll();

        foreach ($rows as $row) {
            $value = $row['migration'] ?? null;

            return is_string($value) ? $value : null;
        }

        return null;
    }

    /** Количество файлов миграций во всех каталогах: столько должно быть применено. */
    private function migrationsCount(): int
    {
        $count = 0;

        foreach ($this->migrationsDirectories as $directory) {
            if ($directory === '' || !is_dir($directory)) {
                continue;
            }

            $files = glob(rtrim($directory, '/') . '/*.php');
            $count += $files === false ? 0 : count($files);
        }

        return $count;
    }

    private function timestamp(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
