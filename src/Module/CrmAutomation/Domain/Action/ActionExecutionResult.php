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

namespace App\Module\CrmAutomation\Domain\Action;

/**
 * Результат одного действия.
 *
 * `status` — success|failed|skipped. Ошибка одного действия не прерывает
 * выполнение остальных: движок собирает массив таких результатов и выводит
 * итог `partial`.
 */
final readonly class ActionExecutionResult
{
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    /**
     * @param array<array-key, mixed> $output
     * @param list<ActionExecutionResult> $nested
     */
    public function __construct(
        public string $type,
        public string $status,
        public array $output = [],
        public ?string $error = null,
        public int $durationMs = 0,
        public array $nested = [],
    ) {}

    public static function success(string $type, array $output = [], int $durationMs = 0): self
    {
        return new self($type, self::STATUS_SUCCESS, $output, null, $durationMs);
    }

    public static function failed(string $type, string $error, int $durationMs = 0): self
    {
        return new self($type, self::STATUS_FAILED, [], $error, $durationMs);
    }

    public static function skipped(string $type, string $reason, int $durationMs = 0): self
    {
        return new self($type, self::STATUS_SKIPPED, ['reason' => $reason], null, $durationMs);
    }

    /**
     * @param list<ActionExecutionResult> $nested
     */
    public function withNested(array $nested): self
    {
        return new self($this->type, $this->status, $this->output, $this->error, $this->durationMs, $nested);
    }

    /**
     * @return array{type: string, status: string, error: string|null, durationMs: int, output: array<array-key, mixed>, nested?: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        $result = [
            'type' => $this->type,
            'status' => $this->status,
            'error' => $this->error,
            'durationMs' => $this->durationMs,
            'output' => $this->output,
        ];

        if ($this->nested !== []) {
            $result['nested'] = array_map(
                static fn(self $item): array => $item->toArray(),
                $this->nested,
            );
        }

        return $result;
    }
}
