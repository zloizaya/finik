<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException;
use App\Module\Employee\Domain\Enum\HrOrderStatus;
use App\Module\Employee\Domain\Enum\HrOrderType;
use App\Module\Employee\Domain\Exception\HrOrderConflictException;
use App\Module\Employee\Domain\Exception\HrOrderNotFoundException;
use App\Module\Employee\Domain\Service\HrOrderServiceInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Pdf\Api\PdfTemplateErrorResponder;
use App\Module\Pdf\Api\PdfTemplateRequest;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_string;
use function strlen;

final readonly class HrOrderController
{
    public function __construct(
        private HrOrderServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private PdfTemplateErrorResponder $templateErrors,
        private ResponseFactoryInterface $psrResponseFactory,
    ) {
    }

    #[OA\Get(path: '/hr-orders', summary: 'Кадровые приказы', tags: ['HR Orders'], responses: [
        new OA\Response(response: 200, description: 'Страница приказов'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $params = \App\Shared\Api\Pagination\PaginationParams::fromQuery($query);
        $result = $this->validator->validate($query, [
            'type' => [new In(HrOrderType::values(), skipOnEmpty: true)],
            'status' => [new In(HrOrderStatus::values(), skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $page = $this->service->findPage(
            $params,
            isset($query['type']) ? (string) $query['type'] : null,
            isset($query['status']) ? (string) $query['status'] : null,
            isset($query['employeeId']) ? (int) $query['employeeId'] : null,
        );

        return $this->responseFactory->paginated($page);
    }

    #[OA\Get(path: '/hr-orders/{id}', summary: 'Кадровый приказ', tags: ['HR Orders'], responses: [
        new OA\Response(response: 200, description: 'Приказ'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найден'),
    ])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->findById($id));
        } catch (HrOrderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/hr-orders', summary: 'Создать кадровый приказ', tags: ['HR Orders'], responses: [
        new OA\Response(response: 201, description: 'Создан'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Сотрудник не найден'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, [
            'type' => [new Required(), new In(HrOrderType::values())],
            'number' => [new Required(), new StringValue()],
            'date' => [new Required(), new Date(format: 'php:Y-m-d')],
            'employeeId' => [new Required(), new Integer(min: 1)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $order = $this->service->create($data, $this->currentUser->get());
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($order)->withStatus(Status::CREATED);
    }

    #[OA\Patch(path: '/hr-orders/{id}', summary: 'Изменить черновик приказа', tags: ['HR Orders'], responses: [
        new OA\Response(response: 200, description: 'Изменён'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найден'),
        new OA\Response(response: 409, description: 'Подписан или отменён'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [];
        if (array_key_exists('type', $data)) {
            $rules['type'] = [new In(HrOrderType::values())];
        }
        if (array_key_exists('number', $data)) {
            $rules['number'] = [new StringValue()];
        }
        if (array_key_exists('date', $data)) {
            $rules['date'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('employeeId', $data)) {
            $rules['employeeId'] = [new Integer(min: 1)];
        }
        if ($rules === [] && !array_key_exists('payload', $data)) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $order = $this->service->update($id, $data, $this->currentUser->get());
        } catch (HrOrderNotFoundException | EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (HrOrderConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($order);
    }

    #[OA\Delete(path: '/hr-orders/{id}', summary: 'Удалить черновик приказа', tags: ['HR Orders'], responses: [
        new OA\Response(response: 200, description: 'Удалён'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найден'),
        new OA\Response(response: 409, description: 'Подписанный нельзя удалить'),
    ])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id, $this->currentUser->get());
        } catch (HrOrderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (HrOrderConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Post(path: '/hr-orders/{id}/sign', summary: 'Подписать приказ', tags: ['HR Orders'], responses: [
        new OA\Response(response: 200, description: 'Подписан'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найден'),
        new OA\Response(response: 409, description: 'Отменён'),
    ])]
    public function sign(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->sign($id, $this->currentUser->get()));
        } catch (HrOrderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (HrOrderConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Get(path: '/hr-orders/{id}/pdf', summary: 'PDF приказа по загруженному шаблону', tags: ['HR Orders'], responses: [
        new OA\Response(response: 200, description: 'application/pdf'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найден'),
        new OA\Response(response: 409, description: 'Отменён'),
        new OA\Response(response: 422, description: 'Нет активного шаблона/ошибка рендера'),
    ])]
    public function pdf(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $result = $this->service->pdf($id, PdfTemplateRequest::templateId($request), $this->currentUser->get());
        } catch (HrOrderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (HrOrderConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (DocumentTemplateResolutionException $e) {
            return $this->templateErrors->respond($e);
        }

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($result['pdf']);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Length', (string) strlen($result['pdf']))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $result['fileName'] . '"');
    }

    /** @return array<string, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}
