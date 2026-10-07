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

namespace App\Module\Auth\Api\Middleware;

use App\Api\Shared\ResponseFactory;
use App\Module\Project\Domain\Service\ProjectAccessServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\CurrentRoute;

use function in_array;
use function is_string;
use function str_starts_with;

final readonly class AccessControlMiddleware implements MiddlewareInterface
{
    /**
     * Маршруты, доступные без токена.
     *
     * @var list<string>
     */
    private const PUBLIC_ROUTES = [
        'app/index',
        'health/index',
        'health/ready',
        'auth/token/create',
        'swagger/index',
        'swagger/json',
        // Внешнее согласование (этап N3): токен в URL удостоверяет заявку и
        // согласующего; webhook-секреты проверяются самим контроллером.
        'external-approval/view',
        'external-approval/approve',
        'external-approval/reject',
        'webhook/telegram',
        'webhook/max',
    ];

    /**
     * Маршруты, доступные любому аутентифицированному пользователю (без проверки RBAC).
     *
     * @var list<string>
     */
    private const AUTHENTICATED_ROUTES = [
        'auth/me',
        'auth/me/update',
        'auth/token/revoke',
        // Личный inbox: уведомления фильтруются по userId в самом запросе,
        // поэтому грант на маршрут не нужен.
        'notification/index',
        'notification/view',
        'notification/read',
        'notification/read-all',
        'notification/unread-count',
        'notification/retry',
        'notification/delete',
    ];

    /**
     * Маршруты, обращающиеся к конкретному объекту по {id}: имя маршрута => тип ресурса.
     * Для них проверяется объектное ограничение ролей (списки walletIds/budgetIds/projectIds).
     *
     * @var array<string, 'wallet'|'budget'|'project'>
     */
    private const OBJECT_ROUTES = [
        'wallet/view' => 'wallet',
        'wallet/rename' => 'wallet',
        'wallet/activate' => 'wallet',
        'wallet/deactivate' => 'wallet',
        'wallet/delete' => 'wallet',
        'wallet/restore' => 'wallet',
        'wallet/balance' => 'wallet',
        'budget/view' => 'budget',
        'budget/update' => 'budget',
        'budget/delete' => 'budget',
        'budget/restore' => 'budget',
        'budget/usage' => 'budget',
        'budget/plan' => 'budget',
        'budget/plan/update' => 'budget',
        'budget/plan/delete' => 'budget',
        'budget/plan-vs-fact' => 'budget',
        // Проекты (Этап N1): член команды видит только свои проекты.
        'project/view' => 'project',
        'project/update' => 'project',
        'project/delete' => 'project',
        'project/restore' => 'project',
        'project/plan-vs-fact' => 'project',
        'project/members' => 'project',
        'project/member-create' => 'project',
        'project/member-delete' => 'project',
    ];

    public function __construct(
        private RbacServiceInterface $rbacService,
        private ResponseFactory $responseFactory,
        private CurrentRoute $currentRoute,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $routeName = $this->currentRoute->getName();

        if ($routeName === null || in_array($routeName, self::PUBLIC_ROUTES, true)) {
            return $handler->handle($request);
        }

        $userId = $request->getAttribute('userId');
        if (!is_string($userId) || $userId === '') {
            return $this->responseFactory->fail(
                'Authentication required.',
                httpCode: Status::UNAUTHORIZED,
            );
        }

        if (in_array($routeName, self::AUTHENTICATED_ROUTES, true)) {
            return $handler->handle($request);
        }

        if (!$this->rbacService->userHasPermission($userId, $routeName)) {
            return $this->responseFactory->fail(
                'Forbidden.',
                httpCode: Status::FORBIDDEN,
            );
        }

        $allowedWalletIds = null;
        $allowedBudgetIds = null;
        $allowedProjectIds = null;

        if (
            isset(self::OBJECT_ROUTES[$routeName])
            || str_starts_with($routeName, 'wallet/')
            || str_starts_with($routeName, 'budget/')
            || str_starts_with($routeName, 'transaction/')
            || str_starts_with($routeName, 'project/')
        ) {
            $allowedWalletIds = $this->rbacService->getAllowedResourceIds($userId, 'wallet');
            $allowedBudgetIds = $this->rbacService->getAllowedResourceIds($userId, 'budget');
            $allowedProjectIds = $this->rbacService->getAllowedResourceIds($userId, ProjectAccessServiceInterface::RESOURCE_TYPE);

            $resourceType = self::OBJECT_ROUTES[$routeName] ?? null;
            if ($resourceType !== null) {
                $id = (int) $this->currentRoute->getArgument('id');
                $allowedIds = match ($resourceType) {
                    'wallet' => $allowedWalletIds,
                    'budget' => $allowedBudgetIds,
                    'project' => $allowedProjectIds,
                };
                if ($allowedIds !== null && !in_array($id, $allowedIds, true)) {
                    return $this->responseFactory->fail(
                        'Forbidden.',
                        httpCode: Status::FORBIDDEN,
                    );
                }
            }
        }

        $request = $request
            ->withAttribute('allowedWalletIds', $allowedWalletIds)
            ->withAttribute('allowedBudgetIds', $allowedBudgetIds)
            ->withAttribute('allowedProjectIds', $allowedProjectIds);

        return $handler->handle($request);
    }
}