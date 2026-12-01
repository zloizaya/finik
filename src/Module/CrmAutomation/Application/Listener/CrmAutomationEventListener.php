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

namespace App\Module\CrmAutomation\Application\Listener;

use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobServiceInterface;
use App\Shared\Event\AutomationEvent;
use App\Shared\Module\RequiresModule;
use Psr\Log\LoggerInterface;
use Throwable;

use function sprintf;

/**
 * Приём доменных событий автоматизации.
 *
 * Слушатель ничего не исполняет: только ставит `crm:automation:run` в очередь
 * (3 попытки, экспоненциальный backoff очереди). Ошибка постановки не должна
 * ломать основной запрос — она логируется. Движок правил — `CrmAutomationExecutionService`.
 */
#[RequiresModule('crm-automation')]
final readonly class CrmAutomationEventListener
{
    public function __construct(
        private JobServiceInterface $jobService,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(AutomationEvent $event): void
    {
        try {
            $this->jobService->enqueue(
                JobType::CrmAutomationRun,
                [
                    'entity' => $event->getEntity(),
                    'event' => $event->getEvent(),
                    'entityId' => $event->getEntityId(),
                    'legalEntityId' => $event->getLegalEntityId(),
                    'before' => $event->getBefore(),
                    'after' => $event->getAfter(),
                    'eventVersion' => $event->getEventVersion(),
                    'occurredAt' => $event->getOccurredAt()->format(DATE_ATOM),
                    'idempotencyKey' => $event->dedupeKey(),
                    'causationChain' => $event->getCausationChain(),
                ],
                maxAttempts: 3,
            );
        } catch (Throwable $exception) {
            $this->logger->error(sprintf(
                'Failed to enqueue CRM automation job for %s#%d (%s).',
                $event->getEntity(),
                $event->getEntityId(),
                $event->getEvent(),
            ), [
                'exception' => $exception,
            ]);
        }
    }
}
