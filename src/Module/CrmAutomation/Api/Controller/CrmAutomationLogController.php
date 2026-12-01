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

namespace App\Module\CrmAutomation\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\CrmAutomation\Api\Presenter\CrmAutomationLogPresenter;
use App\Module\CrmAutomation\Api\Presenter\CrmAutomationWebhookDeliveryPresenter;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationLogStatus;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationLogRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationWebhookDeliveryRepositoryInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

use function array_map;

/**
 * Журнал срабатываний правил и webhook-доставок.
 *
 * Список — сначала новые (id DESC). Детали содержат `actionsResult` и все
 * попытки доставки webhook с замаскированными секретами заголовков.
 */
final readonly class CrmAutomationLogController
{
    public function __construct(
        private CrmAutomationLogRepositoryInterface $logRepository,
        private CrmAutomationWebhookDeliveryRepositoryInterface $deliveryRepository,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {}

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate(
            $query,
            [
                'ruleId' => [new Integer(min: 1, skipOnEmpty: true)],
                'entity' => [new In(CrmAutomationEntity::values(), skipOnEmpty: true)],
                'entityId' => [new Integer(min: 1, skipOnEmpty: true)],
                'status' => [new In(CrmAutomationLogStatus::values(), skipOnEmpty: true)],
                'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
                'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            ] + PaginationParams::rules(),
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = isset($query['from']) && $query['from'] !== ''
            ? $this->parseDate((string) $query['from'])
            : null;
        $to = isset($query['to']) && $query['to'] !== ''
            ? $this->parseDate((string) $query['to'])->setTime(23, 59, 59)
            : null;

        $page = $this->logRepository->findAll(
            ruleId: isset($query['ruleId']) ? (int) $query['ruleId'] : null,
            entity: isset($query['entity']) ? (string) $query['entity'] : null,
            entityId: isset($query['entityId']) ? (int) $query['entityId'] : null,
            status: isset($query['status']) ? (string) $query['status'] : null,
            from: $from,
            to: $to,
            params: PaginationParams::fromQuery($query),
        );

        return $this->responseFactory->paginated($page, new CrmAutomationLogPresenter());
    }

    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $log = $this->logRepository->findById($id);
        if ($log === null) {
            return $this->responseFactory->notFound('Automation log not found.');
        }

        $presenter = new CrmAutomationLogPresenter();
        $deliveryPresenter = new CrmAutomationWebhookDeliveryPresenter();

        return $this->responseFactory->success([
            ...$presenter->present($log),
            'webhookDeliveries' => array_map(
                static fn($delivery): array => $deliveryPresenter->present($delivery),
                $this->deliveryRepository->findByLogId($id),
            ),
        ]);
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed === false ? new DateTimeImmutable('today') : $parsed;
    }
}
