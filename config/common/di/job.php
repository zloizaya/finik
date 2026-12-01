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

use App\Module\Job\Application\Handler\BankStatementSyncJobHandler;
use App\Module\Job\Application\Handler\CrmAutomationRunJobHandler;
use App\Module\Job\Application\Handler\CurrencyImportCbrJobHandler;
use App\Module\Job\Application\Handler\InvoiceOverdueDetectionJobHandler;
use App\Module\Job\Application\Handler\JobHandlerRegistry;
use App\Module\Job\Application\Handler\NotificationProcessJobHandler;
use App\Module\Job\Application\Handler\PdfGenerateJobHandler;
use App\Module\Job\Application\Handler\RecurringRunJobHandler;
use App\Module\Job\Application\Service\JobService;
use App\Shared\Module\ModuleStateInterface;
use App\Module\Job\Domain\Repository\JobRepositoryInterface;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use App\Module\Job\Domain\Service\JobServiceInterface;
use App\Module\Job\Infrastructure\Repository\CycleJobRepository;
use Psr\Container\ContainerInterface;

return [
    JobRepositoryInterface::class => CycleJobRepository::class,
    JobServiceInterface::class => JobService::class,

    /**
     * Очередь использует собственный набор обработчиков вместо `yiisoft/queue`
     * (у пакета нет стабильного релиза), поэтому реестр собирается явно.
     * Новый тип задачи = новый обработчик + строка в этом списке.
     */
    JobHandlerRegistry::class => static function (ContainerInterface $container): JobHandlerRegistry {
        /** @var list<JobHandlerInterface> $handlers */
        $handlers = [
            $container->get(BankStatementSyncJobHandler::class),
            $container->get(RecurringRunJobHandler::class),
            $container->get(NotificationProcessJobHandler::class),
            $container->get(PdfGenerateJobHandler::class),
            $container->get(CurrencyImportCbrJobHandler::class),
            $container->get(InvoiceOverdueDetectionJobHandler::class),
            $container->get(CrmAutomationRunJobHandler::class),
        ];

        return new JobHandlerRegistry($handlers, $container->get(ModuleStateInterface::class));
    },
];
