<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Exception\EmployeeDocumentKindConflictException;
use App\Module\Employee\Domain\Exception\EmployeeDocumentKindNotFoundException;
use App\Module\Employee\Domain\Service\EmployeeDocumentServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class EmployeeDocumentKindController
{
    public function __construct(
        private EmployeeDocumentServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/employee-document-kinds',
        summary: 'Список видов документов сотрудника',
        tags: ['EmployeeDocument'],
        parameters: [
            new OA\Parameter(name: 'activeOnly', in: 'query', schema: new OA\Schema(type: 'boolean')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список видов документов'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'activeOnly' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $activeOnly = ($query['activeOnly'] ?? false) === true || ($query['activeOnly'] ?? '') === '1';

        return $this->responseFactory->success($this->service->findKinds($activeOnly));
    }

    #[OA\Post(
        path: '/employee-document-kinds',
        summary: 'Создать вид документа сотрудника',
        tags: ['EmployeeDocument'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['code', 'name'],
            properties: [
                new OA\Property(property: 'code', type: 'string', example: 'international_passport'),
                new OA\Property(property: 'name', type: 'string', example: 'Загранпаспорт'),
                new OA\Property(property: 'requiresExpiry', type: 'boolean', example: true),
                new OA\Property(property: 'sort', type: 'integer', example: 10),
                new OA\Property(property: 'isActive', type: 'boolean', example: true),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Вид документа создан'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Код уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->responseFactory->fail('body: Invalid JSON body.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $allRules = [
            'code' => [new Required(), new StringValue(), new Regex('/^[a-z][a-z0-9_-]{1,63}$/')],
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'requiresExpiry' => [new BooleanValue()],
            'sort' => [new Integer(min: 0)],
            'isActive' => [new BooleanValue()],
        ];
        $rules = [];
        foreach ($allRules as $field => $fieldRules) {
            if (array_key_exists($field, $body) || $field === 'code' || $field === 'name') {
                if (($body[$field] ?? null) !== null) {
                    $rules[$field] = $fieldRules;
                }
            }
        }
        $result = $this->validator->validate($body, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $payload = [
            'code' => (string) $body['code'],
            'name' => (string) $body['name'],
        ];
        foreach (['requiresExpiry', 'sort', 'isActive'] as $field) {
            if (array_key_exists($field, $body)) {
                $payload[$field] = $body[$field];
            }
        }

        try {
            $kind = $this->service->createKind($payload, $this->currentUser->get());
        } catch (EmployeeDocumentKindConflictException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($kind)->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/employee-document-kinds/{id}',
        summary: 'Изменить вид документа сотрудника',
        tags: ['EmployeeDocument'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Вид документа изменён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Вид документа не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Код уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || $body === []) {
            return $this->responseFactory->fail(
                'body: Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $allRules = [
            'code' => [new StringValue(), new Regex('/^[a-z][a-z0-9_-]{1,63}$/')],
            'name' => [new StringValue(), new Length(min: 1, max: 255)],
            'requiresExpiry' => [new BooleanValue()],
            'sort' => [new Integer(min: 0)],
            'isActive' => [new BooleanValue()],
        ];
        $rules = [];
        foreach ($allRules as $field => $fieldRules) {
            if (array_key_exists($field, $body)) {
                $rules[$field] = $fieldRules;
            }
        }
        $result = $this->validator->validate($body, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $allowed = ['code', 'name', 'requiresExpiry', 'sort', 'isActive'];
        $payload = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $body)) {
                $payload[$field] = $body[$field];
            }
        }

        try {
            $kind = $this->service->updateKind($id, $payload, $this->currentUser->get());
        } catch (EmployeeDocumentKindNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (EmployeeDocumentKindConflictException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($kind);
    }
}
