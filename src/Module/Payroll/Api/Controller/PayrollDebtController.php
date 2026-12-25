<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Payroll\Domain\Service\PayrollDebtServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

final readonly class PayrollDebtController
{
    public function __construct(
        private PayrollDebtServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {}

    #[OA\Get(
        path: '/payroll/debts',
        summary: 'Отчёт по задолженностям перед сотрудниками',
        description: 'Задолженность по невыплаченным остаткам начислений ФОТ: оклад, отпускные, пособия и расчёт при увольнении.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'employeeId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'departmentId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'currency', in: 'query', schema: new OA\Schema(type: 'string')),
        ],
    )]
    #[OA\Response(response: 200, description: 'Отчёт по задолженностям')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $data = [
            'from' => $query['from'] ?? null,
            'to' => $query['to'] ?? null,
            'employeeId' => $query['employeeId'] ?? null,
            'departmentId' => $query['departmentId'] ?? null,
            'currency' => isset($query['currency']) && $query['currency'] !== '' ? (string) $query['currency'] : null,
        ];
        $result = $this->validator->validate($data, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = isset($data['from']) && $data['from'] !== ''
            ? new DateTimeImmutable((string) $data['from'], new DateTimeZone('UTC'))
            : null;
        $to = isset($data['to']) && $data['to'] !== ''
            ? new DateTimeImmutable((string) $data['to'], new DateTimeZone('UTC'))
            : null;

        return $this->responseFactory->success($this->service->report(
            $from,
            $to,
            isset($data['employeeId']) ? (int) $data['employeeId'] : null,
            isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            $data['currency'],
        ));
    }
}
