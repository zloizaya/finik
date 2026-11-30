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

namespace App\Module\Job\Application\Handler;

use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use App\Module\Notification\Domain\Service\NotificationProcessorInterface;

/**
 * Доставка отложенных уведомлений.
 *
 * Payload: `{limit: int}` (необязательно, по умолчанию 100 — как у
 * `notification:process`). Идемпотентно: обрабатываются только записи pending.
 */
#[\App\Shared\Module\RequiresModule('notification')]
final readonly class NotificationProcessJobHandler implements JobHandlerInterface
{
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 1000;

    public function __construct(
        private NotificationProcessorInterface $processor,
    ) {
    }

    public function getType(): JobType
    {
        return JobType::NotificationProcess;
    }

    public function handle(array $payload): array
    {
        $limit = (int) ($payload['limit'] ?? self::DEFAULT_LIMIT);
        $limit = max(1, min($limit, self::MAX_LIMIT));

        $result = $this->processor->process($limit);

        return [
            'limit' => $limit,
            'processed' => $result->processed,
            'sent' => $result->sent,
            'failed' => $result->failed,
        ];
    }
}
