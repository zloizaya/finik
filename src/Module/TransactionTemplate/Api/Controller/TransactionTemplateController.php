<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Transaction\Api\Presenter\TransactionPresenter;
use App\Module\TransactionTemplate\Api\Presenter\TransactionTemplatePresenter;
use App\Module\TransactionTemplate\Domain\Entity\TransactionTemplate;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateAccessDeniedException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateInvalidTransferException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateNameAlreadyExistsException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateNotFoundException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateValidationException;
use App\Module\TransactionTemplate\Application\Service\TransactionTemplateServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;
use function is_int;
use function is_string;

final readonly class TransactionTemplateController
{
    public function __construct(
        private TransactionTemplateServiceInterface $service,
        private TransactionTemplatePresenter $presenter,
        private CounterpartyRepositoryInterface $counterparties,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {}

    #[OA\Get(path: '/transaction-templates', summary: 'Список шаблонов операций', tags: ['TransactionTemplate'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')), new OA\Response(response: 401, description: 'Unauthorized', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'))])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'type' => [new In(TransactionTemplate::TYPES, skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'access' => [new In(['shared', 'personal'], skipOnEmpty: true)],
            'sort' => [new In(['updatedAt', 'name', 'amount'], skipOnEmpty: true)],
            'order' => [new In(['asc', 'desc'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $type = null;
        if (isset($query['type']) && is_string($query['type'])) {
            $type = $query['type'];
        }
        $search = null;
        if (isset($query['search']) && is_string($query['search'])) {
            $search = $query['search'];
        }
        $walletId = null;
        if (isset($query['walletId']) && is_numeric($query['walletId'])) {
            $walletId = (int) $query['walletId'];
        }
        $access = null;
        if (isset($query['access']) && is_string($query['access'])) {
            $access = $query['access'];
        }
        $sort = null;
        if (isset($query['sort']) && is_string($query['sort'])) {
            $sort = $query['sort'];
        }
        $order = null;
        if (isset($query['order']) && is_string($query['order'])) {
            $order = $query['order'];
        }

        return $this->responseFactory->paginated(
            $this->service->findPage(
                PaginationParams::fromQuery($query),
                $this->userId($request),
                $type,
                $search,
                $walletId,
                $access,
                $sort,
                $order,
            ),
            $this->presenter,
        );
    }

    #[OA\Post(path: '/transaction-templates', summary: 'Создать шаблон операции', tags: ['TransactionTemplate'], responses: [new OA\Response(response: 201, description: 'Created', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')), new OA\Response(response: 409, description: 'Conflict', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')), new OA\Response(response: 422, description: 'Validation error', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'))])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->rules(requireName: true, requireType: true));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            return $this->responseFactory
                ->success($this->presenter->present($this->service->create($data, $this->userId($request))))
                ->withStatus(Status::CREATED);
        } catch (TransactionTemplateNameAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (TransactionTemplateAccessDeniedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::FORBIDDEN);
        } catch (TransactionTemplateInvalidTransferException | TransactionTemplateValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Get(path: '/transaction-templates/{id}', summary: 'Шаблон операции по id', tags: ['TransactionTemplate'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')), new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')), new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'))])]
    public function view(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->responseFactory->success(
                $this->presenter->present($this->service->findById($id, $this->userId($request))),
            );
        } catch (TransactionTemplateNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TransactionTemplateAccessDeniedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::FORBIDDEN);
        }
    }

    #[OA\Patch(path: '/transaction-templates/{id}', summary: 'Обновить шаблон операции', tags: ['TransactionTemplate'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')), new OA\Response(response: 409, description: 'Conflict', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')), new OA\Response(response: 422, description: 'Validation error', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'))])]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->rules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            return $this->responseFactory->success(
                $this->presenter->present($this->service->update($id, $data, $this->userId($request))),
            );
        } catch (TransactionTemplateNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TransactionTemplateAccessDeniedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::FORBIDDEN);
        } catch (TransactionTemplateNameAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (TransactionTemplateInvalidTransferException | TransactionTemplateValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Delete(path: '/transaction-templates/{id}', summary: 'Удалить шаблон операции', tags: ['TransactionTemplate'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')), new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'))])]
    public function delete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $this->service->delete($id, $this->userId($request));

            return $this->responseFactory->success(['deleted' => true]);
        } catch (TransactionTemplateNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TransactionTemplateAccessDeniedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::FORBIDDEN);
        }
    }

    #[OA\Post(path: '/transaction-templates/{id}/apply', summary: 'Применить шаблон операции', tags: ['TransactionTemplate'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')), new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')), new OA\Response(response: 422, description: 'Validation error', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'))])]
    public function apply(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, [
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'amount' => [new Integer(min: 1, skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'toWalletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'vatIncluded' => [new BooleanValue(skipOnEmpty: true)],
            'type' => [new In(TransactionTemplate::TYPES, skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        if (isset($data['date']) && is_string($data['date'])) {
            $data['date'] = new DateTimeImmutable($data['date'], new DateTimeZone('UTC'));
        }

        try {
            $transaction = $this->service->apply($id, $data, $this->userId($request));
            $presenter = new TransactionPresenter($this->counterparties);

            return $this->responseFactory->success($presenter->present($transaction));
        } catch (TransactionTemplateNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TransactionTemplateAccessDeniedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::FORBIDDEN);
        } catch (TransactionTemplateInvalidTransferException | TransactionTemplateValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function rules(bool $requireName = false, bool $requireType = false): array
    {
        return [
            'name' => [
                ...($requireName ? [new Required()] : []),
                new StringValue(skipOnEmpty: !$requireName),
                new Length(max: 255, skipOnEmpty: !$requireName),
            ],
            'type' => [
                ...($requireType ? [new Required()] : []),
                new In(TransactionTemplate::TYPES, skipOnEmpty: !$requireType),
            ],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'toWalletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'amount' => [new Integer(min: 1, skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'vatIncluded' => [new BooleanValue(skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'isShared' => [new BooleanValue(skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return [];
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function userId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('userId');
        if (is_int($userId)) {
            return $userId;
        }

        return is_string($userId) && ctype_digit($userId) ? (int) $userId : 0;
    }
}
