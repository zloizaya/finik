<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Accounting\Api\AccountingApiExceptionMapper;
use App\Module\Accounting\Api\Presenter\TrialBalancePresenter;
use App\Module\Accounting\Domain\Service\TrialBalanceServiceInterface;
use App\Module\Accounting\Domain\ValueObject\TrialBalanceRow;
use DateTimeImmutable;
use DateTimeZone;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function strtoupper;

/**
 * Оборотно-сальдовая ведомость управленческого регистра.
 */
final readonly class TrialBalanceController
{
    public function __construct(
        private TrialBalanceServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private TrialBalancePresenter $presenter,
        private AccountingApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/accounting/trial-balance',
        summary: 'Обороты и остатки по счетам',
        description: 'Суммы — в минорных единицах валюты; учитываются проведённые и сторнированные проводки.',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'currency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Оборотно-сальдовая ведомость', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'currency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = $this->parseDate((string) $query['from']);
        $to = $this->parseDate((string) $query['to']);
        if ($from === null || $to === null) {
            return $this->responseFactory->fail(
                'Invalid date format.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }
        if ($from > $to) {
            return $this->responseFactory->fail(
                'From date must not be later than To date.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $currency = isset($query['currency']) && $query['currency'] !== ''
            ? strtoupper((string) $query['currency'])
            : null;

        try {
            $rows = $this->service->getTrialBalance($from, $to, $currency);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success([
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'currency' => $currency,
            'items' => (new CollectionPresenter($this->presenter))->present($rows),
            'totals' => $this->totals($rows),
        ]);
    }

    /**
     * @param list<TrialBalanceRow> $rows
     *
     * @return array{
     *     openingDebit: int,
     *     openingCredit: int,
     *     turnoverDebit: int,
     *     turnoverCredit: int,
     *     closingDebit: int,
     *     closingCredit: int
     * }
     */
    private function totals(array $rows): array
    {
        $totals = [
            'openingDebit' => 0,
            'openingCredit' => 0,
            'turnoverDebit' => 0,
            'turnoverCredit' => 0,
            'closingDebit' => 0,
            'closingCredit' => 0,
        ];

        foreach ($rows as $row) {
            $totals['openingDebit'] += $row->openingDebit;
            $totals['openingCredit'] += $row->openingCredit;
            $totals['turnoverDebit'] += $row->turnoverDebit;
            $totals['turnoverCredit'] += $row->turnoverCredit;
            $totals['closingDebit'] += $row->closingDebit;
            $totals['closingCredit'] += $row->closingCredit;
        }

        return $totals;
    }

    private function parseDate(string $value): ?DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC')) ?: null;
    }
}
