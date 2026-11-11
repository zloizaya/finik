<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Accounting\Api\AccountingApiExceptionMapper;
use App\Module\Accounting\Api\Presenter\AccountingEntryPresenter;
use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Accounting\Domain\Service\PostingServiceInterface;
use App\Module\Accounting\Domain\ValueObject\PostingDraft;
use App\Module\Accounting\Domain\ValueObject\PostingLine;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use DateTimeZone;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Count;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Nested;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;
use function is_string;

/**
 * Журнал проводок: список, просмотр, ручная проводка, проведение и сторно.
 */
final readonly class AccountingEntryController
{
    public function __construct(
        private PostingServiceInterface $postingService,
        private AccountingEntryRepositoryInterface $entries,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private AccountingEntryPresenter $presenter,
        private AccountingApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/accounting/entries',
        summary: 'Список проводок',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'posted', 'reversed', 'failed'])),
            new OA\Parameter(name: 'dealId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'sourceEntityType', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница проводок', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'status' => [new In(EntryStatus::values(), skipOnEmpty: true)],
            'dealId' => [new Integer(min: 1, skipOnEmpty: true)],
            'sourceEntityType' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
        ] + PaginationParams::rules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = $this->parseDate(isset($query['from']) ? (string) $query['from'] : null);
        $to = $this->parseDate(isset($query['to']) ? (string) $query['to'] : null);
        if ($from !== null && $to !== null && $from > $to) {
            return $this->responseFactory->fail(
                'From date must not be later than To date.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $page = $this->entries->findPage(
            PaginationParams::fromQuery($query),
            $from,
            $to,
            isset($query['status']) ? EntryStatus::from((string) $query['status']) : null,
            isset($query['dealId']) ? (int) $query['dealId'] : null,
            isset($query['sourceEntityType']) ? (string) $query['sourceEntityType'] : null,
        );

        $entryIds = [];
        foreach ($page->getItems() as $entry) {
            $entryIds[] = (int) $entry->getId();
        }
        $linesByEntry = $this->entries->findLinesByEntryIds($entryIds);

        $items = [];
        foreach ($page->getItems() as $entry) {
            $items[] = [
                'entry' => $entry,
                'lines' => $linesByEntry[(int) $entry->getId()] ?? [],
            ];
        }

        return $this->responseFactory->success([
            'items' => (new CollectionPresenter($this->presenter))->present($items),
            'total' => $page->getTotal(),
            'page' => $page->getPage(),
            'perPage' => $page->getPerPage(),
            'pages' => $page->getPages(),
        ]);
    }

    #[OA\Get(
        path: '/accounting/entries/{id}',
        summary: 'Проводка по id',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Проводка со строками', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Проводка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $entry = $this->entries->findById($id);
        if ($entry === null) {
            return $this->errors->toResponse(AccountingNotFoundException::forEntry($id));
        }

        return $this->responseFactory->success($this->presentEntry($entry), $this->presenter);
    }

    #[OA\Post(
        path: '/accounting/entries',
        summary: 'Создать ручную проводку (черновик)',
        description: 'Проверяет, что сумма дебета равна сумме кредита, счета активны, период открыт.',
        tags: ['Accounting'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'entryDate', type: 'string', format: 'date', example: '2026-11-10'),
                    new OA\Property(property: 'description', type: 'string', example: 'Ручная проводка'),
                    new OA\Property(property: 'dealId', type: 'integer', nullable: true),
                    new OA\Property(
                        property: 'lines',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'accountId', type: 'integer'),
                                new OA\Property(property: 'debit', type: 'integer', example: 10000),
                                new OA\Property(property: 'credit', type: 'integer', example: 0),
                                new OA\Property(property: 'currency', type: 'string', example: 'RUB'),
                                new OA\Property(property: 'memo', type: 'string', nullable: true),
                            ],
                        ),
                    ),
                ],
                required: ['entryDate', 'description', 'lines'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Черновик создан', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Период закрыт', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Несбалансированная проводка/ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $result = $this->validator->validate($data, [
            'entryDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'description' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'dealId' => [new Integer(min: 1, skipOnEmpty: true)],
            'lines' => [
                new Required(),
                new Count(min: 1),
                new Each([
                    new Nested([
                        'accountId' => [new Required(), new Integer(min: 1)],
                        'debit' => [new Integer(min: 0, skipOnEmpty: true)],
                        'credit' => [new Integer(min: 0, skipOnEmpty: true)],
                        'currency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
                        'memo' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
                        'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
                        'dealId' => [new Integer(min: 1, skipOnEmpty: true)],
                    ]),
                ]),
            ],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $lines = [];
        foreach ((array) $data['lines'] as $line) {
            if (!is_array($line)) {
                continue;
            }

            $lines[] = new PostingLine(
                accountId: (int) $line['accountId'],
                debit: isset($line['debit']) ? (int) $line['debit'] : 0,
                credit: isset($line['credit']) ? (int) $line['credit'] : 0,
                currency: is_string($line['currency'] ?? null) ? (string) $line['currency'] : 'RUB',
                memo: is_string($line['memo'] ?? null) ? (string) $line['memo'] : null,
                counterpartyId: isset($line['counterpartyId']) ? (int) $line['counterpartyId'] : null,
                dealId: isset($line['dealId']) ? (int) $line['dealId'] : null,
            );
        }

        try {
            $draft = new PostingDraft(
                entryDate: $this->parseDate((string) $data['entryDate']) ?? new DateTimeImmutable('today'),
                description: (string) $data['description'],
                lines: $lines,
                eventType: AccountingEventType::Manual,
                dealId: isset($data['dealId']) ? (int) $data['dealId'] : null,
                createdBy: $this->currentUser->get(),
            );
            $entry = $this->postingService->createDraft($draft);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($this->presentEntry($entry), $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Post(
        path: '/accounting/entries/{id}/post',
        summary: 'Провести черновик',
        description: 'draft → posted. 409, если период закрыт или проводка уже проведена.',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Проводка проведена', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Проводка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Закрытый период/неверный статус', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function post(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $entry = $this->postingService->post($id, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($this->presentEntry($entry), $this->presenter);
    }

    #[OA\Post(
        path: '/accounting/entries/{id}/reverse',
        summary: 'Сторнировать проводку',
        description: 'Создаёт обратную проводку; исходная переходит в статус reversed.',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Обратная проводка', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Проводка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Проводка не проведена/уже сторнирована', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function reverse(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $entry = $this->postingService->reverse($id, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($this->presentEntry($entry), $this->presenter);
    }

    /**
     * @return array{entry: AccountingEntry, lines: list<\App\Module\Accounting\Domain\Entity\AccountingEntryLine>}
     */
    private function presentEntry(AccountingEntry $entry): array
    {
        $entryId = (int) $entry->getId();

        return [
            'entry' => $entry,
            'lines' => $entryId > 0 ? $this->entries->findLines($entryId) : [],
        ];
    }

    private function parseDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC')) ?: null;
    }
}
