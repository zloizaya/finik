<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Controller;

use App\Api\Shared\Presenter\AsIsPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Attachment\Domain\Exception\AttachmentFileMissingException;
use App\Module\Payroll\Api\Presenter\PayrollReportExportPresenter;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\NdflEmployeeDataIncompleteException;
use App\Module\Payroll\Domain\Exception\PayrollReportExportNotFoundException;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function rawurlencode;

final readonly class NdflReportController
{
    public function __construct(
        private NdflReportServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private CurrentUserIdHolder $currentUser,
    ) {
    }

    #[OA\Get(
        path: '/payroll/tax-reports/6-ndfl',
        summary: 'Предпросмотр 6-НДФЛ из налогового регистра',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'query', required: true, schema: new OA\Schema(type: 'integer', minimum: 2000, maximum: 2200)),
            new OA\Parameter(name: 'quarter', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 4, default: 4)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Агрегированный предпросмотр 6-НДФЛ'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function report6Ndfl(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'year' => [new Required(), new Integer(min: 2000, max: 2200)],
            'quarter' => [new Integer(min: 1, max: 4, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $report = $this->service->preview6Ndfl(
                (int) $query['year'],
                isset($query['quarter']) && $query['quarter'] !== '' ? (int) $query['quarter'] : 4,
            );
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($report, new AsIsPresenter());
    }

    #[OA\Get(
        path: '/payroll/tax-reports/2-ndfl',
        summary: 'Список 2-НДФЛ по сотрудникам за год',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'query', required: true, schema: new OA\Schema(type: 'integer', minimum: 2000, maximum: 2200)),
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список 2-НДФЛ'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function report2Ndfl(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'year' => [new Required(), new Integer(min: 2000, max: 2200)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $report = $this->service->list2Ndfl(
                (int) $query['year'],
                isset($query['employeeId']) && $query['employeeId'] !== '' ? (int) $query['employeeId'] : null,
            );
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($report, new AsIsPresenter());
    }

    #[OA\Post(
        path: '/payroll/tax-reports/6-ndfl/exports',
        summary: 'Сформировать XML 6-НДФЛ и сохранить в реестр выгрузок',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'year', type: 'integer'),
            new OA\Property(property: 'quarter', type: 'integer', minimum: 1, maximum: 4),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'XML сформирован и сохранён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function export6Ndfl(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $input = $data !== [] ? $data : $request->getQueryParams();
        $result = $this->validator->validate($input, [
            'year' => [new Required(), new Integer(min: 2000, max: 2200)],
            'quarter' => [new Integer(min: 1, max: 4, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $export = $this->service->create6NdflExport(
                (int) $input['year'],
                isset($input['quarter']) && $input['quarter'] !== '' ? (int) $input['quarter'] : 4,
                $this->currentUser->get(),
            );
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($export, new PayrollReportExportPresenter())->withStatus(Status::CREATED);
    }

    #[OA\Post(
        path: '/payroll/tax-reports/2-ndfl/exports',
        summary: 'Сформировать XML 2-НДФЛ и сохранить в реестр выгрузок',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'year', type: 'integer'),
            new OA\Property(property: 'employeeId', type: 'integer', nullable: true),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'XML сформирован и сохранён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Не хватает обязательных данных сотрудника или ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function export2Ndfl(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $input = $data !== [] ? $data : $request->getQueryParams();
        $result = $this->validator->validate($input, [
            'year' => [new Required(), new Integer(min: 2000, max: 2200)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $export = $this->service->create2NdflExport(
                (int) $input['year'],
                isset($input['employeeId']) && $input['employeeId'] !== '' ? (int) $input['employeeId'] : null,
                $this->currentUser->get(),
            );
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (NdflEmployeeDataIncompleteException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($export, new PayrollReportExportPresenter())->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/payroll/tax-reports/exports',
        summary: 'Реестр сохранённых выгрузок НДФЛ',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'reportType', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['6-ndfl', '2-ndfl'])),
            new OA\Parameter(name: 'year', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница реестра выгрузок'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function exports(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'reportType' => [new In(['6-ndfl', '2-ndfl'], skipOnEmpty: true)],
            'year' => [new Integer(min: 2000, max: 2200, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $page = $this->service->findExportPage(
            PaginationParams::fromQuery($query),
            isset($query['reportType']) && $query['reportType'] !== '' ? (string) $query['reportType'] : null,
            isset($query['year']) && $query['year'] !== '' ? (int) $query['year'] : null,
        );

        return $this->responseFactory->paginated($page, new PayrollReportExportPresenter());
    }

    #[OA\Get(
        path: '/payroll/tax-reports/exports/{id}',
        summary: 'Метаданные сохранённой выгрузки НДФЛ',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Выгрузка'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function exportView(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $export = $this->service->findExportById($id);
        } catch (PayrollReportExportNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($export, new PayrollReportExportPresenter());
    }

    #[OA\Get(
        path: '/payroll/tax-reports/exports/{id}/download',
        summary: 'Скачать сохранённый XML НДФЛ',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Файл XML'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function download(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $download = $this->service->downloadExport($id);
        } catch (PayrollReportExportNotFoundException | AttachmentFileMissingException $e) {
            return $this->responseFactory->fail('Report export file not found.', httpCode: Status::NOT_FOUND);
        }
        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($download['contents']);

        return $response
            ->withHeader('Content-Type', $download['mimeType'])
            ->withHeader('Content-Length', (string) strlen($download['contents']))
            ->withHeader(
                'Content-Disposition',
                'attachment; filename="' . str_replace(['"', "\r", "\n"], '', $download['fileName']) . '"; filename*=UTF-8\'\'' . rawurlencode($download['fileName']),
            );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $data = $request->getParsedBody();

        return is_array($data) ? $data : [];
    }
}
