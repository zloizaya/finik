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

use App\Api\Shared\ResponseFactory;
use App\Module\Payroll\Api\Presenter\SickLeavePresenter;
use App\Module\Payroll\Api\Presenter\SickLeavePreviewPresenter;
use App\Module\Payroll\Domain\Enum\SickLeaveCause;
use App\Module\Payroll\Domain\Enum\SickLeaveStatus;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\SickLeaveCertificateConflictException;
use App\Module\Payroll\Domain\Exception\SickLeaveInPaidPayrollException;
use App\Module\Payroll\Domain\Exception\SickLeaveNotFoundException;
use App\Module\Payroll\Domain\Exception\SickLeaveOverlapException;
use App\Module\Payroll\Domain\Exception\SickLeaveStatusConflictException;
use App\Module\Payroll\Domain\Service\SickLeaveServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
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
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;

final readonly class SickLeaveController
{
    public function __construct(
        private SickLeaveServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private CurrentUserIdHolder $currentUser,
    ) {
    }

    #[OA\Get(
        path: '/payroll/sick-leaves',
        summary: 'Список больничных листов',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}. Доступ: admin, accountant.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'approved', 'cancelled'])),
            new OA\Parameter(name: 'cause', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['general_illness', 'work_injury', 'childcare', 'other'])),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date', description: 'Пересечение периода больничного с [from, to]')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница больничных листов'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $params = PaginationParams::fromQuery($query);
        $result = $this->validator->validate($query, [
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(SickLeaveStatus::values(), skipOnEmpty: true)],
            'cause' => [new In(SickLeaveCause::values(), skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findPage(
            $params,
            isset($query['employeeId']) && $query['employeeId'] !== '' ? (int) $query['employeeId'] : null,
            self::stringOrNull($query, 'status'),
            self::stringOrNull($query, 'cause'),
            self::dateOrNull($query, 'from'),
            self::dateOrNull($query, 'to'),
        );

        return $this->responseFactory->paginated(
            $page,
            new SickLeavePresenter(),
        );
    }

    #[OA\Post(
        path: '/payroll/sick-leaves/calculate',
        summary: 'Предварительный расчёт больничного без сохранения',
        description: 'Считает средний заработок за 2 расчётных года, МРОТ-минимум, процент по стажу/причине, первые дни работодателя и информационную долю СФР. Ничего не сохраняет.',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'employeeId', type: 'integer', example: 1),
                new OA\Property(property: 'certificateNumber', type: 'string', example: 'ЭЛН-000123'),
                new OA\Property(property: 'issueDate', type: 'string', format: 'date', example: '2026-09-01'),
                new OA\Property(property: 'startDate', type: 'string', format: 'date', example: '2026-09-01'),
                new OA\Property(property: 'endDate', type: 'string', format: 'date', example: '2026-09-10'),
                new OA\Property(property: 'cause', type: 'string', enum: ['general_illness', 'work_injury', 'childcare', 'other']),
                new OA\Property(property: 'manualEarningsYear1Kopecks', type: 'integer', minimum: 0, nullable: true),
                new OA\Property(property: 'manualEarningsYear2Kopecks', type: 'integer', minimum: 0, nullable: true),
                new OA\Property(property: 'insuranceExperienceMonthsOverride', type: 'integer', minimum: 0, nullable: true),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Предварительный расчёт (employerAmount, sfrAmount, ndfl, contributions, breakdown, warnings)'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации, нет политики ФОТ или некорректные даты', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function calculate(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->newPayloadRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $calculation = $this->service->preview($data);
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPolicyMissingException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($calculation, new SickLeavePreviewPresenter());
    }

    #[OA\Get(
        path: '/payroll/sick-leaves/{id}',
        summary: 'Больничный лист по id',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Больничный лист с расчётом'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Больничный лист не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $sickLeave = $this->service->findById($id);
        } catch (SickLeaveNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($sickLeave, new SickLeavePresenter());
    }

    #[OA\Post(
        path: '/payroll/sick-leaves',
        summary: 'Создать черновик больничного листа',
        description: 'Расчёт выполняется сразу и сохраняется в снимке; повтор номера больничного у сотрудника — 409. Поддерживает Idempotency-Key.',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'employeeId', type: 'integer', example: 1),
                new OA\Property(property: 'certificateNumber', type: 'string', example: 'ЭЛН-000123'),
                new OA\Property(property: 'issueDate', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'startDate', type: 'string', format: 'date', example: '2026-09-01'),
                new OA\Property(property: 'endDate', type: 'string', format: 'date', example: '2026-09-10'),
                new OA\Property(property: 'cause', type: 'string', enum: ['general_illness', 'work_injury', 'childcare', 'other']),
                new OA\Property(property: 'manualEarningsYear1Kopecks', type: 'integer', minimum: 0, nullable: true),
                new OA\Property(property: 'manualEarningsYear2Kopecks', type: 'integer', minimum: 0, nullable: true),
                new OA\Property(property: 'insuranceExperienceMonthsOverride', type: 'integer', minimum: 0, nullable: true),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Черновик создан'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Дубликат номера больничного', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации или нет политики ФОТ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->newPayloadRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $sickLeave = $this->service->create($data, $this->currentUser->get());
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SickLeaveCertificateConflictException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::CONFLICT,
            );
        } catch (PayrollPolicyMissingException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($sickLeave, new SickLeavePresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/payroll/sick-leaves/{id}',
        summary: 'Изменить черновик больничного и пересчитать',
        description: 'Только статус draft; утверждённый или отменённый — 409.',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'employeeId', type: 'integer'),
                new OA\Property(property: 'certificateNumber', type: 'string'),
                new OA\Property(property: 'issueDate', type: 'string', format: 'date'),
                new OA\Property(property: 'startDate', type: 'string', format: 'date'),
                new OA\Property(property: 'endDate', type: 'string', format: 'date'),
                new OA\Property(property: 'cause', type: 'string', enum: ['general_illness', 'work_injury', 'childcare', 'other']),
                new OA\Property(property: 'manualEarningsYear1Kopecks', type: 'integer', minimum: 0, nullable: true),
                new OA\Property(property: 'manualEarningsYear2Kopecks', type: 'integer', minimum: 0, nullable: true),
                new OA\Property(property: 'insuranceExperienceMonthsOverride', type: 'integer', minimum: 0, nullable: true),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Черновик изменён и пересчитан'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Больничный лист или сотрудник не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Больничный не в статусе draft или дубликат номера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации или нет политики ФОТ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (array_key_exists('employeeId', $data)) {
            $rules['employeeId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('certificateNumber', $data)) {
            $rules['certificateNumber'] = [new StringValue(), new Length(min: 1, max: 64)];
        }
        if (array_key_exists('issueDate', $data)) {
            $rules['issueDate'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('startDate', $data)) {
            $rules['startDate'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('endDate', $data)) {
            $rules['endDate'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('cause', $data)) {
            $rules['cause'] = [new In(SickLeaveCause::values())];
        }
        if (array_key_exists('manualEarningsYear1Kopecks', $data) && $data['manualEarningsYear1Kopecks'] !== null) {
            $rules['manualEarningsYear1Kopecks'] = [new Integer(min: 0)];
        }
        if (array_key_exists('manualEarningsYear2Kopecks', $data) && $data['manualEarningsYear2Kopecks'] !== null) {
            $rules['manualEarningsYear2Kopecks'] = [new Integer(min: 0)];
        }
        if (array_key_exists('insuranceExperienceMonthsOverride', $data) && $data['insuranceExperienceMonthsOverride'] !== null) {
            $rules['insuranceExperienceMonthsOverride'] = [new Integer(min: 0)];
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $sickLeave = $this->service->update($id, $data);
        } catch (SickLeaveNotFoundException | EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SickLeaveCertificateConflictException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::CONFLICT,
            );
        } catch (SickLeaveStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollPolicyMissingException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($sickLeave, new SickLeavePresenter());
    }

    #[OA\Post(
        path: '/payroll/sick-leaves/{id}/approve',
        summary: 'Утвердить больничный лист',
        description: 'Проверяет пересечение с другим утверждённым больничным (409) и дубликат номера (409). Пересечение с выплаченным начислением не пересчитывает его, а возвращает предупреждение. Поддерживает Idempotency-Key.',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Больничный утверждён (в warnings — предупреждения о пересечении начислений)'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Больничный лист не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Пересечение больничных, дубликат номера или не draft', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации или нет политики ФОТ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function approve(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $sickLeave = $this->service->approve($id, $this->currentUser->get());
        } catch (SickLeaveNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SickLeaveCertificateConflictException | SickLeaveOverlapException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::CONFLICT,
            );
        } catch (SickLeaveStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollPolicyMissingException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($sickLeave, new SickLeavePresenter());
    }

    #[OA\Post(
        path: '/payroll/sick-leaves/{id}/cancel',
        summary: 'Отменить больничный лист',
        description: 'Нельзя отменить утверждённый больничный, пересекающий выплаченное начисление (409). Поддерживает Idempotency-Key.',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Больничный отменён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Больничный лист не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Уже отменён или входит в выплаченное начисление', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function cancel(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $sickLeave = $this->service->cancel($id, $this->currentUser->get());
        } catch (SickLeaveNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SickLeaveInPaidPayrollException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::CONFLICT,
            );
        } catch (SickLeaveStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($sickLeave, new SickLeavePresenter());
    }

    #[OA\Delete(
        path: '/payroll/sick-leaves/{id}',
        summary: 'Удалить черновик больничного',
        description: 'Только статус draft; утверждённый или отменённый — 409.',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Черновик удалён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Больничный лист не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Больничный не в статусе draft', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (SickLeaveNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SickLeaveStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    /**
     * @return array<string, list<object>>
     */
    private function newPayloadRules(): array
    {
        return [
            'employeeId' => [new Required(), new Integer(min: 1)],
            'certificateNumber' => [new Required(), new StringValue(), new Length(min: 1, max: 64)],
            'issueDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'startDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'endDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'cause' => [new Required(), new In(SickLeaveCause::values())],
            'manualEarningsYear1Kopecks' => [new Integer(min: 0, skipOnEmpty: true)],
            'manualEarningsYear2Kopecks' => [new Integer(min: 0, skipOnEmpty: true)],
            'insuranceExperienceMonthsOverride' => [new Integer(min: 0, skipOnEmpty: true)],
        ];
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

    /**
     * @param array<array-key, mixed> $data
     */
    private static function stringOrNull(array $data, string $key): ?string
    {
        return isset($data[$key]) && $data[$key] !== '' ? (string) $data[$key] : null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function dateOrNull(array $data, string $key): ?DateTimeImmutable
    {
        return isset($data[$key]) && $data[$key] !== ''
            ? new DateTimeImmutable((string) $data[$key], new DateTimeZone('UTC'))
            : null;
    }
}
