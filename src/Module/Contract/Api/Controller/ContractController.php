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

namespace App\Module\Contract\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Contract\Api\Presenter\ContractPresenter;
use App\Module\Contract\Domain\Enum\ContractStatus;
use App\Module\Contract\Domain\Exception\ContractCannotBeTerminatedException;
use App\Module\Contract\Domain\Exception\ContractInvalidPeriodException;
use App\Module\Contract\Domain\Exception\ContractNumberAlreadyExistsException;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Api\Presenter\InvoicePresenter;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException;
use App\Module\Pdf\Api\PdfTemplateErrorResponder;
use App\Module\Pdf\Api\PdfTemplateRequest;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Document\PdfFilename;
use App\Shared\Module\ModuleStateInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function strlen;
use function is_array;

final readonly class ContractController
{
    public function __construct(
        private ContractServiceInterface $service,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ContactRepositoryInterface $contactRepository,
        private ModuleStateInterface $moduleState,
        private InvoiceServiceInterface $invoiceService,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private PdfGeneratorInterface $pdfGenerator,
        private PdfTemplateErrorResponder $pdfTemplateErrors,
        private DocumentNumberingServiceInterface $numbering,
    ) {
    }

    private const STATUS_LIST = ['draft', 'active', 'expired', 'terminated'];

    /**
     * @return list<int>|null null = без ограничения
     */
    private function allowedProjectIds(ServerRequestInterface $request): ?array
    {
        $allowed = $request->getAttribute('allowedProjectIds');

        return is_array($allowed) ? array_values(array_map(intval(...), $allowed)) : null;
    }

    private function ensureProjectAllowed(?array $allowedProjectIds, ?int $projectContractId): bool
    {
        if ($allowedProjectIds === null || $projectContractId === null) {
            return true;
        }

        return in_array($projectContractId, $allowedProjectIds, true);
    }

    /**
     * Проверяет получателя с учётом включённых модулей «Контрагенты» и «Контакты».
     */
    private function recipientError(?int $counterpartyId, ?int $contactId): ?string
    {
        $counterpartyEnabled = $this->moduleState->isEnabled('counterparty');
        $contactEnabled = $this->moduleState->isEnabled('contact');

        if (!$counterpartyEnabled && !$contactEnabled) {
            return 'Both counterparty and contact modules are disabled.';
        }
        if (!$counterpartyEnabled) {
            if ($counterpartyId !== null) {
                return 'Counterparty module is disabled.';
            }

            return $contactId === null ? 'Contract requires a contact when counterparty module is disabled.' : null;
        }
        if (!$contactEnabled) {
            if ($contactId !== null) {
                return 'Contact module is disabled.';
            }

            return $counterpartyId === null ? 'Contract requires a counterparty when contact module is disabled.' : null;
        }

        return $counterpartyId === null && $contactId === null
            ? 'Contract requires a counterparty or a contact.'
            : null;
    }

    #[OA\Get(
        path: '/contracts',
        summary: 'Список договоров',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'counterpartyId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'active', 'expired', 'terminated'])),
            new OA\Parameter(name: 'expiringDays', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Договоры, истекающие в N дней'),
            new OA\Parameter(name: 'includeDeleted', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Включить мягко удалённые'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка договоров', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(self::STATUS_LIST, skipOnEmpty: true)],
            'expiringDays' => [new Integer(min: 1, max: 3650, skipOnEmpty: true)],
            'includeDeleted' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findPage(
            PaginationParams::fromQuery($query),
            isset($query['counterpartyId']) ? (int) $query['counterpartyId'] : null,
            isset($query['status']) ? (string) $query['status'] : null,
            isset($query['expiringDays']) ? (int) $query['expiringDays'] : null,
            ($query['includeDeleted'] ?? '') === 'true' || ($query['includeDeleted'] ?? '') === '1',
            LegalEntityScope::effectiveList($request),
            $this->allowedProjectIds($request),
            isset($query['departmentId']) ? (int) $query['departmentId'] : null,
        );

        return $this->responseFactory->paginated(
            $page,
            new ContractPresenter($this->counterpartyRepository, $this->contactRepository),
        );
    }

    #[OA\Post(
        path: '/contracts',
        summary: 'Создать договор',
        tags: ['Contract'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['number', 'signedAt', 'validFrom', 'subject'],
                properties: [
                    new OA\Property(property: 'number', type: 'string', maxLength: 64),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'contactId', type: 'integer', nullable: true),
                    new OA\Property(property: 'signedAt', type: 'string', format: 'date'),
                    new OA\Property(property: 'validFrom', type: 'string', format: 'date'),
                    new OA\Property(property: 'validTo', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], nullable: true, minimum: 1, description: 'Копейки'),
                    new OA\Property(property: 'currency', type: 'string', default: 'RUB', maxLength: 3),
                    new OA\Property(property: 'subject', type: 'string'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта'),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (по умолчанию — юрлицо контрагента)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Договор создан'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Дубликат номера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        try {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        $check = $this->validator->validate($data, [
            'number' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contactId' => [new Integer(min: 1, skipOnEmpty: true)],
            'signedAt' => [new Required(), new Date(format: 'php:Y-m-d')],
            'validFrom' => [new Required(), new Date(format: 'php:Y-m-d')],
            'validTo' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'amount' => [new Integer(min: 1, skipOnEmpty: true)],
            'currency' => [new StringValue(skipOnEmpty: true), new Length(max: 3, skipOnEmpty: true)],
            'subject' => [new Required(), new StringValue()],
            'description' => [new StringValue(skipOnEmpty: true), new Length(max: 1000, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityRequisiteId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyRequisiteId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$check->isValid()) {
            return $this->responseFactory->failValidation($check);
        }

        $counterpartyId = isset($data['counterpartyId']) && $data['counterpartyId'] !== ''
            ? (int) $data['counterpartyId']
            : null;
        $contactId = isset($data['contactId']) && $data['contactId'] !== ''
            ? (int) $data['contactId']
            : null;

        $recipientError = $this->recipientError($counterpartyId, $contactId);
        if ($recipientError !== null) {
            return $this->responseFactory->fail($recipientError, httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        if ($counterpartyId !== null && $this->counterpartyRepository->findById($counterpartyId) === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $signedAt = new \DateTimeImmutable((string) $data['signedAt']);
        $number = trim((string) ($data['number'] ?? ''));
        if ($number === '' && !$this->numbering->isEnabled('contract')) {
            return $this->responseFactory->fail(
                'Поле number обязательно, если автонумерация не включена.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }
        if ($number === '') {
            $number = $this->numbering->generate('contract', $signedAt);
        }

        $contract = $this->service->create(
            $number,
            $counterpartyId,
            $signedAt,
            new \DateTimeImmutable((string) $data['validFrom']),
            isset($data['validTo']) && $data['validTo'] !== ''
                ? new \DateTimeImmutable((string) $data['validTo'])
                : null,
            isset($data['amount']) && $data['amount'] !== '' ? (int) $data['amount'] : null,
            isset($data['currency']) ? (string) $data['currency'] : 'RUB',
            (string) $data['subject'],
            isset($data['description']) ? (string) $data['description'] : null,
            isset($data['projectId']) ? (int) $data['projectId'] : null,
            isset($data['legalEntityId']) ? (int) $data['legalEntityId'] : null,
            isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            $contactId,
            isset($data['legalEntityRequisiteId']) && $data['legalEntityRequisiteId'] !== ''
                ? (int) $data['legalEntityRequisiteId']
                : null,
            isset($data['counterpartyRequisiteId']) && $data['counterpartyRequisiteId'] !== ''
                ? (int) $data['counterpartyRequisiteId']
                : null,
        );

        return $this->responseFactory
            ->success($contract, new ContractPresenter($this->counterpartyRepository, $this->contactRepository))
            ->withStatus(Status::CREATED);
    } catch (ContractInvalidPeriodException $e) {
        return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
    } catch (ContractNumberAlreadyExistsException $e) {
        return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
    } catch (ProjectNotFoundException|LegalEntityNotFoundException|ContactNotFoundException $e) {
        return $this->responseFactory->notFound($e->getMessage());
    } catch (\InvalidArgumentException $e) {
        return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
    }
    }

    #[OA\Get(
        path: '/contracts/{id}',
        summary: 'Детали договора',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Договор найден'),
            new OA\Response(response: 404, description: 'Договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $contract = $this->service->findById($id);

        if ($contract === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $contract->getProjectId())) {
            return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
        }

        return $this->responseFactory->success($contract, new ContractPresenter($this->counterpartyRepository, $this->contactRepository));
    }

    #[OA\Patch(
        path: '/contracts/{id}',
        summary: 'Обновить договор',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'number', type: 'string', maxLength: 64),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'contactId', type: 'integer', nullable: true),
                    new OA\Property(property: 'signedAt', type: 'string', format: 'date'),
                    new OA\Property(property: 'validFrom', type: 'string', format: 'date'),
                    new OA\Property(property: 'validTo', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], nullable: true, minimum: 1),
                    new OA\Property(property: 'currency', type: 'string', maxLength: 3),
                    new OA\Property(property: 'subject', type: 'string'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта (null — снять привязку)'),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (null — снять привязку)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Договор обновлён'),
            new OA\Response(response: 404, description: 'Договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $contract = $this->service->findById($id);

        if ($contract === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $contract->getProjectId())) {
            return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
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
        if (array_key_exists('number', $data)) {
            $rules['number'] = [new Required(), new StringValue(), new Length(max: 64)];
        }
        if (array_key_exists('counterpartyId', $data)) {
            $rules['counterpartyId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('contactId', $data)) {
            $rules['contactId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        foreach (['signedAt', 'validFrom', 'validTo'] as $dateField) {
            if (array_key_exists($dateField, $data)) {
                $rules[$dateField] = [new Date(format: 'php:Y-m-d', skipOnEmpty: true)];
            }
        }
        if (array_key_exists('amount', $data)) {
            $rules['amount'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('currency', $data)) {
            $rules['currency'] = [new StringValue(), new Length(max: 3)];
        }
        if (array_key_exists('subject', $data)) {
            $rules['subject'] = [new Required(), new StringValue()];
        }
        if (array_key_exists('description', $data)) {
            $rules['description'] = [new StringValue(skipOnEmpty: true), new Length(max: 1000, skipOnEmpty: true)];
        }
        if (array_key_exists('projectId', $data)) {
            $rules['projectId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('legalEntityId', $data)) {
            $rules['legalEntityId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('legalEntityRequisiteId', $data)) {
            $rules['legalEntityRequisiteId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('counterpartyRequisiteId', $data)) {
            $rules['counterpartyRequisiteId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $effectiveCounterpartyId = array_key_exists('counterpartyId', $data)
            ? ($data['counterpartyId'] === null || $data['counterpartyId'] === '' ? null : (int) $data['counterpartyId'])
            : $contract->getCounterpartyId();
        $effectiveContactId = array_key_exists('contactId', $data)
            ? ($data['contactId'] === null || $data['contactId'] === '' ? null : (int) $data['contactId'])
            : $contract->getContactId();

        $recipientChanged = array_key_exists('counterpartyId', $data) || array_key_exists('contactId', $data);
        if ($recipientChanged) {
            $recipientError = $this->recipientError($effectiveCounterpartyId, $effectiveContactId);
            if ($recipientError !== null) {
                return $this->responseFactory->fail($recipientError, httpCode: Status::UNPROCESSABLE_ENTITY);
            }
        } elseif ($effectiveCounterpartyId === null && $effectiveContactId === null) {
            return $this->responseFactory->fail(
                'Contract requires a counterparty or a contact.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        if ($effectiveCounterpartyId !== null
            && $this->counterpartyRepository->findById($effectiveCounterpartyId) === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $updated = $this->service->update($id, $data);

        return $this->responseFactory->success($updated, new ContractPresenter($this->counterpartyRepository, $this->contactRepository));
        } catch (ContractInvalidPeriodException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (ContractNumberAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (ProjectNotFoundException|LegalEntityNotFoundException|ContactNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Post(
        path: '/contracts/{id}/activate',
        summary: 'Активировать договор',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Договор активирован'),
            new OA\Response(response: 404, description: 'Договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Невозможно активировать', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function activate(#[RouteArgument] int $id): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        try {
            $contract = $this->service->activate($id);
        } catch (ContractCannotBeTerminatedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($contract, new ContractPresenter($this->counterpartyRepository, $this->contactRepository));
    }

    #[OA\Post(
        path: '/contracts/{id}/terminate',
        summary: 'Расторгнуть договор',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Договор расторгнут'),
            new OA\Response(response: 404, description: 'Договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Невозможно расторгнуть', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function terminate(#[RouteArgument] int $id): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        try {
            $contract = $this->service->terminate($id);
        } catch (ContractCannotBeTerminatedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($contract, new ContractPresenter($this->counterpartyRepository, $this->contactRepository));
    }

    #[OA\Get(
        path: '/contracts/{id}/invoices',
        summary: 'Счета по договору',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счета договора'),
            new OA\Response(response: 404, description: 'Договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function invoices(#[RouteArgument] int $id): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        return $this->responseFactory->success(
            $this->invoiceService->findByContract($id),
            new CollectionPresenter(new InvoicePresenter($this->counterpartyRepository)),
        );
    }

    #[OA\Get(
        path: '/contracts/{id}/pdf',
        summary: 'Скачать договор в PDF',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'PDF-документ', content: new OA\MediaType(mediaType: 'application/pdf')),
            new OA\Response(response: 404, description: 'Договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function pdf(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $contract = $this->service->findById($id);

        if ($contract === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        $counterpartyId = $contract->getCounterpartyId();
        $contactId = $contract->getContactId();
        $counterparty = $counterpartyId === null ? null : $this->counterpartyRepository->findById($counterpartyId);
        $contact = $contactId === null ? null : $this->contactRepository->findById($contactId);

        try {
            $contents = $this->pdfGenerator->contract(
                $contract,
                $counterparty?->getName() ?? $contact?->getFullName(),
                PdfTemplateRequest::templateId($request),
            );
        } catch (DocumentTemplateResolutionException $exception) {
            return $this->pdfTemplateErrors->respond($exception);
        }

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        $fileName = PdfFilename::pdf('Договор', $contract->getNumber(), $contract->getSignedAt(), 'contract');

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', $fileName->contentDisposition());
    }

    #[OA\Delete(
        path: '/contracts/{id}',
        summary: 'Удалить договор',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Договор удалён'),
            new OA\Response(response: 404, description: 'Договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $contract = $this->service->findById($id);
        if ($contract === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $contract->getProjectId())) {
            return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
        }

        $this->service->delete($id);

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Post(
        path: '/contracts/{id}/restore',
        summary: 'Восстановить договор (soft delete)',
        tags: ['Contract'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Договор восстановлен'),
            new OA\Response(response: 404, description: 'Договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->restore($id);
        } catch (\App\Module\Contract\Domain\Exception\ContractNotFoundException) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        return $this->responseFactory->success(['restored' => true]);
    }
}