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
use App\Module\LegalEntity\Domain\Service\LegalEntityAccessServiceInterface;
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
        'external-approval/view',
        'external-approval/approve',
        'external-approval/reject',
        // OAuth callback Imbox: браузер возвращается от amoCRM без Bearer,
        // доступ защищён одноразовым state (проверка в сервисе).
        'imbox/amocrm/oauth/callback',
        'webhook/telegram',
        'webhook/max',
        // Бот мессенджера: доступ определяется секретом в URL/заголовке,
        // а не пользователем Finik (проверку делает BotWebhookController).
        'bot/webhook',
        // Webhook банка: доступ определяется секретом в URL
        // (проверку делает BankWebhookController).
        'bank/webhook',
        // Webhook CRM: доступ определяется секретом в URL и подписью провайдера
        // (проверку делает CrmWebhookController).
        'crm/webhook',
        // Webhook Salebot: доступ определяется токеном в URL
        // (проверку делает SalebotWebhookController).
        'salebot/webhook',
        'uis/webhook',
        'wazzup/webhook',
    ];

    /**
     * Маршруты, доступные любому аутентифицированному пользователю (без проверки RBAC).
     *
     * @var list<string>
     */
    private const AUTHENTICATED_ROUTES = [
        'auth/me',
        'auth/me/update',
        'auth/me/password',
        'module/index',
        'auth/token/revoke',
        'notification/index',
        'notification/view',
        'notification/read',
        'notification/read-all',
        'notification/unread-count',
        'notification/retry',
        'notification/delete',
        // Привязка аккаунта сотрудника к мессенджеру — без роли RBAC:
        // код привязки получает любой аутентифицированный пользователь.
        'bot/link-code',
        'bot/link-delete',
    ];

    /**
     * Маршруты, обращающиеся к конкретному объекту по {id}: имя маршрута => тип ресурса.
     * Для них проверяется объектное ограничение ролей (списки walletIds/budgetIds/projectIds).
     *
     * @var array<string, 'wallet'|'budget'|'project'|'legal-entity'>
     */
    /**
     * Маршруты, для которых RBAC проверяется по другому имени права.
     * Предпросмотр источника календаря относится к операции синхронизации
     * и требует права `payroll-calendar/sync`.
     *
     * @var array<string, string>
     */
    private const ROUTE_PERMISSION_OVERRIDES = [
        'payroll-calendar/source-preview' => 'payroll-calendar/sync',
        'wazzup/message' => 'imbox/conversation/status',
        'audit/supervisor-processes' => 'audit/supervisor-view',
        'audit/supervisor-log' => 'audit/supervisor-view',
        'audit/supervisor-process-log' => 'audit/supervisor-view',
    ];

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
        'project/view' => 'project',
        'project/update' => 'project',
        'project/delete' => 'project',
        'project/restore' => 'project',
        'project/plan-vs-fact' => 'project',
        'project/members' => 'project',
        'project/member-create' => 'project',
        'project/member-delete' => 'project',
        'legal-entity/view' => 'legal-entity',
        'legal-entity/update' => 'legal-entity',
        'legal-entity/delete' => 'legal-entity',
        'legal-entity/consolidated-report' => 'legal-entity',
        'legal-entity/access-list' => 'legal-entity',
        'legal-entity/access-create' => 'legal-entity',
        'legal-entity/access-delete' => 'legal-entity',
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

        // безымянный роут — ошибка конфигурации, а не «пропуск».
        // Раньше null-имя молча пускало запрос мимо RBAC (fail-open).
        if ($routeName === null) {
            return $this->responseFactory->fail(
                'Route is not protected.',
                httpCode: Status::INTERNAL_SERVER_ERROR,
            );
        }

        if (in_array($routeName, self::PUBLIC_ROUTES, true)) {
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

        $permissionName = self::ROUTE_PERMISSION_OVERRIDES[$routeName] ?? $routeName;
        if (!$this->rbacService->userHasPermission($userId, $permissionName)) {
            return $this->responseFactory->fail(
                'Forbidden.',
                httpCode: Status::FORBIDDEN,
            );
        }

        // Группа компаний: вычисляется безусловно после RBAC —
        // фильтрацией списков/отчётов занимаются контроллеры, admin
        // не ходит в БД (getAllowedResourceIds возвращает null сразу).
        $allowedLegalEntityIds = $this->rbacService->getAllowedResourceIds(
            $userId,
            LegalEntityAccessServiceInterface::RESOURCE_TYPE,
        );

        // Явный фильтр ?legalEntityId= вне области доступа → 403 централизованно.
        $legalEntityIdParam = $request->getQueryParams()['legalEntityId'] ?? null;
        if (
            $legalEntityIdParam !== null
            && $legalEntityIdParam !== ''
            && $allowedLegalEntityIds !== null
            && !in_array((int) $legalEntityIdParam, $allowedLegalEntityIds, true)
        ) {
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
            || str_starts_with($routeName, 'assistant/')
            || str_starts_with($routeName, 'invoice/')
            || str_starts_with($routeName, 'contract/')
            || str_starts_with($routeName, 'scheduled-payment/')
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
                    'legal-entity' => $allowedLegalEntityIds,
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
            ->withAttribute('allowedProjectIds', $allowedProjectIds)
            ->withAttribute('allowedLegalEntityIds', $allowedLegalEntityIds);

        return $handler->handle($request);
    }
}