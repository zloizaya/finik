<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\LegalEntity\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\LegalEntity\Api\Presenter\LegalEntityRequisitePresenter;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityRequisiteNotFoundException;
use App\Module\LegalEntity\Domain\Service\LegalEntityRequisiteServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

/**
 * Банковские реквизиты юридических лиц.
 */
final readonly class LegalEntityRequisiteController
{
    public function __construct(
        private LegalEntityRequisiteServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $legalEntityId = isset($query['legalEntityId']) && $query['legalEntityId'] !== ''
            ? (int) $query['legalEntityId']
            : null;

        try {
            $items = $this->service->findAll($legalEntityId);
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->responseFactory->success($items, new CollectionPresenter(new LegalEntityRequisitePresenter()));
    }

    public function list(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $items = $this->service->listByLegalEntity($id);
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->responseFactory->success($items, new CollectionPresenter(new LegalEntityRequisitePresenter()));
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
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        } catch (\InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($requisite, new LegalEntityRequisitePresenter())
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
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        } catch (LegalEntityRequisiteNotFoundException) {
            return $this->responseFactory->notFound('Legal entity requisite not found.');
        } catch (\InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $requisite = $this->service->findById($requisiteId);

        return $this->responseFactory->success($requisite, new LegalEntityRequisitePresenter());
    }

    public function delete(#[RouteArgument] int $id, #[RouteArgument] int $requisiteId): ResponseInterface
    {
        try {
            $this->service->delete($id, $requisiteId);
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        } catch (LegalEntityRequisiteNotFoundException) {
            return $this->responseFactory->notFound('Legal entity requisite not found.');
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
            'bankName' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'bankBik' => [new StringValue(skipOnEmpty: true), new Length(max: 9, skipOnEmpty: true)],
            'bankAccount' => [new StringValue(skipOnEmpty: true), new Length(max: 34, skipOnEmpty: true)],
            'bankCorrespondentAccount' => [new StringValue(skipOnEmpty: true), new Length(max: 34, skipOnEmpty: true)],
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
            'name' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'bankName' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'bankBik' => [new StringValue(skipOnEmpty: true), new Length(max: 9, skipOnEmpty: true)],
            'bankAccount' => [new StringValue(skipOnEmpty: true), new Length(max: 34, skipOnEmpty: true)],
            'bankCorrespondentAccount' => [new StringValue(skipOnEmpty: true), new Length(max: 34, skipOnEmpty: true)],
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
