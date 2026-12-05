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

namespace App\Module\Uis\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Uis\Api\Presenter\UisCallLogPresenter;
use App\Module\Uis\Application\Service\UisCallServiceInterface;
use App\Module\Uis\Application\Service\UisSettingsServiceInterface;
use App\Module\Uis\Domain\Enum\UisCallDirection;
use App\Module\Uis\Domain\Enum\UisCallStatus;
use App\Module\Uis\Domain\Exception\UisNotConfiguredException;
use App\Module\Uis\Domain\Repository\UisCallLogRepositoryInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\Http\Status;

use function array_key_exists;
use function is_array;
use function is_numeric;
use function is_string;
use function trim;

final readonly class UisCallLogController
{
    public function __construct(
        private UisCallLogRepositoryInterface $calls,
        private UisCallServiceInterface $callService,
        private UisSettingsServiceInterface $settings,
        private CurrentUserIdHolder $currentUser,
        private UisCallLogPresenter $presenter,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/uis/call-logs',
        summary: 'Журнал звонков UIS',
        tags: ['Uis'],
        responses: [new OA\Response(response: 200, description: 'Список звонков')],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $filters = [];

        if (isset($query['direction']) && is_string($query['direction'])) {
            $direction = UisCallDirection::tryFrom(trim($query['direction']));
            if ($direction !== null) {
                $filters['direction'] = $direction->value;
            }
        }
        if (isset($query['status']) && is_string($query['status'])) {
            $status = UisCallStatus::tryFrom(trim($query['status']));
            if ($status !== null) {
                $filters['status'] = $status->value;
            }
        }
        if (isset($query['counterpartyId']) && is_numeric($query['counterpartyId'])) {
            $filters['counterpartyId'] = (int) $query['counterpartyId'];
        }
        if (isset($query['dealId']) && is_numeric($query['dealId'])) {
            $filters['dealId'] = (int) $query['dealId'];
        }
        if (isset($query['from']) && is_string($query['from'])) {
            try {
                $filters['from'] = new DateTimeImmutable($query['from']);
            } catch (Throwable) {
                // некорректная дата просто игнорируется
            }
        }
        if (isset($query['to']) && is_string($query['to'])) {
            try {
                $filters['to'] = new DateTimeImmutable($query['to']);
            } catch (Throwable) {
                // некорректная дата просто игнорируется
            }
        }

        $params = PaginationParams::fromQuery($query);
        $page = $this->calls->page($filters, $params);

        return $this->responseFactory->paginated($page, $this->presenter);
    }

    #[OA\Get(
        path: '/uis/me',
        summary: 'Внутренний номер текущего сотрудника',
        tags: ['Uis'],
        responses: [new OA\Response(response: 200, description: 'Номер сотрудника')],
    )]
    public function me(): ResponseInterface
    {
        $userId = $this->currentUser->get();
        $extension = $userId === null ? null : $this->settings->getEmployeeExtension($userId);

        return $this->responseFactory->success([
            'userId' => $userId,
            'extension' => $extension,
            'employee' => $extension === null ? null : 'sip/' . $extension,
            'configured' => $extension !== null,
        ]);
    }

    #[OA\Post(
        path: '/uis/callback',
        summary: 'Инициировать исходящий звонок через UIS',
        tags: ['Uis'],
        responses: [
            new OA\Response(response: 201, description: 'Звонок инициирован'),
            new OA\Response(response: 422, description: 'Нет внутреннего номера или ошибка UIS'),
        ],
    )]
    public function callback(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $toNumber = $data['toNumber'] ?? null;
        if (!is_string($toNumber) || trim($toNumber) === '') {
            return $this->responseFactory->fail('Field "toNumber" is required.', httpCode: 422);
        }

        $userId = $this->currentUser->get();
        $extension = $userId === null ? null : $this->settings->getEmployeeExtension($userId);
        if ($extension === null) {
            return $this->responseFactory->fail(
                'Для текущего пользователя не настроен внутренний номер UIS.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $dealId = null;
        if (array_key_exists('dealId', $data) && $data['dealId'] !== null && $data['dealId'] !== '') {
            if (!is_numeric($data['dealId'])) {
                return $this->responseFactory->fail('dealId must be an integer.', httpCode: 422);
            }
            $dealId = (int) $data['dealId'];
        }
        $counterpartyId = null;
        if (array_key_exists('counterpartyId', $data) && $data['counterpartyId'] !== null && $data['counterpartyId'] !== '') {
            if (!is_numeric($data['counterpartyId'])) {
                return $this->responseFactory->fail('counterpartyId must be an integer.', httpCode: 422);
            }
            $counterpartyId = (int) $data['counterpartyId'];
        }

        try {
            $call = $this->callService->initiateCallback($extension, trim($toNumber), $dealId, $counterpartyId);
        } catch (UisNotConfiguredException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (Throwable $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::BAD_GATEWAY);
        }

        return $this->responseFactory
            ->success($call, $this->presenter)
            ->withStatus(Status::CREATED);
    }
}
