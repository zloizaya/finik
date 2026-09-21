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

namespace App\Module\Export\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Export\Domain\Service\ExportServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function str_starts_with;
use function trim;

use OpenApi\Attributes as OA;

final readonly class ExportController
{
    private const VALID_FORMATS = ['csv', 'json'];

    public function __construct(
        private ExportServiceInterface $exportService,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/export',
        summary: 'Экспорт операций для 1С',
        description: 'Только income/expense; формат определяется параметром format либо по умолчанию из настроек.',
        tags: ['Export'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'format', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['csv', 'json']), description: 'Формат выгрузки'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Файл экспорта (CSV или JSON attachments)'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function export(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'format' => [new In(self::VALID_FORMATS, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = $this->parseDate((string) $query['from']);
        $to = $this->parseDate((string) $query['to']);

        if ($from > $to) {
            return $this->responseFactory->fail(
                '"from" must not be after "to".',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $format = isset($query['format']) ? (string) $query['format'] : null;
        $content = $this->exportService->export($from, $to, $format);

        if ($format === null) {
            $format = $this->detectFormat($content);
        }

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($content);

        return $response
            ->withHeader(
                'Content-Type',
                $format === 'json'
                    ? 'application/json; charset=utf-8'
                    : 'text/csv; charset=utf-8',
            )
            ->withHeader(
                'Content-Disposition',
                'attachment; filename="export_' . $from->format('Ymd') . '_' . $to->format('Ymd') . '.' . $format . '"',
            );
    }

    private function detectFormat(string $content): string
    {
        return str_starts_with(trim($content), '{') || str_starts_with(trim($content), '[')
            ? 'json'
            : 'csv';
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}