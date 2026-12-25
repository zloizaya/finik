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

namespace App\Module\Payroll\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Payroll\Api\Presenter\PayrollPolicyPresenter;
use App\Module\Payroll\Domain\Enum\PayrollPolicyStatus;
use App\Module\Payroll\Domain\Exception\PayrollPolicyExistsException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyNotFoundException;
use App\Module\Payroll\Domain\Service\PayrollPolicyServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class PayrollPolicyController
{
    public function __construct(
        private PayrollPolicyServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/payroll/policies',
        summary: 'Список политик ФОТ',
        tags: ['Payroll'],
        responses: [
            new OA\Response(response: 200, description: 'Список политик'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->service->findAll(),
            new CollectionPresenter(new PayrollPolicyPresenter()),
        );
    }

    #[OA\Get(
        path: '/payroll/policies/current',
        summary: 'Действующая политика ФОТ на дату',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Действующая политика'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Политика не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function current(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $date = isset($query['date']) && $query['date'] !== ''
            ? new DateTimeImmutable((string) $query['date'], new DateTimeZone('UTC'))
            : new DateTimeImmutable('today', new DateTimeZone('UTC'));

        try {
            $policy = $this->service->findCurrent($date);
        } catch (PayrollPolicyMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::NOT_FOUND);
        }

        return $this->responseFactory->success($policy, new PayrollPolicyPresenter());
    }

    #[OA\Get(
        path: '/payroll/policies/{id}',
        summary: 'Политика ФОТ по id',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Политика'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Политика не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $policy = $this->service->findById($id);
        } catch (PayrollPolicyNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($policy, new PayrollPolicyPresenter());
    }

    #[OA\Post(
        path: '/payroll/policies',
        summary: 'Создать политику ФОТ',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'name', type: 'string', example: 'Политика ФОТ 2026'),
                new OA\Property(property: 'effectiveFrom', type: 'string', format: 'date', example: '2026-01-01'),
                new OA\Property(property: 'status', type: 'string', enum: ['active', 'archived'], example: 'active'),
                new OA\Property(property: 'config', type: 'object'),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Политика создана'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Политика с этой датой уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'effectiveFrom' => [new Required(), new Date(format: 'php:Y-m-d')],
            'status' => [new In(PayrollPolicyStatus::values(), skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        if (!is_array($data['config'] ?? null)) {
            return $this->responseFactory->fail('config: must be an object.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            $policy = $this->service->create($data);
        } catch (PayrollPolicyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($policy, new PayrollPolicyPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/payroll/policies/{id}',
        summary: 'Изменить политику ФОТ',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(property: 'effectiveFrom', type: 'string', format: 'date'),
                new OA\Property(property: 'status', type: 'string', enum: ['active', 'archived']),
                new OA\Property(property: 'config', type: 'object'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Политика изменена'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Политика не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Политика с этой датой уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 255)];
        }
        if (array_key_exists('effectiveFrom', $data)) {
            $rules['effectiveFrom'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('status', $data)) {
            $rules['status'] = [new In(PayrollPolicyStatus::values())];
        }
        if ($rules === [] && !array_key_exists('config', $data)) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        if (array_key_exists('config', $data) && !is_array($data['config'])) {
            return $this->responseFactory->fail('config: must be an object.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $policy = $this->service->update($id, $data);
        } catch (PayrollPolicyNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPolicyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($policy, new PayrollPolicyPresenter());
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        /** @var array<array-key, mixed> $data */
        $data = $request->getParsedBody();

        return $data;
    }
}
