<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Counterparty\Api\Presenter\CounterpartyRequisitePresenter;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyRequisiteNotFoundException;
use App\Module\Counterparty\Domain\Service\CounterpartyRequisiteServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

/**
 * Банковские реквизиты контрагентов.
 */
final readonly class CounterpartyRequisiteController
{
    public function __construct(
        private CounterpartyRequisiteServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $counterpartyId = isset($query['counterpartyId']) && $query['counterpartyId'] !== ''
            ? (int) $query['counterpartyId']
            : null;

        try {
            $items = $this->service->findAll($counterpartyId);
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        return $this->responseFactory->success($items, new CollectionPresenter(new CounterpartyRequisitePresenter()));
    }

    public function list(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $items = $this->service->listByCounterparty($id);
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        return $this->responseFactory->success($items, new CollectionPresenter(new CounterpartyRequisitePresenter()));
    }

    public function create(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);
        $result = $this->validator->validate($data, $this->createRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $requisite = $this->service->create($id, $data);
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (\InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($requisite, new CounterpartyRequisitePresenter())
            ->withStatus(Status::CREATED);
    }

    public function update(
        #[RouteArgument] int $id,
        #[RouteArgument] int $requisiteId,
        ServerRequestInterface $request,
    ): ResponseInterface {
        $data = $this->parsedBody($request);
        $rules = $this->updateRules($data);
        if ($rules === []) {
            return $this->responseFactory->fail('Nothing to update: no fields provided.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $changes = [];
        foreach ($rules as $key => $_) {
            $changes[$key] = $data[$key];
        }

        try {
            $this->service->update($id, $requisiteId, $changes);
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (CounterpartyRequisiteNotFoundException) {
            return $this->responseFactory->notFound('Counterparty requisite not found.');
        } catch (\InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $requisite = $this->service->findById($requisiteId);

        return $this->responseFactory->success($requisite, new CounterpartyRequisitePresenter());
    }

    public function delete(#[RouteArgument] int $id, #[RouteArgument] int $requisiteId): ResponseInterface
    {
        try {
            $this->service->delete($id, $requisiteId);
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (CounterpartyRequisiteNotFoundException) {
            return $this->responseFactory->notFound('Counterparty requisite not found.');
        }

        return $this->responseFactory->success();
    }

    /**
     * @return array<string, list<\Yiisoft\Validator\RuleInterface>>
     */
    private function createRules(): array
    {
        return [
            'name' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'bankName' => [new Required(), new StringValue(), new Length(max: 255)],
            'bankBik' => [new Required(), new StringValue(), new Regex('/^\d{9}$/')],
            'bankAccount' => [new Required(), new StringValue(), new Regex('/^\d{20}$/')],
            'bankCorrespondentAccount' => [new Required(), new StringValue(), new Regex('/^\d{20}$/')],
            'isDefault' => [new BooleanValue(skipOnEmpty: true)],
            'sortOrder' => [new Integer(skipOnEmpty: true)],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, list<\Yiisoft\Validator\RuleInterface>>
     */
    private function updateRules(array $data): array
    {
        $rules = [];
        foreach ([
            'name' => [new StringValue(), new Length(max: 255)],
            'bankName' => [new Required(), new StringValue(), new Length(max: 255)],
            'bankBik' => [new Required(), new StringValue(), new Regex('/^\d{9}$/')],
            'bankAccount' => [new Required(), new StringValue(), new Regex('/^\d{20}$/')],
            'bankCorrespondentAccount' => [new Required(), new StringValue(), new Regex('/^\d{20}$/')],
            'isDefault' => [new BooleanValue()],
            'sortOrder' => [new Integer(skipOnEmpty: true)],
        ] as $key => $fieldRules) {
            if (array_key_exists($key, $data)) {
                $rules[$key] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    private function parsedBody(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}
