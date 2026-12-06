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

namespace App\Module\Crm\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Crm\Api\Presenter\CrmEventPresenter;
use App\Module\Crm\Application\Service\CrmProviderRegistry;
use App\Module\Crm\Domain\Enum\CrmEventStatus;
use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Exception\CrmInvalidSettingException;
use App\Module\Crm\Domain\Exception\CrmProviderNotFoundException;
use App\Module\Crm\Domain\Repository\CrmEventRepositoryInterface;
use App\Module\Crm\Domain\Service\CrmSettingsServiceInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Exception\SettingInvalidValueException;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

/**
 * Настройки и журнал CRM-интеграции (только admin, кроме журнала контрагента).
 */
final readonly class CrmController
{
    public function __construct(
        private CrmProviderRegistry $providers,
        private CrmSettingsServiceInterface $settings,
        private SettingsServiceInterface $generalSettings,
        private CrmEventRepositoryInterface $events,
        private CounterpartyRepositoryInterface $counterparties,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/crm/events',
        summary: 'Журнал CRM-событий',
        tags: ['Crm'],
        parameters: [
            new OA\Parameter(name: 'provider', in: 'query', schema: new OA\Schema(type: 'string', enum: ['amocrm', 'bitrix24'])),
            new OA\Parameter(name: 'eventType', in: 'query', schema: new OA\Schema(type: 'string', enum: ['deal_won', 'deal_lost', 'deal_stage_changed'])),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['received', 'processed', 'skipped', 'failed'])),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница событий'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $rules = [
            ...PaginationParams::rules(),
            'provider' => [new In(CrmProvider::values(), skipOnEmpty: true)],
            'eventType' => [new In(CrmEventType::values(), skipOnEmpty: true)],
            'status' => [new In(CrmEventStatus::values(), skipOnEmpty: true)],
        ];

        $result = $this->validator->validate($query, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->events->findPage(
            PaginationParams::fromQuery($query),
            $this->queryString($query, 'provider'),
            $this->queryString($query, 'eventType'),
            $this->queryString($query, 'status'),
        );

        return $this->responseFactory->paginated($page, new CrmEventPresenter());
    }

    #[OA\Get(
        path: '/crm/providers',
        summary: 'Список CRM-провайдеров и их настройки',
        tags: ['Crm'],
        responses: [
            new OA\Response(response: 200, description: 'Список провайдеров'),
        ],
    )]
    public function providers(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->success($this->providersState());
    }

    #[OA\Get(
        path: '/crm/webhook-url/{provider}',
        summary: 'Базовый URL webhook\'а для провайдера',
        tags: ['Crm'],
        parameters: [
            new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['amocrm', 'bitrix24'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Путь webhook\'а'),
            new OA\Response(response: 404, description: 'Неизвестный провайдер', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function webhookUrl(#[RouteArgument] string $provider): ResponseInterface
    {
        if (!$this->providers->has($provider)) {
            return $this->responseFactory->notFound('Unknown CRM provider: ' . $provider . '.');
        }

        $driver = $this->providers->get($provider);

        return $this->responseFactory->success([
            'provider' => $driver->getCode(),
            'displayName' => $driver->getDisplayName(),
            'webhookConfigured' => $this->settings->hasWebhookSecret(CrmProvider::from($driver->getCode())),
            'path' => '/crm/webhook/' . $driver->getCode() . '/{secret}',
        ]);
    }

    #[OA\Patch(
        path: '/crm/settings',
        summary: 'Изменение настроек CRM',
        description: 'Меняются только переданные поля. `enabled`, `webhookSecret`, `generateSecret` '
            . 'требуют `provider`. Пустой `webhookSecret` удаляет секрет. '
            . '`managersSeeOnlyOwnDeals` управляет видимостью чужих сделок для роли manager.',
        tags: ['Crm'],
        responses: [
            new OA\Response(response: 200, description: 'Настройки после изменения'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            return $this->responseFactory->fail('Request body must be a JSON object.');
        }

        /** @var array<string, mixed> $data */
        $rules = [
            'provider' => [new In(CrmProvider::values(), skipOnEmpty: true)],
            'enabled' => [new BooleanValue(skipOnEmpty: true)],
            'webhookSecret' => [new StringValue(skipOnEmpty: true)],
            'generateSecret' => [new BooleanValue(skipOnEmpty: true)],
            'defaultDueDays' => [new Integer(min: 0, max: CrmSettingsServiceInterface::MAX_DUE_DAYS, skipOnEmpty: true)],
            'defaultWalletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'handleStageChanged' => [new BooleanValue(skipOnEmpty: true)],
            'managersSeeOnlyOwnDeals' => [new BooleanValue(skipOnEmpty: true)],
        ];

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $provider = $this->queryString($data, 'provider');
        $needsProvider = array_key_exists('enabled', $data)
            || array_key_exists('webhookSecret', $data)
            || array_key_exists('generateSecret', $data);

        if ($needsProvider && $provider === null) {
            return $this->responseFactory->fail(
                'Parameter "provider" is required for enabled/webhookSecret/generateSecret.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $generatedSecret = null;

        try {
            if ($provider !== null) {
                $crmProvider = CrmProvider::from($provider);

                if (array_key_exists('enabled', $data)) {
                    $this->settings->setEnabled($crmProvider, $this->toBool($data['enabled']));
                }

                if (array_key_exists('webhookSecret', $data)) {
                    $value = $data['webhookSecret'];
                    $this->settings->setWebhookSecret(
                        $crmProvider,
                        $value === null || $value === '' ? null : (string) $value,
                    );
                }

                if ($this->toBool($data['generateSecret'] ?? false)) {
                    $generatedSecret = $this->settings->generateWebhookSecret($crmProvider);
                }
            }

            if (array_key_exists('defaultDueDays', $data)) {
                $this->settings->setDefaultDueDays((int) $data['defaultDueDays']);
            }

            if (array_key_exists('defaultWalletId', $data)) {
                $walletId = $data['defaultWalletId'];
                $this->settings->setDefaultWalletId($walletId === null || $walletId === '' ? null : (int) $walletId);
            }

            if (array_key_exists('handleStageChanged', $data)) {
                $this->settings->setStageChangeTrackingEnabled($this->toBool($data['handleStageChanged']));
            }

            if (array_key_exists('managersSeeOnlyOwnDeals', $data)) {
                $this->generalSettings->set(
                    SettingKey::CrmManagersSeeOnlyOwnDeals->value,
                    $this->toBool($data['managersSeeOnlyOwnDeals']) ? '1' : '0',
                );
            }
        } catch (CrmInvalidSettingException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (SettingInvalidValueException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (CrmProviderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        $state = $this->providersState();
        if ($generatedSecret !== null) {
            $state['webhookSecret'] = $generatedSecret;
        }

        return $this->responseFactory->success($state);
    }

    #[OA\Get(
        path: '/counterparties/{id}/crm-events',
        summary: 'CRM-события контрагента',
        tags: ['Crm'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список событий контрагента'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function counterpartyEvents(#[RouteArgument] int $id): ResponseInterface
    {
        if ($this->counterparties->findById($id) === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $presenter = new CrmEventPresenter();
        $items = [];
        foreach ($this->events->findByCounterparty($id) as $event) {
            $items[] = $presenter->present($event);
        }

        return $this->responseFactory->success([
            'items' => $items,
            'total' => count($items),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function providersState(): array
    {
        $providers = [];
        foreach ($this->providers->all() as $driver) {
            $provider = CrmProvider::from($driver->getCode());
            $providers[] = [
                'code' => $provider->value,
                'displayName' => $driver->getDisplayName(),
                'enabled' => $this->settings->isEnabled($provider),
                'webhookConfigured' => $this->settings->hasWebhookSecret($provider),
                'instructions' => $driver->getSetupInstructions(),
                'path' => '/crm/webhook/' . $provider->value . '/{secret}',
            ];
        }

        return [
            'providers' => $providers,
            'defaultDueDays' => $this->settings->getDefaultDueDays(),
            'defaultWalletId' => $this->settings->getDefaultWalletId(),
            'handleStageChanged' => $this->settings->isStageChangeTrackingEnabled(),
            'managersSeeOnlyOwnDeals' => (string) $this->generalSettings->get(
                SettingKey::CrmManagersSeeOnlyOwnDeals->value,
            ) === '1',
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function queryString(array $data, string $key): ?string
    {
        if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
            return null;
        }

        return (string) $data[$key];
    }

    private function toBool(mixed $value): bool
    {
        return $value === true || $value === '1' || $value === 1 || $value === 'true';
    }
}
