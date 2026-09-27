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

namespace App\Module\Job\Domain\ValueObject;

/**
 * Итог одного прогона воркера: сколько задач выполнено, успешно и с ошибкой.
 */
final readonly class QueueProcessResult
{
    /**
     * @param list<string> $errors Сообщения об ошибках (по одной на неуспешную задачу).
     */
    public function __construct(
        public int $processed = 0,
        public int $succeeded = 0,
        public int $failed = 0,
        public array $errors = [],
    ) {
    }

    /**
     * @return array{processed: int, succeeded: int, failed: int, errors: list<string>}
     */
    public function toArray(): array
    {
        return [
            'processed' => $this->processed,
            'succeeded' => $this->succeeded,
            'failed' => $this->failed,
            'errors' => $this->errors,
        ];
    }
}
