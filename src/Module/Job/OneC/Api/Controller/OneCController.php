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

namespace App\Module\Job\OneC\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Domain\Service\OneCAccountingExportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCDealExportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCDealImportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCExportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCImportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCBuhExportServiceInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use DateTimeZone;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

/**
 * Обмен с 1С в формате CommerceML 3.1.
 *
 * `import` и `sync` принимают либо «сырой» XML-документ (тело запроса), либо JSON
 * `{"document": "<CommerceML…>"}` — второй вариант удобен для отладочных запросов
 * из Postman, где тело приходится экранировать.
 */
final class OneCController
{
    private const MAX_DOCUMENT_SIZE = 10_485_760;

    public function __construct(
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private ValidatorInterface $validator,
        private OneCImportServiceInterface $importService,
        private OneCExportServiceInterface $exportService,
        private OneCBuhExportServiceInterface $buhExportService,
        private OneCDealExportServiceInterface $dealExportService,
        private OneCDealImportServiceInterface $dealImportService,
        private OneCAccountingExportServiceInterface $accountingExportService,
        private CurrentUserIdHolder $currentUser,
        private SettingsServiceInterface $settingsService,
    ) {}

    #[OA\Post(
        path: '/1c/import',
        summary: 'Приём документа из 1С (CommerceML 3.1)',
        description: 'Создаёт и обновляет справочники «Контрагенты» и «Номенклатура». Документ передаётся '
            . '«сырым» XML-телом (Content-Type: application/xml) либо полем `document` в JSON. Повторный импорт '
            . 'того же `Ид` обновляет существующую запись. Ошибка элемента не прерывает импорт: она попадает в errors.',
        tags: ['OneC'],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                'application/xml' => new OA\XmlContent(
                    description: 'Документ CommerceML 3.1',
                    xml: new OA\Xml(name: 'CommerceML'),
                ),
                'application/json' => new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'document', type: 'string', description: 'XML-документ CommerceML'),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Итог импорта: created/updated/skipped/errors',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            required: ['created', 'updated', 'skipped', 'errors'],
                            properties: [
                                new OA\Property(property: 'created', type: 'integer', example: 3),
                                new OA\Property(property: 'updated', type: 'integer', example: 1),
                                new OA\Property(property: 'skipped', type: 'integer', example: 0),
                                new OA\Property(
                                    property: 'errors',
                                    type: 'array',
                                    items: new OA\Items(type: 'string'),
                                ),
                            ],
                        ),
                    ],
                ),
            ),
            new OA\Response(response: 422, description: 'Документ не передан или не разбирается', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function import(ServerRequestInterface $request): ResponseInterface
    {
        $document = $this->readDocument($request);
        if ($document === null) {
            return $this->responseFactory->fail(
                'Document is required: send XML body or {"document": "…"}.',
                httpCode: 422,
            );
        }

        try {
            $result = $this->importService->import($document);
        } catch (OneCInvalidDocumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: 422);
        }

        return $this->responseFactory->success($result->toArray());
    }

    #[OA\Get(
        path: '/1c/export',
        summary: 'Выгрузка в 1С (CommerceML 3.1)',
        description: 'Отдаёт XML-документ без JSON-обёртки: платёжные документы (операции) и счета-фактуры '
            . 'за период. Суммы — целые копейки, знак задаётся видом документа (Приход/Расход).',
        tags: ['OneC'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-31')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Документ CommerceML 3.1 (Content-Type: application/xml)',
                content: new OA\XmlContent(xml: new OA\Xml(name: 'CommerceML')),
            ),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function export(ServerRequestInterface $request): ResponseInterface
    {
        $period = $this->validatePeriod($request->getQueryParams());
        if ($period instanceof ResponseInterface) {
            return $period;
        }

        try {
            $xml = $this->exportService->export($period['from'], $period['to']);
        } catch (OneCInvalidDocumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: 422);
        }

        $response = $this->psrResponseFactory->createResponse(200);
        $response->getBody()->write($xml);

        return $response
            ->withHeader('Content-Type', 'application/xml; charset=utf-8')
            ->withHeader(
                'Content-Disposition',
                'attachment; filename="' . $this->exportService->filename($period['from'], $period['to']) . '"',
            );
    }

    #[OA\Post(
        path: '/1c/sync',
        summary: 'Полный обмен с 1С за период',
        description: 'Принимает документ справочников и после импорта возвращает сводку по выгрузке за период: '
            . 'сколько документов уйдёт в 1С. Период обязателен (параметры from и to).',
        tags: ['OneC'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-31')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                'application/xml' => new OA\XmlContent(xml: new OA\Xml(name: 'CommerceML')),
                'application/json' => new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'document', type: 'string', description: 'XML-документ CommerceML'),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(response: 200, description: 'Итог импорта и сводка выгрузки', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или документ не разбирается', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(ServerRequestInterface $request): ResponseInterface
    {
        $period = $this->validatePeriod($request->getQueryParams());
        if ($period instanceof ResponseInterface) {
            return $period;
        }

        $document = $this->readDocument($request);
        if ($document === null) {
            return $this->responseFactory->fail(
                'Document is required: send XML body or {"document": "…"}.',
                httpCode: 422,
            );
        }

        try {
            $import = $this->importService->import($document);
            $xml = $this->exportService->export($period['from'], $period['to']);
        } catch (OneCInvalidDocumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: 422);
        }

        return $this->responseFactory->success([
            'import' => $import->toArray(),
            'export' => [
                'from' => $period['from'],
                'to' => $period['to'],
                'filename' => $this->exportService->filename($period['from'], $period['to']),
                'documents' => substr_count($xml, '<ПлатёжныйДокумент>')
                    + substr_count($xml, '<СчётФактура>'),
            ],
        ]);
    }

    #[OA\Get(
        path: '/1c/export/deals',
        summary: 'Выгрузка сделок в 1С (CommerceML 3.1)',
        description: 'XML-документ `<CommerceML><Сделки>…` за период по дате создания сделки. '
            . 'Фильтры: from, to, pipelineId, status.',
        tags: ['OneC'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-31')),
            new OA\Parameter(name: 'pipelineId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['open', 'won', 'lost'])),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Документ CommerceML 3.1 (Content-Type: application/xml)',
                content: new OA\XmlContent(xml: new OA\Xml(name: 'CommerceML')),
            ),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function exportDeals(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $result = $this->validator->validate($params, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'pipelineId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(DealStatus::values(), skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = (string) $params['from'];
        $to = (string) $params['to'];
        if ($this->parseDate($from) > $this->parseDate($to)) {
            return $this->responseFactory->fail(
                'From date must not be later than To date.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $xml = $this->dealExportService->export(
                $from,
                $to,
                isset($params['pipelineId']) ? (int) $params['pipelineId'] : null,
                isset($params['status']) ? DealStatus::from((string) $params['status']) : null,
            );
        } catch (OneCInvalidDocumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->xmlDownload($xml, $this->dealExportService->filename($from, $to));
    }

    #[OA\Post(
        path: '/1c/import/deals',
        summary: 'Импорт сделок из 1С (CommerceML 3.1)',
        description: 'Принимает raw XML, JSON `{"document": "…"}` или multipart-поле `file`. '
            . 'Идемпотентен по `external_id`; лимит документа — 10 МБ. '
            . 'Флаги `dryRun` и `createMissingDictionaries` читаются из body или query.',
        tags: ['OneC'],
        parameters: [
            new OA\Parameter(name: 'dryRun', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'createMissingDictionaries', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                'application/xml' => new OA\XmlContent(xml: new OA\Xml(name: 'CommerceML')),
                'application/json' => new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'document', type: 'string'),
                        new OA\Property(property: 'dryRun', type: 'boolean'),
                        new OA\Property(property: 'createMissingDictionaries', type: 'boolean'),
                    ],
                ),
                'multipart/form-data' => new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        properties: [
                            new OA\Property(property: 'file', type: 'string', format: 'binary'),
                            new OA\Property(property: 'dryRun', type: 'boolean'),
                            new OA\Property(property: 'createMissingDictionaries', type: 'boolean'),
                        ],
                    ),
                ),
            ],
        ),
        responses: [
            new OA\Response(response: 200, description: 'Итог импорта {imported, updated, skipped, errors}', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 413, description: 'Документ больше 10 МБ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Документ не передан или не разбирается', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function importDeals(ServerRequestInterface $request): ResponseInterface
    {
        $document = $this->readDealDocument($request);
        if ($document instanceof ResponseInterface) {
            return $document;
        }
        if ($document === null) {
            return $this->responseFactory->fail(
                'Document is required: send XML body, {"document": "…"} or multipart field "file".',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $query = $request->getQueryParams();

        $dryRun = $this->boolFlag($body['dryRun'] ?? null)
            ?? $this->boolFlag($query['dryRun'] ?? null)
            ?? false;
        $createMissingDictionaries = $this->boolFlag($body['createMissingDictionaries'] ?? null)
            ?? $this->boolFlag($query['createMissingDictionaries'] ?? null)
            ?? false;

        try {
            $result = $this->dealImportService->import(
                $document,
                $dryRun,
                $createMissingDictionaries,
                $this->currentUser->get(),
            );
        } catch (OneCInvalidDocumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($result->toArray());
    }

    #[OA\Get(
        path: '/1c/export/accounting',
        summary: 'Выгрузка проводок в 1С (CommerceML 3.1)',
        description: 'Read-only XML `<CommerceML><Проводки>…` за период. Попадают только сбалансированные проводки.',
        tags: ['OneC'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-31')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Документ CommerceML 3.1 (Content-Type: application/xml)',
                content: new OA\XmlContent(xml: new OA\Xml(name: 'CommerceML')),
            ),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function exportAccounting(ServerRequestInterface $request): ResponseInterface
    {
        $period = $this->validatePeriod($request->getQueryParams());
        if ($period instanceof ResponseInterface) {
            return $period;
        }

        try {
            $xml = $this->accountingExportService->export($period['from'], $period['to']);
        } catch (OneCInvalidDocumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->xmlDownload(
            $xml,
            $this->accountingExportService->filename($period['from'], $period['to']),
        );
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return array{from: string, to: string}|ResponseInterface
     */
    private function validatePeriod(array $query): array|ResponseInterface
    {
        $result = $this->validator->validate($query, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = (string) $query['from'];
        $to = (string) $query['to'];
        if ($this->parseDate($from) > $this->parseDate($to)) {
            return $this->responseFactory->fail(
                'From date must not be later than To date.',
                httpCode: 422,
            );
        }

        return ['from' => $from, 'to' => $to];
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /**
     * Документ импорта сделок: raw XML, JSON-обёртка или multipart-поле `file`.
     *
     * @return string|ResponseInterface|null null — документ не передан;
     *         ResponseInterface — документ превышает лимит 10 МБ.
     */
    private function readDealDocument(ServerRequestInterface $request): string|ResponseInterface|null
    {
        $contentLength = $request->getHeaderLine('Content-Length');
        if ($contentLength !== '' && ctype_digit($contentLength) && (int) $contentLength > self::MAX_DOCUMENT_SIZE) {
            return $this->tooLargeResponse();
        }

        $contentType = strtolower($request->getHeaderLine('Content-Type'));
        if (str_contains($contentType, 'json')) {
            $data = $request->getParsedBody();
            if (!is_array($data) || !isset($data['document']) || !is_string($data['document'])) {
                return null;
            }

            $document = trim($data['document']);
        } elseif (str_contains($contentType, 'multipart/form-data')) {
            $file = $request->getUploadedFiles()['file'] ?? null;
            if (!$file instanceof UploadedFileInterface) {
                return null;
            }

            $size = $file->getSize();
            if ($size !== null && $size > self::MAX_DOCUMENT_SIZE) {
                return $this->tooLargeResponse();
            }

            try {
                $document = trim((string) $file->getStream());
            } catch (RuntimeException) {
                return null;
            }
        } else {
            $document = trim((string) $request->getBody());
        }

        if ($document === '') {
            return null;
        }
        if (strlen($document) > self::MAX_DOCUMENT_SIZE) {
            return $this->tooLargeResponse();
        }

        return $document;
    }

    private function tooLargeResponse(): ResponseInterface
    {
        return $this->responseFactory->fail(
            'Document exceeds the 10 MB limit.',
            httpCode: Status::PAYLOAD_TOO_LARGE,
        );
    }

    private function boolFlag(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    private function xmlDownload(string $xml, string $filename): ResponseInterface
    {
        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($xml);

        return $response
            ->withHeader('Content-Type', 'application/xml; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    /**
     * Документ приходит двумя способами: «сырым» XML-телом (`application/xml`)
     * либо JSON-обёрткой `{"document": "<CommerceML…>"}`. Способ выбирается по
     * Content-Type, а не по наличию `<` в теле: JSON-строка с XML внутри тоже
     * содержит `<`, поэтому проверка по символу забрала бы весь JSON-объект.
     */
    private function readDocument(ServerRequestInterface $request): ?string
    {
        // REPORT #14 (DoS): отклоняем заведомо большие тела ДО чтения потока.
        $contentLength = $request->getHeaderLine('Content-Length');
        if ($contentLength !== '' && ctype_digit($contentLength) && (int) $contentLength > self::MAX_DOCUMENT_SIZE) {
            return null;
        }

        $contentType = strtolower($request->getHeaderLine('Content-Type'));
        if (str_contains($contentType, 'json')) {
            $data = $request->getParsedBody();
            if (!is_array($data) || !isset($data['document']) || !is_string($data['document'])) {
                return null;
            }

            $document = trim($data['document']);
        } else {
            $document = trim((string) $request->getBody());
        }

        if ($document === '' || strlen($document) > self::MAX_DOCUMENT_SIZE) {
            return null;
        }

        return $document;
    }

    #[OA\Get(
        path: '/1c/export/enterprise-data',
        summary: 'Выгрузка в 1С:Бухгалтерию (EnterpriseData)',
        tags: ['OneC'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'types', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'XML-документ EnterpriseData (Content-Type: application/xml)',
                content: new OA\XmlContent(xml: new OA\Xml(name: 'EnterpriseData')),
            ),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function enterpriseData(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $period = $this->validatePeriod($params);
        if ($period instanceof ResponseInterface) {
            return $period;
        }

        $types = $params['types'] ?? 'counterparties,invoices,payments';
        if (is_string($types)) {
            $typesList = array_values(array_filter(array_map('trim', explode(',', $types))));
        } else {
            $typesList = [];
        }

        $document = $this->buhExportService->exportEnterpriseData($period['from'], $period['to'], $typesList);
        $response = $this->psrResponseFactory->createResponse(200);
        $response->getBody()->write($document->content);

        return $response
            ->withHeader('Content-Type', $document->contentType)
            ->withHeader('Content-Disposition', 'attachment; filename="' . $document->fileName . '"');
    }

    #[OA\Get(
        path: '/1c/export/client-bank',
        summary: 'Выгрузка клиент-банк (1CClientBankExchange)',
        tags: ['OneC'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Текстовый файл клиент-банка (Content-Type: text/plain)'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function clientBank(ServerRequestInterface $request): ResponseInterface
    {
        $period = $this->validatePeriod($request->getQueryParams());
        if ($period instanceof ResponseInterface) {
            return $period;
        }

        $doc = $this->buhExportService->exportClientBank($period['from'], $period['to']);
        $response = $this->psrResponseFactory->createResponse(200);
        $response->getBody()->write($doc->content);

        return $response
            ->withHeader('Content-Type', $doc->contentType)
            ->withHeader('Content-Disposition', 'attachment; filename="' . $doc->fileName . '"');
    }

    #[OA\Post(
        path: '/1c/push/{target}',
        summary: 'Отправка на webhook 1С',
        description: 'Заготовка HTTP-сервиса: при настроенном `1c.webhook_url` возвращает успешный '
            . 'результат (реальная отправка не выполняется). Без URL — 422.',
        tags: ['OneC'],
        parameters: [
            new OA\Parameter(name: 'target', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итог push', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: '1c.webhook_url не настроен', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function push(#[RouteArgument] string $target): ResponseInterface
    {
        $key = SettingKey::OneCWebhookUrl->value;
        $webhookUrl = $this->settingsService->has($key) ? (string) $this->settingsService->get($key) : '';
        if ($webhookUrl === '') {
            return $this->responseFactory->fail('1c.webhook_url not configured', httpCode: 422);
        }

        return $this->responseFactory->success(['target' => $target, 'pushed' => true]);
    }
}
