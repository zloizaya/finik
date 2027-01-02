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

namespace App\Module\Invoice\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Api\Presenter\InvoicePaymentPresenter;
use App\Module\Invoice\Api\Presenter\InvoicePresenter;
use App\Module\Invoice\Application\Service\InvoicePaymentLinkNotifier;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Enum\InvoicePaymentSource;
use App\Module\Invoice\Domain\Exception\InvoiceAlreadyPaidException;
use App\Module\Invoice\Domain\Exception\InvoiceCannotBeCancelledException;
use App\Module\Invoice\Domain\Exception\InvoiceNumberAlreadyExistsException;
use App\Module\Invoice\Domain\Exception\InvoicePaymentExceedsAmountException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException;
use App\Module\Pdf\Api\PdfTemplateErrorResponder;
use App\Module\Pdf\Api\PdfTemplateRequest;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Module\ModuleStateInterface;
use App\Shared\Domain\Document\PdfFilename;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Email;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_string;
use function strlen;
use function substr;
use function trim;

final readonly class InvoiceController
{
    private const STATUS_LIST = ['draft', 'sent', 'partially_paid', 'paid', 'overdue', 'cancelled'];
    private const KIND_LIST = ['receivable', 'payable'];

    public function __construct(
        private InvoiceServiceInterface $service,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ContactRepositoryInterface $contactRepository,
        private ModuleStateInterface $moduleState,
        private ContractServiceInterface $contractService,
        private BankConnectionServiceInterface $bankConnections,
        private BankProviderRegistry $bankProviders,
        private InvoicePaymentLinkNotifier $paymentLinkNotifier,
        private AuditServiceInterface $audit,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private PdfGeneratorInterface $pdfGenerator,
        private PdfTemplateErrorResponder $pdfTemplateErrors,
        private \App\Module\Wallet\Domain\Repository\WalletRepositoryInterface $walletRepository,
        private DocumentNumberingServiceInterface $numbering,
    ) {
    }

    private function presenter(): InvoicePresenter
    {
        return new InvoicePresenter($this->counterpartyRepository, $this->contactRepository);
    }

    /**
     * @return list<int>|null null = без ограничения
     */
    private function allowedProjectIds(ServerRequestInterface $request): ?array
    {
        $allowed = $request->getAttribute('allowedProjectIds');

        return is_array($allowed) ? array_values(array_map(intval(...), $allowed)) : null;
    }

    /**
     * @return list<int>|null null = без ограничения
     */
    private function allowedWalletIds(ServerRequestInterface $request): ?array
    {
        $allowed = $request->getAttribute('allowedWalletIds');

        return is_array($allowed) ? array_values(array_map(intval(...), $allowed)) : null;
    }

    /**
     * Объектная проверка: если у роли ограничены проекты, счёт с привязкой
     * к чужому проекту недоступен (403). Счёт без проекта — доступен.
     */
    private function ensureProjectAllowed(?array $allowedProjectIds, ?int $invoiceProjectId): bool
    {
        if ($allowedProjectIds === null || $invoiceProjectId === null) {
            return true;
        }

        return in_array($invoiceProjectId, $allowedProjectIds, true);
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

            return $contactId === null ? 'Invoice requires a contact when counterparty module is disabled.' : null;
        }
        if (!$contactEnabled) {
            if ($contactId !== null) {
                return 'Contact module is disabled.';
            }

            return $counterpartyId === null ? 'Invoice requires a counterparty when contact module is disabled.' : null;
        }

        return $counterpartyId === null && $contactId === null
            ? 'Invoice requires a counterparty or a contact.'
            : null;
    }

    #[OA\Get(
        path: '/invoices',
        summary: 'Список счетов',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'kind', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['receivable', 'payable'])),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'sent', 'partially_paid', 'paid', 'overdue', 'cancelled'])),
            new OA\Parameter(name: 'counterpartyId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contractId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'overdue', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Пометить просроченные счета (детекция); сам список не фильтруется'),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 255), description: 'Поиск по номеру, контрагенту, контакту, описанию'),
            new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['number', 'issuedAt', 'amount', 'dueAt', 'status', 'id'])),
            new OA\Parameter(name: 'order', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'])),
            new OA\Parameter(name: 'includeDeleted', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Включить мягко удалённые'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка счетов', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'kind' => [new In(self::KIND_LIST, skipOnEmpty: true)],
            'status' => [new In(self::STATUS_LIST, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'overdue' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'includeDeleted' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'q' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'sort' => [new In(['number', 'issuedAt', 'amount', 'dueAt', 'status', 'id'], skipOnEmpty: true)],
            'order' => [new In(['asc', 'desc'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = isset($query['from']) ? new DateTimeImmutable((string) $query['from']) : null;
        $to = isset($query['to']) ? new DateTimeImmutable((string) $query['to']) : null;
        if ($from !== null && $to !== null && $from > $to) {
            return $this->responseFactory->fail('Invalid period.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $isTruthy = static fn (string $key): bool => ($query[$key] ?? '') === 'true' || ($query[$key] ?? '') === '1';

        $q = isset($query['q']) ? trim((string) $query['q']) : '';
        $counterpartyIds = [];
        $contactIds = [];
        if ($q !== '') {
            $cp = $this->counterpartyRepository->searchPage(new PaginationParams(1, PaginationParams::MAX_PER_PAGE), $q);
            foreach ($cp->getItems() as $item) {
                if ($item->getId() !== null) $counterpartyIds[] = $item->getId();
            }
            $ct = $this->contactRepository->searchPage(new PaginationParams(1, PaginationParams::MAX_PER_PAGE), $q);
            foreach ($ct->getItems() as $item) {
                if ($item->getId() !== null) $contactIds[] = $item->getId();
            }
        }

        $invoices = $this->service->findPage(
            PaginationParams::fromQuery($query),
            isset($query['kind']) ? (string) $query['kind'] : null,
            isset($query['status']) ? (string) $query['status'] : null,
            isset($query['counterpartyId']) ? (int) $query['counterpartyId'] : null,
            isset($query['contractId']) ? (int) $query['contractId'] : null,
            $isTruthy('overdue'),
            $from,
            $to,
            $isTruthy('includeDeleted'),
            LegalEntityScope::effectiveList($request),
            $this->allowedProjectIds($request),
            isset($query['departmentId']) ? (int) $query['departmentId'] : null,
            $q === '' ? null : $q,
            $counterpartyIds,
            $contactIds,
            isset($query['sort']) ? (string) $query['sort'] : null,
            isset($query['order']) ? (string) $query['order'] : null,
        );

        return $this->responseFactory->paginated(
            $invoices,
            $this->presenter(),
        );
    }

    #[OA\Parameter(
        name: 'Idempotency-Key',
        in: 'header',
        required: false,
        description: 'Ключ идемпотентности: 8..255 символов (A-Z, a-z, 0-9, `.`, `_`, `:`, `-`). Повтор запроса с тем же ключом и тем же телом возвращает сохранённый ответ и НЕ выполняет операцию повторно; в ответе будет заголовок `Idempotency-Replayed`. Срок жизни ключа — 24 часа.',
        schema: new OA\Schema(type: 'string', minLength: 8, maxLength: 255),
    )]
    #[OA\Post(
        path: '/invoices',
        summary: 'Создать счёт',
        tags: ['Invoice'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['number', 'kind', 'issuedAt', 'amount'],
                properties: [
                    new OA\Property(property: 'number', type: 'string', maxLength: 64),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'contactId', type: 'integer', nullable: true),
                    new OA\Property(property: 'contractId', type: 'integer', nullable: true),
                    new OA\Property(property: 'kind', type: 'string', enum: ['receivable', 'payable']),
                    new OA\Property(property: 'issuedAt', type: 'string', format: 'date'),
                    new OA\Property(property: 'dueAt', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 0, description: 'Копейки'),
                    new OA\Property(property: 'discountPercent', type: 'integer', minimum: 0, maximum: 100, default: 0, description: 'Скидка на счёт, %'),
                    new OA\Property(property: 'currency', type: 'string', default: 'RUB', maxLength: 3),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта'),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (по умолчанию — юрлицо контрагента)'),
                    new OA\Property(property: 'dealId', type: 'integer', nullable: true, description: 'ID сделки CRM (также принимается deal_id)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Счёт создан'),
            new OA\Response(response: 404, description: 'Контрагент/договор не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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

            $number = trim((string) ($data['number'] ?? ''));
            $customNumbering = $this->numbering->isEnabled('invoice');
            if ($number === '' && !$customNumbering) {
                return $this->responseFactory->fail(
                    'Поле number обязательно, если автонумерация не включена.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            $check = $this->validator->validate($data, [
                'number' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
                'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
                'contactId' => [new Integer(min: 1, skipOnEmpty: true)],
                'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
                'kind' => [new Required(), new In(self::KIND_LIST)],
                'issuedAt' => [new Required(), new Date(format: 'php:Y-m-d')],
                'dueAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
                'amount' => [new Required(), new Integer(min: 0)],
                'currency' => [new StringValue(skipOnEmpty: true), new Length(max: 3, skipOnEmpty: true)],
                'description' => [new StringValue(skipOnEmpty: true), new Length(max: 1000, skipOnEmpty: true)],
                'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
                'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
                'legalEntityRequisiteId' => [new Integer(min: 1, skipOnEmpty: true)],
                'counterpartyRequisiteId' => [new Integer(min: 1, skipOnEmpty: true)],
                'dealId' => [new Integer(min: 1, skipOnEmpty: true)],
                'deal_id' => [new Integer(min: 1, skipOnEmpty: true)],
                'discountPercent' => [$this->discountPercentRule(true)],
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
                return $this->responseFactory->fail(
                    $recipientError,
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            if ($counterpartyId !== null && $this->counterpartyRepository->findById($counterpartyId) === null) {
                return $this->responseFactory->notFound('Counterparty not found.');
            }

            if ($contactId !== null) {
                $contact = $this->contactRepository->findById($contactId);
                if ($contact === null) {
                    return $this->responseFactory->notFound('Contact not found.');
                }
                if ($counterpartyId !== null && $contact->getCounterpartyId() !== $counterpartyId) {
                    return $this->responseFactory->fail(
                        'Контакт не принадлежит выбранному контрагенту.',
                        httpCode: Status::UNPROCESSABLE_ENTITY,
                    );
                }
            }

            $contractId = null;
            if ($counterpartyId !== null && isset($data['contractId']) && $data['contractId'] !== '') {
                $contractId = (int) $data['contractId'];
                if ($this->contractService->findById($contractId) === null) {
                    return $this->responseFactory->notFound('Contract not found.');
                }
            }

            $dueAt = null;
            if (isset($data['dueAt']) && $data['dueAt'] !== '') {
                $dueAt = new \DateTimeImmutable((string) $data['dueAt']);
            }

            $issuedAt = new \DateTimeImmutable((string) $data['issuedAt']);
            if ($number === '') {
                $number = $this->numbering->generate('invoice', $issuedAt);
            }

            $invoice = $this->service->create(
                $number,
                $counterpartyId,
                (string) $data['kind'],
                $issuedAt,
                (int) $data['amount'],
                $dueAt,
                $contractId,
                isset($data['currency']) && $data['currency'] !== '' ? (string) $data['currency'] : 'RUB',
                isset($data['description']) ? (string) $data['description'] : null,
                isset($data['projectId']) ? (int) $data['projectId'] : null,
                isset($data['legalEntityId']) ? (int) $data['legalEntityId'] : null,
                isset($data['departmentId']) ? (int) $data['departmentId'] : null,
                isset($data['dealId']) && $data['dealId'] !== ''
                    ? (int) $data['dealId']
                    : (isset($data['deal_id']) && $data['deal_id'] !== '' ? (int) $data['deal_id'] : null),
                $contactId,
                isset($data['discountPercent']) && $data['discountPercent'] !== ''
                    ? (int) $data['discountPercent']
                    : 0,
                isset($data['legalEntityRequisiteId']) && $data['legalEntityRequisiteId'] !== ''
                    ? (int) $data['legalEntityRequisiteId']
                    : null,
                isset($data['counterpartyRequisiteId']) && $data['counterpartyRequisiteId'] !== ''
                    ? (int) $data['counterpartyRequisiteId']
                    : null,
            );

            return $this->responseFactory
                ->success($invoice, $this->presenter())
                ->withStatus(Status::CREATED);
        } catch (InvoiceNumberAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (ProjectNotFoundException|LegalEntityNotFoundException|ContactNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

     #[OA\Get(path: '/invoices/export', summary: 'Экспорт счетов в CSV', tags: ['Invoice'], responses: [new OA\Response(response: 200, description: 'CSV')])]
    public function export(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'kind' => [new In(self::KIND_LIST, skipOnEmpty: true)],
            'status' => [new In(self::STATUS_LIST, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'q' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'sort' => [new In(['number', 'issuedAt', 'amount', 'dueAt', 'status', 'id'], skipOnEmpty: true)],
            'order' => [new In(['asc', 'desc'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $from = isset($query['from']) ? new DateTimeImmutable((string) $query['from']) : null;
        $to = isset($query['to']) ? new DateTimeImmutable((string) $query['to']) : null;
        if ($from !== null && $to !== null && $from > $to) {
            return $this->responseFactory->fail('Invalid period.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $q = isset($query['q']) ? trim((string) $query['q']) : '';
        $counterpartyIds = [];
        $contactIds = [];
        if ($q !== '') {
            foreach ($this->counterpartyRepository->searchPage(new PaginationParams(1, PaginationParams::MAX_PER_PAGE), $q)->getItems() as $item) {
                if ($item->getId() !== null) $counterpartyIds[] = $item->getId();
            }
            foreach ($this->contactRepository->searchPage(new PaginationParams(1, PaginationParams::MAX_PER_PAGE), $q)->getItems() as $item) {
                if ($item->getId() !== null) $contactIds[] = $item->getId();
            }
        }
        $allowedProjects = $this->allowedProjectIds($request);
        $legalEntities = LegalEntityScope::effectiveList($request);
        $presenter = $this->presenter();
        $invoices = [];
        $idsRaw = isset($query['ids']) ? trim((string) $query['ids']) : '';
        if ($idsRaw !== '') {
            foreach (array_filter(array_map('intval', explode(',', $idsRaw))) as $id) {
                $invoice = $this->service->findById($id);
                if ($invoice !== null && $this->ensureProjectAllowed($allowedProjects, $invoice->getProjectId())) {
                    $invoices[] = $invoice;
                }
            }
        } else {
            $page = 1;
            do {
                $paged = $this->service->findPage(
                    new PaginationParams($page, PaginationParams::MAX_PER_PAGE),
                    isset($query['kind']) ? (string) $query['kind'] : null,
                    isset($query['status']) ? (string) $query['status'] : null,
                    isset($query['counterpartyId']) ? (int) $query['counterpartyId'] : null,
                    isset($query['contractId']) ? (int) $query['contractId'] : null,
                    false,
                    $from,
                    $to,
                    false,
                    $legalEntities,
                    $allowedProjects,
                    isset($query['departmentId']) ? (int) $query['departmentId'] : null,
                    $q === '' ? null : $q,
                    $counterpartyIds,
                    $contactIds,
                    isset($query['sort']) ? (string) $query['sort'] : null,
                    isset($query['order']) ? (string) $query['order'] : null,
                );
                foreach ($paged->getItems() as $item) $invoices[] = $item;
                $hasMore = $page < $paged->getPages();
                $page++;
            } while ($hasMore);
        }
        $escape = static fn (string|int|null $value): string => '"' . str_replace('"', '""', (string) $value) . '"';
        $lines = [['Номер', 'Дата', 'Направление', 'Контрагент', 'Сумма', 'Статус', 'Срок оплаты', 'Остаток', 'Валюта']];
        foreach ($invoices as $invoice) {
            $row = $presenter->present($invoice);
            $lines[] = [
                (string) $row['number'],
                (string) $row['issuedAt'],
                $row['kind'] === 'receivable' ? 'Дебиторка' : 'Кредиторка',
                (string) ($row['counterpartyName'] ?? $row['contactName'] ?? ''),
                number_format(((int) $row['amount']) / 100, 2, '.', ''),
                (string) $row['status'],
                (string) ($row['dueAt'] ?? ''),
                number_format(((int) $row['outstanding']) / 100, 2, '.', ''),
                (string) $row['currency'],
            ];
        }
        $csv = "\xEF\xBB\xBF" . implode("\r\n", array_map(static fn (array $line): string => implode(';', array_map($escape, $line)), $lines));
        $response = $this->psrResponseFactory->createResponse(Status::OK)
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="invoices-' . date('Ymd-His') . '.csv"');
        $response->getBody()->write($csv);

        return $response;
    }

    #[OA\Post(path: '/invoices/bulk-status', summary: 'Массово изменить статус счетов', tags: ['Invoice'], responses: [new OA\Response(response: 200, description: 'Результат')])]
    public function bulkStatus(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];
        $ids = $this->parseIds($data['ids'] ?? null);
        $status = $data['status'] ?? null;
        if ($ids === null || !is_string($status) || !in_array($status, ['sent', 'cancelled'], true)) {
            return $this->responseFactory->fail('Поля ids и status обязательны.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        return $this->responseFactory->success($this->service->bulkStatus($ids, $status));
    }

    #[OA\Post(path: '/invoices/bulk-delete', summary: 'Массово удалить счета', tags: ['Invoice'], responses: [new OA\Response(response: 200, description: 'Результат')])]
    public function bulkDelete(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];
        $ids = $this->parseIds($data['ids'] ?? null);
        if ($ids === null) {
            return $this->responseFactory->fail('Поле ids обязательно.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        return $this->responseFactory->success($this->service->bulkDelete($ids));
    }

    /** @return list<int>|null */
    private function parseIds(mixed $raw): ?array
    {
        if (!is_array($raw) || $raw === []) return null;
        $ids = [];
        foreach ($raw as $value) {
            if (!is_int($value) && !(is_string($value) && ctype_digit($value))) return null;
            $id = (int) $value;
            if ($id < 1) return null;
            $ids[] = $id;
        }
        return count($ids) > 200 ? null : array_values(array_unique($ids));
    }

    #[OA\Get(
         path: '/invoices/{id}',
        summary: 'Детали счёта',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт найден'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $invoice = $this->service->findById($id);

        if ($invoice === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $invoice->getProjectId())) {
            return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
        }

        return $this->responseFactory->success($invoice, $this->presenter());
    }

    #[OA\Patch(
        path: '/invoices/{id}',
        summary: 'Обновить счёт',
        tags: ['Invoice'],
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
                    new OA\Property(property: 'contractId', type: 'integer', nullable: true),
                    new OA\Property(property: 'issuedAt', type: 'string', format: 'date'),
                    new OA\Property(property: 'dueAt', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 0),
                    new OA\Property(property: 'discountPercent', type: 'integer', minimum: 0, maximum: 100, description: 'Скидка на счёт, %'),
                    new OA\Property(property: 'currency', type: 'string', maxLength: 3),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта (null — снять привязку)'),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (null — снять привязку)'),
                    new OA\Property(property: 'dealId', type: 'integer', nullable: true, description: 'ID сделки CRM (null — снять привязку; также принимается deal_id)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Счёт обновлён'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Счёт оплачен/отменён/дубликат номера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $existing = $this->service->findById($id);
            if ($existing === null) {
                return $this->responseFactory->notFound('Invoice not found.');
            }

            if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $existing->getProjectId())) {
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
                if (is_string($data['number'])) {
                    $data['number'] = trim($data['number']);
                }
                $rules['number'] = [new Required(), new StringValue(), new Length(max: 64)];
            }
            if (array_key_exists('counterpartyId', $data)) {
                $rules['counterpartyId'] = [new Integer(min: 1, skipOnEmpty: true)];
            }
            if (array_key_exists('contactId', $data)) {
                $rules['contactId'] = [new Integer(min: 1, skipOnEmpty: true)];
            }
            if (array_key_exists('contractId', $data)) {
                $rules['contractId'] = [new Integer(min: 1, skipOnEmpty: true)];
            }
            if (array_key_exists('issuedAt', $data)) {
                $rules['issuedAt'] = [new Required(), new Date(format: 'php:Y-m-d')];
            }
            if (array_key_exists('dueAt', $data)) {
                $rules['dueAt'] = [new Date(format: 'php:Y-m-d', skipOnEmpty: true)];
            }
            if (array_key_exists('amount', $data)) {
                $rules['amount'] = [new Integer(min: 0, skipOnEmpty: true)];
            }
            if (array_key_exists('currency', $data)) {
                $rules['currency'] = [new StringValue(), new Length(max: 3)];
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
            if (array_key_exists('dealId', $data)) {
                $rules['dealId'] = [new Integer(min: 1, skipOnEmpty: true)];
            }
            if (array_key_exists('deal_id', $data)) {
                $rules['deal_id'] = [new Integer(min: 1, skipOnEmpty: true)];
            }
            if (array_key_exists('discountPercent', $data)) {
                $rules['discountPercent'] = [$this->discountPercentRule()];
            }

            $result = $this->validator->validate($data, $rules);

            if (!$result->isValid()) {
                return $this->responseFactory->failValidation($result);
            }

            if (array_key_exists('deal_id', $data) && !array_key_exists('dealId', $data)) {
                $data['dealId'] = $data['deal_id'];
            }

            $effectiveCounterpartyId = array_key_exists('counterpartyId', $data)
                ? ($data['counterpartyId'] === null || $data['counterpartyId'] === ''
                    ? null
                    : (int) $data['counterpartyId'])
                : $existing->getCounterpartyId();
            $effectiveContactId = array_key_exists('contactId', $data)
                ? ($data['contactId'] === null || $data['contactId'] === ''
                    ? null
                    : (int) $data['contactId'])
                : $existing->getContactId();

            $recipientChanged = array_key_exists('counterpartyId', $data) || array_key_exists('contactId', $data);
            if ($recipientChanged) {
                $recipientError = $this->recipientError($effectiveCounterpartyId, $effectiveContactId);
                if ($recipientError !== null) {
                    return $this->responseFactory->fail(
                        $recipientError,
                        httpCode: Status::UNPROCESSABLE_ENTITY,
                    );
                }
            } elseif ($effectiveCounterpartyId === null && $effectiveContactId === null) {
                return $this->responseFactory->fail(
                    'Выберите контрагента или контакт',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            if (
                $effectiveCounterpartyId !== null
                && $this->counterpartyRepository->findById($effectiveCounterpartyId) === null
            ) {
                return $this->responseFactory->notFound('Counterparty not found.');
            }

            if ($effectiveContactId !== null) {
                $contact = $this->contactRepository->findById($effectiveContactId);
                if ($contact === null) {
                    return $this->responseFactory->notFound('Contact not found.');
                }
                if (
                    $effectiveCounterpartyId !== null
                    && $contact->getCounterpartyId() !== $effectiveCounterpartyId
                ) {
                    return $this->responseFactory->fail(
                        'Контакт не принадлежит выбранному контрагенту.',
                        httpCode: Status::UNPROCESSABLE_ENTITY,
                    );
                }
            }

            $updated = $this->service->update($id, $data);

            return $this->responseFactory->success($updated, $this->presenter());
        } catch (ProjectNotFoundException|LegalEntityNotFoundException|ContactNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvoiceCannotBeCancelledException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvoiceNumberAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (\InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    private function discountPercentRule(bool $skipOnEmpty = false): Integer
    {
        return new Integer(
            min: 0,
            max: 100,
            incorrectInputMessage: 'Скидка должна быть целым числом от 0 до 100%.',
            notNumberMessage: 'Скидка должна быть целым числом от 0 до 100%.',
            lessThanMinMessage: 'Скидка должна быть от 0 до 100%.',
            greaterThanMaxMessage: 'Скидка должна быть от 0 до 100%.',
            skipOnEmpty: $skipOnEmpty,
        );
    }

    #[OA\Post(
        path: '/invoices/{id}/send',
        summary: 'Выставить счёт',
        description: 'Переводит счёт в статус `sent`. Если передан `recipient`, ставит в очередь email со ссылкой на счёт.',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'recipient', type: 'string', format: 'email', nullable: true),
                    new OA\Property(property: 'channel', type: 'string', enum: ['email'], nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Счёт выставлен'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Счёт отменён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации получателя', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function send(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];
        $rawRecipient = $data['recipient'] ?? null;
        $recipient = is_string($rawRecipient) ? trim($rawRecipient) : '';
        if ($recipient !== '') {
            $check = $this->validator->validate($data, [
                'recipient' => [new Required(), new StringValue(), new Email(), new Length(max: 255)],
                'channel' => [new In(['email'], skipOnEmpty: true)],
            ]);
            if (!$check->isValid()) {
                return $this->responseFactory->failValidation($check);
            }
        }

        try {
            $invoice = $this->service->send($id);
        } catch (InvoiceCannotBeCancelledException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        if ($recipient !== '') {
            $this->paymentLinkNotifier->send($invoice, $recipient);
            $this->auditPaymentLinkSent($invoice, $recipient, 'email');
        }

        return $this->responseFactory->success($invoice, $this->presenter());
    }

    /**
     * Платёжная ссылка — событие и счёта, и сделки: в ленте сделки она
     * должна читаться как «Отправил платёжную ссылку», а не как смена статуса.
     */
    private function auditPaymentLinkSent(Invoice $invoice, string $recipient, string $channel): void
    {
        $changes = [
            'event' => 'invoice.payment_link_sent',
            'recipient' => $recipient,
            'channel' => $channel,
            'invoiceNumber' => $invoice->getNumber(),
        ];

        $this->audit->log('invoice', (string) $invoice->getId(), AuditAction::Update, null, $changes);

        $dealId = $invoice->getDealId();
        if ($dealId === null) {
            return;
        }

        $this->audit->log(
            'deal',
            (string) $dealId,
            AuditAction::Update,
            null,
            ['event' => 'deal.payment_link_sent'] + $changes,
        );
    }

    #[OA\Get(
        path: '/invoices/payment-systems',
        summary: 'Подключённые платёжные системы для приёма оплаты',
        description: 'Банковские подключения с привязанным кошельком и поддерживаемыми способами оплаты/доставки ссылки.',
        tags: ['Invoice'],
        responses: [
            new OA\Response(response: 200, description: 'Список платёжных систем'),
        ],
    )]
    public function paymentSystems(ServerRequestInterface $request): ResponseInterface
    {
        $allowedWalletIds = $this->allowedWalletIds($request);
        $systems = [];

        foreach ($this->bankConnections->findAll() as $connection) {
            $providerCode = $connection->getProviderCode();
            $providerName = $this->bankProviders->has($providerCode)
                ? $this->bankProviders->get($providerCode)->getDisplayName()
                : $providerCode;
            $walletId = $connection->getWalletId();
            if ($allowedWalletIds !== null && !in_array($walletId, $allowedWalletIds, true)) {
                continue;
            }

            $systems[] = [
                'id' => (int) $connection->getId(),
                'name' => $connection->getDisplayName() ?? $providerName,
                'providerCode' => $providerCode,
                'providerName' => $providerName,
                'walletId' => $walletId,
                'walletName' => $this->walletRepository->findById($walletId)?->getName(),
                'accountLast4' => substr($connection->getExternalAccountNumber(), -4),
                'isActive' => $connection->isActive(),
                'capabilities' => self::paymentCapabilities($providerCode),
            ];
        }

        return $this->responseFactory->success($systems);
    }

    /** @return list<string> */
    private static function paymentCapabilities(string $providerCode): array
    {
        return match ($providerCode) {
            'sber' => ['qr', 'payment_link', 'messenger', 'email'],
            'modulbank' => ['payment_link', 'messenger', 'email'],
            default => ['payment_link', 'messenger', 'email'],
        };
    }

    #[OA\Post(
        path: '/invoices/{id}/cancel',
        summary: 'Отменить счёт',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт отменён'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Счёт оплачен/отменён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function cancel(#[RouteArgument] int $id): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        try {
            $invoice = $this->service->cancel($id);
        } catch (InvoiceCannotBeCancelledException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($invoice, $this->presenter());
    }

    #[OA\Parameter(
        name: 'Idempotency-Key',
        in: 'header',
        required: false,
        description: 'Ключ идемпотентности: 8..255 символов (A-Z, a-z, 0-9, `.`, `_`, `:`, `-`). Повтор запроса с тем же ключом и тем же телом возвращает сохранённый ответ и НЕ выполняет операцию повторно; в ответе будет заголовок `Idempotency-Replayed`. Срок жизни ключа — 24 часа.',
        schema: new OA\Schema(type: 'string', minLength: 8, maxLength: 255),
    )]
    #[OA\Post(
        path: '/invoices/{id}/payments',
        summary: 'Зарегистрировать платёж по счёту',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['amount', 'walletId', 'date'],
                properties: [
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Копейки'),
                    new OA\Property(property: 'walletId', type: 'integer'),
                    new OA\Property(property: 'date', type: 'string', format: 'date'),
                    new OA\Property(property: 'transactionId', type: 'integer', nullable: true, description: 'Связать существующую транзакцию вместо создания новой'),
                    new OA\Property(property: 'method', type: 'string', enum: ['manual'], nullable: true, description: 'Способ проведения: ручная регистрация поступления'),
                    new OA\Property(property: 'source', type: 'string', enum: ['invoice', 'deal', 'bank'], nullable: true, description: 'Источник платежа: счёт, сделка или банк'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Платёж зарегистрирован'),
            new OA\Response(response: 404, description: 'Счёт/кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Счёт отменён/оплачен', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Превышение остатка/ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function payments(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $body = $request->getParsedBody();
            /** @var array<string, mixed> $data */
            $data = is_array($body) ? $body : [];

            $check = $this->validator->validate($data, [
                'amount' => [new Required(), new Integer(min: 1)],
                'walletId' => [new Required(), new Integer(min: 1)],
                'date' => [new Required(), new Date(format: 'php:Y-m-d')],
                'transactionId' => [new Integer(min: 1, skipOnEmpty: true)],
                'method' => [new In(['manual'], skipOnEmpty: true)],
                'source' => [new In(InvoicePaymentSource::values(), skipOnEmpty: true)],
            ]);
            if (!$check->isValid()) {
                return $this->responseFactory->failValidation($check);
            }

            $payment = $this->service->registerPayment(
                $id,
                (int) $data['amount'],
                new \DateTimeImmutable((string) $data['date']),
                (int) $data['walletId'],
                isset($data['transactionId'])
                    ? (int) $data['transactionId']
                    : null,
                isset($data['method']) ? (string) $data['method'] : null,
                isset($data['source']) ? (string) $data['source'] : null,
            );

            return $this->responseFactory
                ->success($payment, new InvoicePaymentPresenter())
                ->withStatus(Status::CREATED);
        } catch (InvoiceCannotBeCancelledException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvoiceAlreadyPaidException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvoicePaymentExceedsAmountException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Get(
        path: '/invoices/{id}/payments',
        summary: 'Платежи по счёту',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Платежи счёта'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function paymentsList(#[RouteArgument] int $id): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        return $this->responseFactory->success(
            $this->service->getPayments($id),
            new CollectionPresenter(new InvoicePaymentPresenter()),
        );
    }

    #[OA\Get(
        path: '/invoices/{id}/outstanding',
        summary: 'Остаток к оплате',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Остаток'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function outstanding(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $outstanding = $this->service->getOutstanding($id);
        } catch (\App\Module\Invoice\Domain\Exception\InvoiceNotFoundException $e) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        return $this->responseFactory->success(['outstanding' => $outstanding]);
    }

    #[OA\Get(
        path: '/invoices/{id}/pdf',
        summary: 'Скачать счёт в PDF',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'PDF-документ', content: new OA\MediaType(mediaType: 'application/pdf')),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function pdf(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $invoice = $this->service->findById($id);

        if ($invoice === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        $counterpartyId = $invoice->getCounterpartyId();
        $counterparty = $counterpartyId === null
            ? null
            : $this->counterpartyRepository->findById($counterpartyId);

        try {
            $contents = $this->pdfGenerator->invoice(
                $invoice,
                $counterparty?->getName(),
                PdfTemplateRequest::templateId($request),
            );
        } catch (DocumentTemplateResolutionException $exception) {
            return $this->pdfTemplateErrors->respond($exception);
        }

        return $this->pdfResponse($contents, PdfFilename::pdf('Счет', $invoice->getNumber(), $invoice->getIssuedAt(), 'invoice'));
    }

    #[OA\Get(
        path: '/invoices/{id}/act/pdf',
        summary: 'Скачать акт выполненных работ по счёту в PDF',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'PDF-документ', content: new OA\MediaType(mediaType: 'application/pdf')),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function actPdf(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $invoice = $this->service->findById($id);

        if ($invoice === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        $counterpartyId = $invoice->getCounterpartyId();
        $counterparty = $counterpartyId === null
            ? null
            : $this->counterpartyRepository->findById($counterpartyId);

        try {
            $contents = $this->pdfGenerator->act(
                $invoice,
                $counterparty?->getName(),
                PdfTemplateRequest::templateId($request),
            );
        } catch (DocumentTemplateResolutionException $exception) {
            return $this->pdfTemplateErrors->respond($exception);
        }

        return $this->pdfResponse($contents, PdfFilename::pdf('Акт', $invoice->getNumber(), $invoice->getIssuedAt(), 'act'));
    }

    private function pdfResponse(string $contents, PdfFilename $fileName): ResponseInterface
    {
        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Length', (string) strlen($contents))
            ->withHeader('Content-Disposition', $fileName->contentDisposition());
    }

    #[OA\Delete(
        path: '/invoices/{id}',
        summary: 'Удалить счёт',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт удалён'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Есть платежи', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $existing = $this->service->findById($id);
        if ($existing === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $existing->getProjectId())) {
            return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
        }

        try {
            $this->service->delete($id);
        } catch (InvoiceCannotBeCancelledException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Post(
        path: '/invoices/{id}/restore',
        summary: 'Восстановить счёт (soft delete)',
        tags: ['Invoice'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт восстановлен'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->restore($id);
        } catch (\App\Module\Invoice\Domain\Exception\InvoiceNotFoundException) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        return $this->responseFactory->success(['restored' => true]);
    }

}