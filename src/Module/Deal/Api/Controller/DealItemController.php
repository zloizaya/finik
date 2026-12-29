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

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealItemPresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Service\DealItemServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class DealItemController
{
    private const FIELDS = [
        'name',
        'quantity',
        'price',
        'unit',
        'productId',
        'vatRate',
        'discountPercent',
        'sortOrder',
    ];

    public function __construct(
        private DealItemServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealItemPresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {
    }

    #[OA\Get(
        path: '/deals/{id}/items',
        summary: 'Позиции сделки',
        tags: ['Deal'],
        responses: [new OA\Response(response: 200, description: 'Список позиций')],
    )]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $items = $this->service->list($id);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success(
            $items,
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/deals/{id}/items',
        summary: 'Добавить позицию сделки',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 201, description: 'Позиция добавлена'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->payload($request);
        $result = $this->validator->validate($data, $this->rules(false));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $item = $this->service->add($id, $this->typedPayload($data), $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($item, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/deals/{id}/items/{itemId}',
        summary: 'Изменить позицию сделки',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Позиция изменена'),
            new OA\Response(response: 404, description: 'Позиция не найдена'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(
        ServerRequestInterface $request,
        #[RouteArgument] int $id,
        #[RouteArgument] int $itemId,
    ): ResponseInterface {
        $data = $this->payload($request);
        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $result = $this->validator->validate($data, $this->rules(true, $data));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $item = $this->service->update($id, $itemId, $this->typedPayload($data), $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($item, $this->presenter);
    }

    #[OA\Delete(
        path: '/deals/{id}/items/{itemId}',
        summary: 'Удалить позицию сделки',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Позиция удалена'),
            new OA\Response(response: 404, description: 'Позиция не найдена'),
        ],
    )]
    public function delete(#[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        try {
            $this->service->delete($id, $itemId, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success();
    }

    #[OA\Put(
        path: '/deals/{id}/items',
        summary: 'Заменить все позиции сделки',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Позиции заменены'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function replace(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];
        $rawItems = $data['items'] ?? null;
        if (!is_array($rawItems)) {
            return $this->responseFactory->fail(
                'Field "items" must be an array.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $items = [];
        foreach ($rawItems as $rawItem) {
            if (!is_array($rawItem)) {
                return $this->responseFactory->fail(
                    'Each item must be an object.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $result = $this->validator->validate($rawItem, $this->rules(false));
            if (!$result->isValid()) {
                return $this->responseFactory->failValidation($result);
            }
            $items[] = $this->typedPayload($rawItem);
        }

        try {
            $saved = $this->service->replace($id, $items, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success(
            $saved,
            new CollectionPresenter($this->presenter),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        return DealInput::only($data, self::FIELDS);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, list<object>>
     */
    private function rules(bool $partial, array $data = []): array
    {
        $all = [
            'name' => [new StringValue(), new Length(min: 1, max: 255)],
            'quantity' => [new StringValue(), new Regex('/^\d{1,11}(?:[.,]\d{1,4})?$/')],
            'price' => [new Integer(min: 0)],
            'unit' => [new StringValue(skipOnEmpty: true), new Length(min: 1, max: 16, skipOnEmpty: true)],
            'productId' => [new Integer(min: 1, skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'discountPercent' => [new Integer(
                min: 0,
                max: 100,
                incorrectInputMessage: 'Скидка должна быть целым числом от 0 до 100%.',
                notNumberMessage: 'Скидка должна быть целым числом от 0 до 100%.',
                lessThanMinMessage: 'Скидка должна быть от 0 до 100%.',
                greaterThanMaxMessage: 'Скидка должна быть от 0 до 100%.',
                skipOnEmpty: true,
            )],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
        ];

        if (!$partial) {
            $all['name'][] = new Required();
            $all['quantity'][] = new Required();
            $all['price'][] = new Required();

            return $all;
        }

        $rules = [];
        foreach ($all as $field => $fieldRules) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function typedPayload(array $data): array
    {
        if (array_key_exists('quantity', $data)) {
            $data['quantity'] = (string) $data['quantity'];
        }
        if (array_key_exists('price', $data)) {
            $data['price'] = (int) $data['price'];
        }
        if (array_key_exists('productId', $data) && $data['productId'] !== null) {
            $data['productId'] = (int) $data['productId'];
        }
        if (array_key_exists('vatRate', $data) && $data['vatRate'] !== null) {
            $data['vatRate'] = (int) $data['vatRate'];
        }
        if (array_key_exists('discountPercent', $data)
            && $data['discountPercent'] !== null
            && $data['discountPercent'] !== ''
        ) {
            $data['discountPercent'] = (int) $data['discountPercent'];
        }
        if (array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null) {
            $data['sortOrder'] = (int) $data['sortOrder'];
        }

        return $data;
    }
}
