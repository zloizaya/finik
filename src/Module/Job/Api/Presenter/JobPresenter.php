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

namespace App\Module\Job\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Job\Domain\Entity\Job;

/**
 * @implements PresenterInterface<Job>
 */
final readonly class JobPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof Job) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'type' => $value->getType()->value,
            'status' => $value->getStatus()->value,
            'payload' => $value->getPayload(),
            'result' => $value->getResult(),
            'error' => $value->getError(),
            'attempts' => $value->getAttempts(),
            'maxAttempts' => $value->getMaxAttempts(),
            'availableAt' => $value->getAvailableAt()->format('Y-m-d H:i:s'),
            'startedAt' => $value->getStartedAt()?->format('Y-m-d H:i:s'),
            'finishedAt' => $value->getFinishedAt()?->format('Y-m-d H:i:s'),
            'createdAt' => $value->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }
}
