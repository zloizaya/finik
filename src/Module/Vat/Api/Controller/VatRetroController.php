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

namespace App\Module\Vat\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Vat\Domain\Service\VatRetroServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\ValidatorInterface;

/**
 * Ретро-разбор НДС (этап N5.4): обязательный dry-run и точечное применение.
 */
final readonly class VatRetroController
{
    public function __construct(
        private ResponseFactory $responseFactory,
        private VatRetroServiceInterface $vatRetroService,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Post(
        path: '/vat/retro-analyze',
        summary: 'Dry-run ретро-разбора НДС',
        description: 'Пакетно предлагает ставку НДС для операций периода по детерминированным правилам '
            . '(приоритет настраивается в `vat.retro_rules`: контрагент → категория → описание → кратность суммы). '
            . 'Ничего не изменяет: каждое предложение содержит `matchedRule`/`reason`/`confidence`. '
            . 'Период по умолчанию — последний год, длиннее ' . VatRetroServiceInterface::MAX_PERIOD_DAYS . ' дней → 422. '
            . 'Ограничение: ' . VatRetroServiceInterface::ANALYZE_LIMIT . ' строк (обрезка помечается `summary.truncated`).',
        tags: ['Vat'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'from', type: 'string', format: 'date', description: 'Начало периода Y-m-d (по умолчанию −1 год)'),
                    new OA\Property(property: 'to', type: 'string', format: 'date', description: 'Конец периода Y-m-d (по умолчанию сегодня)'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Предложения и сводка', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Невалидный период', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function analyze(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            // Пустые строки (Postman шлёт `from=`) не должны парситься как дата.
            $fromValue = (string) ($data['from'] ?? '');
            $toValue = (string) ($data['to'] ?? '');

            $to = $toValue !== ''
                ? $this->parseDate($toValue)
                : new DateTimeImmutable('today', new DateTimeZone('UTC'));
            $from = $fromValue !== ''
                ? $this->parseDate($fromValue)
                : $to->modify('-' . VatRetroServiceInterface::DEFAULT_PERIOD_DAYS . ' days');

            $report = $this->vatRetroService->analyze($from, $to);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($report->toArray());
    }

    #[OA\Post(
        path: '/vat/retro-apply',
        summary: 'Применить ретро-разбор НДС',
        description: 'Применяет предложения к явно выбранным операциям: правила пересчитываются на сервере '
            . '(клиент присылает только `transactionIds`, ставки из dry-run не передаются). '
            . 'Ошибки отдельных операций не прерывают батч — они попадают в `errors`. '
            . 'Максимум ' . VatRetroServiceInterface::APPLY_LIMIT . ' id за запрос.',
        tags: ['Vat'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(
                        property: 'transactionIds',
                        type: 'array',
                        items: new OA\Items(type: 'integer'),
                        example: [101, 102],
                        description: 'Операции, к которым применяется предложенная ставка',
                    ),
                ],
                required: ['transactionIds'],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Применено/пропущено/ошибки', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function apply(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'transactionIds' => [new Required(), new Each(new Integer(min: 1))],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var list<int> $transactionIds */
        $transactionIds = $data['transactionIds'];

        try {
            $applyResult = $this->vatRetroService->apply($transactionIds);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($applyResult->toArray());
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
