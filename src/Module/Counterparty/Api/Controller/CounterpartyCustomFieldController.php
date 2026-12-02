<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Api\Controller;

use App\Shared\CustomField\Api\CustomFieldDefinitionEndpoint;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

final readonly class CounterpartyCustomFieldController
{
    public function __construct(
        private CustomFieldDefinitionEndpoint $endpoint,
    ) {
    }

    #[OA\Get(
        path: '/counterparty-custom-fields',
        summary: 'Пользовательские поля контрагентов',
        description: 'Определения полей в порядке sortOrder. includeArchived доступен только admin.',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(
                name: 'includeArchived',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'boolean'),
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список полей с usageCount'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        return $this->endpoint->index(CustomFieldEntityType::Counterparty, $request);
    }

    #[OA\Post(
        path: '/counterparty-custom-fields',
        summary: 'Создать пользовательское поле контрагента',
        description: 'Код неизменяем. Дубликаты code/name — 409. Admin only.',
        tags: ['Counterparty'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(type: 'object', additionalProperties: true),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Поле создано'),
            new OA\Response(response: 409, description: 'Дубликат кода или имени'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        return $this->endpoint->create(CustomFieldEntityType::Counterparty, $request);
    }

    #[OA\Patch(
        path: '/counterparty-custom-fields/{id}',
        summary: 'Обновить пользовательское поле контрагента',
        description: 'code неизменяем; type нельзя менять при наличии значений (409). Admin only.',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(type: 'object', additionalProperties: true),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Поле обновлено'),
            new OA\Response(response: 404, description: 'Поле не найдено'),
            new OA\Response(response: 409, description: 'Дубликат или смена типа используемого поля'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        return $this->endpoint->update(CustomFieldEntityType::Counterparty, $request, $id);
    }

    #[OA\Delete(
        path: '/counterparty-custom-fields/{id}',
        summary: 'Удалить или архивировать пользовательское поле контрагента',
        description: 'Поле со значениями архивируется (isActive=false), значения сохраняются. Admin only.',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: '{archived, usageCount}'),
            new OA\Response(response: 404, description: 'Поле не найдено'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        return $this->endpoint->delete(CustomFieldEntityType::Counterparty, $id);
    }

    #[OA\Post(
        path: '/counterparty-custom-fields/reorder',
        summary: 'Изменить порядок пользовательских полей контрагентов',
        description: 'Принимает полный упорядоченный список id в fieldIds (или ids). Admin only.',
        tags: ['Counterparty'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['fieldIds'],
                properties: [
                    new OA\Property(
                        property: 'fieldIds',
                        type: 'array',
                        items: new OA\Items(type: 'integer', minimum: 1),
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Поля переупорядочены'),
            new OA\Response(response: 422, description: 'Некорректный список'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function reorder(ServerRequestInterface $request): ResponseInterface
    {
        return $this->endpoint->reorder(CustomFieldEntityType::Counterparty, $request);
    }
}
