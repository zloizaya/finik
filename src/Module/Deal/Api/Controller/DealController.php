<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealPresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Service\DealAccessServiceInterface;
use App\Module\Deal\Domain\Service\DealAutomationServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function count;
use function is_array;

final readonly class DealController
{
    private const CREATE_FIELDS = [
        'title',
        'pipelineId',
        'stageId',
        'amount',
        'currency',
        'description',
        'typeId',
        'counterpartyId',
        'responsibleId',
        'projectId',
        'contractId',
        'legalEntityId',
        'contactId',
        'warehouseId',
        'dueDate',
        'externalId',
        'tags',
        'customFields',
    ];

    private const UPDATE_FIELDS = [
        'title',
        'pipelineId',
        'stageId',
        'amount',
        'currency',
        'description',
        'typeId',
        'counterpartyId',
        'responsibleId',
        'projectId',
        'contractId',
        'legalEntityId',
        'contactId',
        'warehouseId',
        'dueDate',
        'externalId',
        'tags',
        'automationPaused',
        'customFields',
    ];

    private const ID_FIELDS = [
        'pipelineId',
        'stageId',
        'typeId',
        'counterpartyId',
        'responsibleId',
        'projectId',
        'contractId',
        'contactId',
        'warehouseId',
    ];

    public function __construct(
        private DealServiceInterface $service,
        private DealAccessServiceInterface $dealAccess,
        private DealAutomationServiceInterface $automationService,
        private SettingsServiceInterface $settings,
        private RbacServiceInterface $rbacService,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealPresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deals',
        summary: 'Список сделок',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}. '
            . 'Фильтры: pipelineId, stageId, typeId, tagId, responsibleId/responsibleUserId, '
            . 'contactId (основной контакт сделки, deals.contact_id), '
            . 'fresh=1 (updated_at за 30 дней), updatedFrom=Y-m-d, mine=1 (текущий пользователь).',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Страница сделок'),
            new OA\Response(response: 422, description: 'Ошибка валидации query'),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = DealInput::normalize($request->getQueryParams());

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'pipelineId' => [new Integer(min: 1, skipOnEmpty: true)],
            'stageId' => [new Integer(min: 1, skipOnEmpty: true)],
            'typeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'tagId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleUserId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contactId' => [new Integer(min: 1, skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(DealStatus::values(), skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'includeDeleted' => [new In(['true', 'false'], skipOnEmpty: true)],
            'fresh' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
            'mine' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
            'updatedFrom' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $status = isset($query['status']) ? DealStatus::tryFrom((string) $query['status']) : null;
        $responsibleId = $this->resolveResponsibleId($query);

        $page = $this->service->findPage(
            PaginationParams::fromQuery($query),
            isset($query['pipelineId']) ? (int) $query['pipelineId'] : null,
            isset($query['stageId']) ? (int) $query['stageId'] : null,
            isset($query['typeId']) ? (int) $query['typeId'] : null,
            isset($query['tagId']) ? (int) $query['tagId'] : null,
            $responsibleId,
            isset($query['counterpartyId']) ? (int) $query['counterpartyId'] : null,
            $status,
            isset($query['search']) ? (string) $query['search'] : null,
            ($query['includeDeleted'] ?? 'false') === 'true',
            isset($query['legalEntityId']) ? (int) $query['legalEntityId'] : null,
            DealInput::updatedFrom($query),
            isset($query['contactId']) ? (int) $query['contactId'] : null,
        );

        return $this->responseFactory->paginated($page, $this->presenter);
    }

    #[OA\Post(
        path: '/deals',
        summary: 'Создать сделку',
        description: 'Опциональный customFields — карта {code: value}; при создании проверяются '
            . 'обязательные активные пользовательские поля и применяются их значения по умолчанию.',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 201, description: 'Сделка создана'),
            new OA\Response(response: 403, description: 'externalId доступен только admin'),
            new OA\Response(response: 422, description: 'Ошибка валидации, неизвестная воронка/стадия/валюта'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        $result = $this->validator->validate($data, [
            'title' => [new Required(), new StringValue(), new Length(max: 255)],
            'pipelineId' => [new Required(), new Integer(min: 1)],
            'stageId' => [new Integer(min: 1, skipOnEmpty: true)],
            'amount' => [new Integer(min: 0, skipOnEmpty: true)],
            'currency' => [new StringValue(skipOnEmpty: true), new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true)],
            'typeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contactId' => [new Integer(min: 1, skipOnEmpty: true)],
            'dueDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'externalId' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'tags' => [new Each(new Integer(min: 1), skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if ($this->hasExternalId($data) && !$this->actorIsAdmin()) {
            return $this->responseFactory->fail(
                'Only admin can set deal external id.',
                httpCode: Status::FORBIDDEN,
            );
        }

        /** @var array{
         *     title: string,
         *     pipelineId: int,
         *     stageId?: int,
         *     amount?: int,
         *     currency?: string,
         *     description?: string|null,
         *     typeId?: int|null,
         *     counterpartyId?: int|null,
         *     responsibleId?: int|null,
         *     projectId?: int|null,
         *     contractId?: int|null,
         *     dueDate?: string|null,
         *     externalId?: string|null,
         *     tags?: list<int>
         * } $payload
         */
        $payload = $this->typedPayload(DealInput::only($data, self::CREATE_FIELDS));

        try {
            $deal = $this->service->create($payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($deal, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/deals/{id}',
        summary: 'Детали сделки',
        description: 'Возвращает customFields — карту {code: value} пользовательских полей.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Сделка найдена'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $deal = $this->service->findById($id);
            if (!$this->dealAccess->canAccess($deal)) {
                return $this->responseFactory->notFound('Deal not found.');
            }
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($this->presenter->presentDetail($deal));
    }

    #[OA\Patch(
        path: '/deals/{id}',
        summary: 'Обновить сделку',
        description: 'customFields проверяются только для переданных кодов; отсутствующий customFields '
            . 'сохраняет прежние значения.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Сделка обновлена'),
            new OA\Response(response: 403, description: 'externalId доступен только admin'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (array_key_exists('title', $data)) {
            $rules['title'] = [new Required(), new StringValue(), new Length(max: 255)];
        }
        if (array_key_exists('pipelineId', $data)) {
            $rules['pipelineId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('stageId', $data)) {
            $rules['stageId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('amount', $data)) {
            $rules['amount'] = [new Integer(min: 0)];
        }
        if (array_key_exists('currency', $data)) {
            $rules['currency'] = [new StringValue(), new Regex('/^[A-Za-z]{3}$/')];
        }
        if (array_key_exists('description', $data)) {
            $rules['description'] = [new StringValue(skipOnEmpty: true)];
        }
        foreach (['typeId', 'counterpartyId', 'responsibleId', 'projectId', 'contractId', 'warehouseId'] as $field) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = [new Integer(min: 1, skipOnEmpty: true)];
            }
        }
        if (array_key_exists('dueDate', $data)) {
            $rules['dueDate'] = [new Date(format: 'php:Y-m-d', skipOnEmpty: true)];
        }
        if (array_key_exists('externalId', $data)) {
            $rules['externalId'] = [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)];
        }
        if (array_key_exists('tags', $data)) {
            $rules['tags'] = [new Each(new Integer(min: 1), skipOnEmpty: true)];
        }
        if (array_key_exists('automationPaused', $data)) {
            $rules['automationPaused'] = [new BooleanValue()];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if ($this->hasExternalId($data) && !$this->actorIsAdmin()) {
            return $this->responseFactory->fail(
                'Only admin can change deal external id.',
                httpCode: Status::FORBIDDEN,
            );
        }

        $payload = $this->typedPayload(DealInput::only($data, self::UPDATE_FIELDS));

        try {
            $existing = $this->service->findById($id);
            if (!$this->dealAccess->canAccess($existing)) {
                return $this->responseFactory->notFound('Deal not found.');
            }

            $deal = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($deal, $this->presenter);
    }

    #[OA\Delete(
        path: '/deals/{id}',
        summary: 'Удалить сделку (soft delete)',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Сделка удалена'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $existing = $this->service->findById($id);
            if (!$this->dealAccess->canAccess($existing)) {
                return $this->responseFactory->notFound('Deal not found.');
            }

            $this->service->delete($id, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success();
    }

    #[OA\Get(
        path: '/deals/automation/preview',
        summary: 'Предпросмотр авто-провала сделок',
        description: 'Read-only: ничего не записывает. days по умолчанию — crm.auto_lose_overdue_days.',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Сделки, которые были бы переведены в lost'),
            new OA\Response(response: 422, description: 'Ошибка валидации query'),
        ],
    )]
    public function automationPreview(ServerRequestInterface $request): ResponseInterface
    {
        $query = DealInput::normalize($request->getQueryParams());

        $result = $this->validator->validate($query, [
            'pipelineId' => [new Integer(min: 1, skipOnEmpty: true)],
            'days' => [new Integer(min: 0, max: 3650, skipOnEmpty: true)],
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $days = isset($query['days'])
            ? (int) $query['days']
            : (int) $this->settings->get(SettingKey::CrmAutoLoseOverdueDays->value);
        if ($days < 0) {
            $days = SettingKey::DEFAULT_CRM_AUTO_LOSE_OVERDUE_DAYS;
        }

        $asOf = isset($query['asOf'])
            ? new DateTimeImmutable((string) $query['asOf'])
            : new DateTimeImmutable('today');

        $items = $this->automationService->previewOverdueInvoices(
            $asOf,
            $days,
            isset($query['pipelineId']) ? (int) $query['pipelineId'] : null,
        );

        return $this->responseFactory->success([
            'items' => $items,
            'total' => count($items),
        ]);
    }

    /**
     * Ответственный из query: `mine` важнее явного id, а настройка
     * «менеджеры видят только свои сделки» важнее обоих.
     *
     * @param array<array-key, mixed> $query
     */
    private function resolveResponsibleId(array $query): ?int
    {
        $restrictedId = $this->dealAccess->restrictedResponsibleId();
        if ($restrictedId !== null) {
            return $restrictedId;
        }

        if (DealInput::bool($query['mine'] ?? null)) {
            return $this->currentUser->get();
        }

        if (isset($query['responsibleUserId'])) {
            return (int) $query['responsibleUserId'];
        }

        return isset($query['responsibleId']) ? (int) $query['responsibleId'] : null;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function typedPayload(array $data): array
    {
        foreach (self::ID_FIELDS as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== '') {
                $data[$field] = (int) $data[$field];
            }
        }

        if (array_key_exists('amount', $data) && $data['amount'] !== null && $data['amount'] !== '') {
            $data['amount'] = (int) $data['amount'];
        }

        if (array_key_exists('title', $data)) {
            $data['title'] = (string) $data['title'];
        }

        if (array_key_exists('tags', $data) && is_array($data['tags'])) {
            $tags = [];
            foreach ($data['tags'] as $tagId) {
                $tags[] = (int) $tagId;
            }
            $data['tags'] = $tags;
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function hasExternalId(array $data): bool
    {
        if (!array_key_exists('externalId', $data)) {
            return false;
        }

        $externalId = $data['externalId'];

        return $externalId !== null && $externalId !== '';
    }

    private function actorIsAdmin(): bool
    {
        $userId = $this->currentUser->get();

        return $userId !== null && $this->rbacService->userHasAnyRole((string) $userId, ['admin']);
    }
}
