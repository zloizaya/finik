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
use App\Module\Payroll\Api\Presenter\EmployeePayrollProfilePresenter;
use App\Module\Payroll\Domain\Enum\TaxResidency;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Service\PayrollProfileServiceInterface;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class PayrollProfileController
{
    public function __construct(
        private PayrollProfileServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/payroll/profiles/{employeeId}',
        summary: 'Налоговый профиль сотрудника',
        description: 'Если профиль не сохранён, возвращаются значения по умолчанию (isDefault=true).',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Профиль сотрудника'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $employeeId): ResponseInterface
    {
        try {
            $data = $this->service->findForEmployee($employeeId);
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($data, new EmployeePayrollProfilePresenter());
    }

    #[OA\Put(
        path: '/payroll/profiles/{employeeId}',
        summary: 'Сохранить налоговый профиль сотрудника',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'taxResidency', type: 'string', enum: ['resident', 'non_resident']),
                new OA\Property(property: 'insuranceExperienceMonths', type: 'integer', minimum: 0),
                new OA\Property(property: 'districtCoefficientBps', type: 'integer', nullable: true),
                new OA\Property(property: 'contributionTariffCode', type: 'string'),
                new OA\Property(property: 'monthlyNdflDeduction', type: 'integer', minimum: 0),
                new OA\Property(property: 'regionalMrotKopecks', type: 'integer', nullable: true),
                new OA\Property(property: 'dealKpiRateBps', type: 'integer', minimum: 0, maximum: 10000, description: 'Процент KPI от won-сделок в базисных пунктах (0 — выключен, 500 = 5%)'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Профиль сохранён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $employeeId): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || $body === []) {
            return $this->responseFactory->fail('Request body must contain at least one field.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $rules = [];
        if (array_key_exists('taxResidency', $body)) {
            $rules['taxResidency'] = [new In(TaxResidency::values())];
        }
        if (array_key_exists('insuranceExperienceMonths', $body)) {
            $rules['insuranceExperienceMonths'] = [new Integer(min: 0, max: 1200)];
        }
        if (array_key_exists('districtCoefficientBps', $body) && $body['districtCoefficientBps'] !== null) {
            $rules['districtCoefficientBps'] = [new Integer(min: 1, max: 100000)];
        }
        if (array_key_exists('contributionTariffCode', $body)) {
            $rules['contributionTariffCode'] = [new StringValue(), new Length(min: 1, max: 32)];
        }
        if (array_key_exists('monthlyNdflDeduction', $body)) {
            $rules['monthlyNdflDeduction'] = [new Integer(min: 0)];
        }
        if (array_key_exists('regionalMrotKopecks', $body) && $body['regionalMrotKopecks'] !== null) {
            $rules['regionalMrotKopecks'] = [new Integer(min: 0)];
        }
        if (array_key_exists('dealKpiRateBps', $body)) {
            $rules['dealKpiRateBps'] = [new Integer(min: 0, max: 10000)];
        }

        $result = $this->validator->validate($body, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $this->service->upsert($employeeId, $body);
            $data = $this->service->findForEmployee($employeeId);
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($data, new EmployeePayrollProfilePresenter());
    }
}
