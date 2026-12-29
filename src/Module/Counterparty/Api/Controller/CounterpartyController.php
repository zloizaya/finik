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

namespace App\Module\Counterparty\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Counterparty\Api\Presenter\CounterpartyPresenter;
use App\Module\Counterparty\Domain\Exception\CounterpartyConflictException;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyValidationException;
use App\Module\Counterparty\Domain\Exception\DuplicateCounterpartyException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyDeduplicatorInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyEnrichmentServiceInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyMergeServiceInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\Counterparty\Domain\Service\ReconciliationStatementServiceInterface;
use App\Module\DaData\Domain\Exception\DaDataException;
use App\Module\DaData\Domain\Service\DaDataClientInterface;
use App\Module\Contract\Api\Presenter\ContractPresenter;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Invoice\Api\Presenter\InvoicePresenter;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException;
use App\Module\Pdf\Api\PdfTemplateErrorResponder;
use App\Module\Pdf\Api\PdfTemplateRequest;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\Transaction\Api\Presenter\TransactionPresenter;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use App\Shared\CustomField\Api\CustomFieldApiExceptionMapper;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Email;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_scalar;
use function strlen;

final readonly class CounterpartyController
{
    public function __construct(
        private CounterpartyServiceInterface $service,
        private ContractServiceInterface $contractService,
        private InvoiceServiceInterface $invoiceService,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private TransactionRepositoryInterface $transactionRepository,
        private TransactionPresenter $transactionPresenter,
        private CounterpartyPresenter $presenter,
        private CounterpartyEnrichmentServiceInterface $enrichmentService,
        private CounterpartyDeduplicatorInterface $deduplicator,
        private CounterpartyMergeServiceInterface $mergeService,
        private ReconciliationStatementServiceInterface $reconciliationService,
        private DaDataClientInterface $daDataClient,
        private PdfGeneratorInterface $pdfGenerator,
        private ResponseFactoryInterface $psrResponseFactory,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private PdfTemplateErrorResponder $pdfTemplateErrors,
        private CustomFieldApiExceptionMapper $customFieldsErrors,
    ) {
    }

    #[OA\Get(
        path: '/counterparties',
        summary: 'Список контрагентов',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по name/inn/account_number'),
            new OA\Parameter(name: 'role', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['customer', 'supplier']), description: 'Фильтр по роли: customer — покупатели, supplier — поставщики'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка контрагентов', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации query', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'role' => [new In(['customer', 'supplier'], skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'includeDeleted' => [new In(['true', 'false'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $search = '';
        if (isset($query['search']) && is_scalar($query['search']) && trim((string) $query['search']) !== '') {
            $search = trim((string) $query['search']);
        }

        $page = $this->service->searchPage(
            PaginationParams::fromQuery($query),
            $search,
            isset($query['role']) ? (string) $query['role'] : null,
            ($query['includeDeleted'] ?? '') === 'true',
            isset($query['legalEntityId']) ? (int) $query['legalEntityId'] : null,
        );

        return $this->responseFactory->paginated(
            $page,
            $this->presenter->forList(),
        );
    }

    #[OA\Post(
        path: '/counterparties',
        summary: 'Создать контрагента',
        tags: ['Counterparty'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 500, description: 'Наименование'),
                    new OA\Property(property: 'inn', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'kpp', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'ogrn', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'accountNumber', type: 'string', maxLength: 50, nullable: true),
                    new OA\Property(property: 'bankName', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'bik', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'correspondentAccount', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'isCustomer', type: 'boolean', default: false, description: 'Покупатель'),
                    new OA\Property(property: 'isSupplier', type: 'boolean', default: false, description: 'Поставщик'),
                    new OA\Property(property: 'creditLimit', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], nullable: true, minimum: 0, description: 'Кредитный лимит в копейках'),
                    new OA\Property(property: 'paymentTermDays', type: 'integer', nullable: true, minimum: 0, description: 'Срок оплаты в днях'),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 5000, nullable: true, description: 'Заметки'),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица'),
                    new OA\Property(property: 'email', type: 'string', maxLength: 255, nullable: true, description: 'E-mail (уникален)'),
                    new OA\Property(property: 'phone', type: 'string', maxLength: 32, nullable: true, description: 'Телефон'),
                    new OA\Property(
                        property: 'customFields',
                        type: 'object',
                        additionalProperties: true,
                        description: 'Карта {code: value} активных пользовательских полей контрагента',
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Контрагент создан', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Дубликат e-mail', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(max: 500)],
            'inn' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'kpp' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'ogrn' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'accountNumber' => [new StringValue(skipOnEmpty: true), new Length(max: 50, skipOnEmpty: true)],
            'bankName' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'bik' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'correspondentAccount' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'isCustomer' => [new BooleanValue(skipOnEmpty: true)],
            'isSupplier' => [new BooleanValue(skipOnEmpty: true)],
            'creditLimit' => [new Integer(min: 0, skipOnEmpty: true)],
            'paymentTermDays' => [new Integer(min: 0, max: 3650, skipOnEmpty: true)],
            'notes' => [new StringValue(skipOnEmpty: true), new Length(max: 5000, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'email' => [new StringValue(skipOnEmpty: true), new Email(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'phone' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'responsibleUserId' => [new Integer(min: 1, skipOnEmpty: true)],
            'isAvailableForAll' => [new BooleanValue(skipOnEmpty: true)],
            'directorName' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'directorStatus' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'directorBasis' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $customFields = $data['customFields'] ?? null;
        if ($customFields !== null && !is_array($customFields)) {
            return $this->customFieldsErrors->toResponse(CustomFieldValidationException::forPath(
                'customFields',
                'customFields must be an object keyed by custom field code.',
            ));
        }

        try {
            $counterparty = $this->service->create(
                (string) $data['name'],
                isset($data['inn']) ? (string) $data['inn'] : null,
                isset($data['kpp']) ? (string) $data['kpp'] : null,
                isset($data['ogrn']) ? (string) $data['ogrn'] : null,
                isset($data['accountNumber']) ? (string) $data['accountNumber'] : null,
                isset($data['bankName']) ? (string) $data['bankName'] : null,
                isset($data['bik']) ? (string) $data['bik'] : null,
                isset($data['correspondentAccount']) ? (string) $data['correspondentAccount'] : null,
                (bool) ($data['isCustomer'] ?? false),
                (bool) ($data['isSupplier'] ?? false),
                isset($data['creditLimit']) ? (int) $data['creditLimit'] : null,
                isset($data['paymentTermDays']) ? (int) $data['paymentTermDays'] : null,
                isset($data['notes']) ? (string) $data['notes'] : null,
                isset($data['legalEntityId']) ? (int) $data['legalEntityId'] : null,
                isset($data['email']) ? (string) $data['email'] : null,
                isset($data['phone']) ? (string) $data['phone'] : null,
                isset($data['responsibleUserId']) ? (int) $data['responsibleUserId'] : $this->currentUser->get(),
                (bool) ($data['isAvailableForAll'] ?? true),
                $customFields,
                directorName: isset($data['directorName']) ? (string) $data['directorName'] : null,
                directorStatus: isset($data['directorStatus']) ? (string) $data['directorStatus'] : null,
                directorBasis: isset($data['directorBasis']) ? (string) $data['directorBasis'] : null,
            );
        } catch (CustomFieldValidationException $e) {
            return $this->customFieldsErrors->toResponse($e);
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DuplicateCounterpartyException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (CounterpartyValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($counterparty, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/counterparties/{id}',
        summary: 'Детали контрагента',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контрагент найден'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        return $this->responseFactory->success($counterparty, $this->presenter);
    }

    #[OA\Patch(
        path: '/counterparties/{id}',
        summary: 'Обновить контрагента',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 500),
                    new OA\Property(property: 'inn', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'kpp', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'ogrn', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'accountNumber', type: 'string', maxLength: 50, nullable: true),
                    new OA\Property(property: 'bankName', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'bik', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'correspondentAccount', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'isCustomer', type: 'boolean'),
                    new OA\Property(property: 'isSupplier', type: 'boolean'),
                    new OA\Property(property: 'creditLimit', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], nullable: true, minimum: 0),
                    new OA\Property(property: 'paymentTermDays', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 5000, nullable: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (null — снять привязку)'),
                    new OA\Property(property: 'email', type: 'string', maxLength: 255, nullable: true, description: 'E-mail (уникален)'),
                    new OA\Property(property: 'phone', type: 'string', maxLength: 32, nullable: true, description: 'Телефон'),
                    new OA\Property(
                        property: 'customFields',
                        type: 'object',
                        additionalProperties: true,
                        description: 'Переданные коды полей; null очищает необязательное значение',
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Контрагент обновлён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Дубликат e-mail', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (\array_key_exists('name', $data)) {
            $rules['name'] = [new Required(), new StringValue(), new Length(max: 500)];
        }
        foreach (['inn', 'kpp', 'ogrn', 'bankName', 'bik'] as $field) {
            if (\array_key_exists($field, $data)) {
                $rules[$field] = [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)];
            }
        }
        foreach (['directorName', 'directorStatus', 'directorBasis'] as $field) {
            if (\array_key_exists($field, $data)) {
                $rules[$field] = [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)];
            }
        }
        if (\array_key_exists('accountNumber', $data)) {
            $rules['accountNumber'] = [new StringValue(skipOnEmpty: true), new Length(max: 50, skipOnEmpty: true)];
        }
        if (\array_key_exists('correspondentAccount', $data)) {
            $rules['correspondentAccount'] = [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)];
        }
        if (\array_key_exists('notes', $data)) {
            $rules['notes'] = [new StringValue(skipOnEmpty: true), new Length(max: 5000, skipOnEmpty: true)];
        }
        if (\array_key_exists('isCustomer', $data)) {
            $rules['isCustomer'] = [new BooleanValue()];
        }
        if (\array_key_exists('isSupplier', $data)) {
            $rules['isSupplier'] = [new BooleanValue()];
        }
        if (\array_key_exists('creditLimit', $data)) {
            $rules['creditLimit'] = [new Integer(min: 0)];
        }
        if (\array_key_exists('paymentTermDays', $data)) {
            $rules['paymentTermDays'] = [new Integer(min: 0, max: 3650)];
        }
        if (\array_key_exists('legalEntityId', $data)) {
            $rules['legalEntityId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (\array_key_exists('email', $data)) {
            $rules['email'] = [new StringValue(skipOnEmpty: true), new Email(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)];
        }
        if (\array_key_exists('phone', $data)) {
            $rules['phone'] = [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)];
        }
        if (\array_key_exists('responsibleUserId', $data)) {
            $rules['responsibleUserId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (\array_key_exists('isAvailableForAll', $data)) {
            $rules['isAvailableForAll'] = [new BooleanValue()];
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $updated = $this->service->update($id, $data);
        } catch (CustomFieldValidationException $e) {
            return $this->customFieldsErrors->toResponse($e);
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DuplicateCounterpartyException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (CounterpartyValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($updated, $this->presenter);
    }

    #[OA\Delete(
        path: '/counterparties/{id}',
        summary: 'Удалить контрагента (soft delete)',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контрагент удалён'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (CounterpartyConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/counterparties/{id}/restore',
        summary: 'Восстановить контрагента (soft delete)',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контрагент восстановлен'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->restore($id);
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (CounterpartyConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->view($id);
    }

    #[OA\Get(
        path: '/counterparties/{id}/transactions',
        summary: 'Транзакции, связанные с контрагентом',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Транзакции контрагента'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function transactions(#[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $transactions = $this->transactionRepository->findByCounterparty($id);

        return $this->responseFactory->success(
            $transactions,
            new CollectionPresenter($this->transactionPresenter),
        );
    }

    #[OA\Get(
        path: '/counterparties/{id}/contracts',
        summary: 'Договоры контрагента',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Договоры контрагента'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function contracts(#[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $contracts = $this->contractService->findByCounterparty($id);

        return $this->responseFactory->success(
            $contracts,
            new CollectionPresenter(new ContractPresenter($this->counterpartyRepository)),
        );
    }

    #[OA\Get(
        path: '/counterparties/{id}/invoices',
        summary: 'Счета контрагента',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счета контрагента'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function invoices(#[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $invoices = $this->invoiceService->findByCounterparty($id);

        return $this->responseFactory->success(
            $invoices,
            new CollectionPresenter(new InvoicePresenter($this->counterpartyRepository)),
        );
    }

    #[OA\Post(
        path: '/counterparties/enrich',
        summary: 'Массовое обогащение контрагентов из DaData',
        tags: ['Counterparty'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'ids', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'filter', type: 'string'),
                    new OA\Property(property: 'apply', type: 'boolean', default: false),
                    new OA\Property(property: 'force', type: 'boolean', default: false),
                    new OA\Property(property: 'limit', type: 'integer', default: 100, maximum: 1000),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат обогащения'),
            new OA\Response(response: 422, description: 'Некорректные параметры', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'DaData отключена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function enrichBulk(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if ($body !== null && !is_array($body)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        $body = is_array($body) ? $body : [];
        $result = $this->validator->validate($body, [
            'limit' => [new Integer(min: 1, max: 1000, skipOnEmpty: true)],
            'filter' => [new StringValue(skipOnEmpty: true)],
            'apply' => [new BooleanValue(skipOnEmpty: true)],
            'force' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $ids = [];
        foreach (is_array($body['ids'] ?? null) ? $body['ids'] : [] as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }

        /** @var array{ids: list<int>, apply: bool, force: bool, filter?: string, limit?: int} $options */
        $options = [
            'ids' => $ids,
            'apply' => (bool) ($body['apply'] ?? false),
            'force' => (bool) ($body['force'] ?? false),
        ];
        if (isset($body['filter']) && is_string($body['filter'])) {
            $options['filter'] = trim($body['filter']);
        }
        if (isset($body['limit'])) {
            $options['limit'] = (int) $body['limit'];
        }

        try {
            return $this->responseFactory->success($this->enrichmentService->enrichBulk($options));
        } catch (CounterpartyValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (DaDataException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: $e->getHttpStatus());
        }
    }

    #[OA\Post(
        path: '/counterparties/{id}/enrich',
        summary: 'Обогатить контрагента из DaData',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(properties: [new OA\Property(property: 'force', type: 'boolean', default: false)]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат обогащения'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Не заполнен ИНН', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'DaData отключена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function enrich(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if ($body !== null && !is_array($body)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        try {
            return $this->responseFactory->success(
                $this->enrichmentService->enrich($id, (bool) (is_array($body) ? ($body['force'] ?? false) : false)),
            );
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (CounterpartyValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (DaDataException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: $e->getHttpStatus());
        }
    }

    #[OA\Post(
        path: '/counterparties/deduplicate',
        summary: 'Поиск дублей контрагентов',
        tags: ['Counterparty'],
        responses: [
            new OA\Response(response: 200, description: 'Группы дублей'),
        ],
    )]
    public function deduplicate(): ResponseInterface
    {
        return $this->responseFactory->success([
            'groups' => $this->deduplicator->findDuplicates(),
        ]);
    }

    #[OA\Post(
        path: '/counterparties/merge',
        summary: 'Объединить контрагентов',
        tags: ['Counterparty'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['canonical_id', 'merged_id'],
                properties: [
                    new OA\Property(property: 'canonical_id', type: 'integer'),
                    new OA\Property(property: 'merged_id', type: 'integer'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Контрагенты объединены'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Конфликт состояния', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректные параметры', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function merge(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        $result = $this->validator->validate($body, [
            'canonical_id' => [new Required(), new Integer(min: 1)],
            'merged_id' => [new Required(), new Integer(min: 1)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            return $this->responseFactory->success($this->mergeService->merge(
                (int) $body['canonical_id'],
                (int) $body['merged_id'],
            ));
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (CounterpartyConflictException|CounterpartyValidationException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: $e instanceof CounterpartyConflictException ? Status::CONFLICT : Status::UNPROCESSABLE_ENTITY,
            );
        }
    }

    #[OA\Post(
        path: '/counterparties/{id}/dadata/clean',
        summary: 'Очистить реквизит через DaData Cleaner',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['field', 'value'],
                properties: [
                    new OA\Property(property: 'field', type: 'string', enum: ['address', 'name', 'phone', 'email']),
                    new OA\Property(property: 'value', type: 'string'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Очищенное значение'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректные параметры', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'DaData отключена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function dadataClean(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        $result = $this->validator->validate($body, [
            'field' => [new Required(), new In(['address', 'name', 'phone', 'email'])],
            'value' => [new Required(), new StringValue(), new Length(max: 500)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $value = (string) $body['value'];
        $field = (string) $body['field'];

        try {
            $cleaned = match ($field) {
                'address' => $this->daDataClient->cleanAddress($value),
                'name' => $this->daDataClient->cleanName($value),
                'phone' => $this->daDataClient->cleanPhone($value),
                'email' => $this->daDataClient->cleanEmail($value),
                default => throw new \InvalidArgumentException('Unsupported field: ' . $field),
            };
        } catch (DaDataException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: $e->getHttpStatus());
        }

        return $this->responseFactory->success([
            'field' => $field,
            'source' => $cleaned->source,
            'value' => $cleaned->value,
        ]);
    }

    #[OA\Get(
        path: '/counterparties/{id}/reconciliation-statement',
        summary: 'Акт сверки с контрагентом',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'format', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['json', 'pdf'], default: 'json')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Акт сверки'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректный период', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function reconciliationStatement(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'format' => [new In(['json', 'pdf'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $from = (string) $query['from'];
            $to = (string) $query['to'];
            $statement = $this->reconciliationService->statement($id, $from, $to);
            if (($query['format'] ?? 'json') === 'pdf') {
                $contents = $this->pdfGenerator->reconciliationStatement(
                    $statement,
                    PdfTemplateRequest::templateId($request),
                );
                $response = $this->psrResponseFactory->createResponse(Status::OK);
                $response->getBody()->write($contents);

                return $response
                    ->withHeader('Content-Type', 'application/pdf')
                    ->withHeader('Content-Length', (string) strlen($contents))
                    ->withHeader(
                        'Content-Disposition',
                        'attachment; filename="reconciliation_' . $id . '_' . $from . '_' . $to . '.pdf"',
                    );
            }

            return $this->responseFactory->success($statement);
        } catch (DocumentTemplateResolutionException $exception) {
            return $this->pdfTemplateErrors->respond($exception);
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (CounterpartyValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }
}
