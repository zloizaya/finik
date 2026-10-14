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

namespace App\Module\Import\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Import\Api\Presenter\ImportPreviewPresenter;
use App\Module\Import\Api\Presenter\ImportResultPresenter;
use App\Module\Import\Api\Presenter\ImportSessionPresenter;
use App\Module\Import\Application\Service\ImportService;
use App\Module\Import\Domain\Exception\ImportFileNotFoundException;
use App\Module\Import\Domain\Exception\ImportFileTooLargeException;
use App\Module\Import\Domain\Exception\ImportInvalidMappingException;
use App\Module\Import\Domain\Exception\ImportSessionAlreadyCommittedException;
use App\Module\Import\Domain\Exception\ImportSessionNotFoundException;
use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Domain\Exception\ImportUploadFailedException;
use App\Module\Import\Domain\Exception\ImportWalletNotFoundException;
use App\Module\Import\Domain\Entity\ImportSession;
use App\Module\Import\Domain\Service\ImportServiceInterface;
use App\Module\Import\Domain\ValueObject\ImportMapping;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function gettype;
use function is_array;
use function is_int;
use function is_scalar;
use function is_string;
use function sprintf;

use OpenApi\Attributes as OA;

final readonly class ImportController
{
    public function __construct(
        private ImportServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/imports',
        summary: 'Журнал импортов',
        tags: ['Import'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница сессий импорта'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, PaginationParams::rules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var PaginatedResult<ImportSession> $sessions */
        $sessions = $this->service->findPage(PaginationParams::fromQuery($query));

        return $this->responseFactory->paginated($sessions, new ImportSessionPresenter());
    }

    #[OA\Post(
        path: '/imports/preview',
        summary: 'Загрузить файл и получить предпросмотр импорта',
        description: 'multipart/form-data: file (CSV/XLSX, до 10 МБ). Возвращает сессию (201), колонки, первые строки и предложенный маппинг.',
        tags: ['Import'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    type: 'object',
                    required: ['file'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary'),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Файл разобран, сессия создана'),
            new OA\Response(response: 413, description: 'Файл больше лимита 10 МБ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Нет файла, ошибка загрузки или файл не CSV/XLSX', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function preview(ServerRequestInterface $request): ResponseInterface
    {
        $file = $request->getUploadedFiles()['file'] ?? null;

        if (!$file instanceof UploadedFileInterface) {
            return $this->responseFactory->fail('"file" is required.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $userId = $request->getAttribute('userId');

        try {
            $preview = $this->service->preview(
                $file,
                is_scalar($userId) ? (string) $userId : '0',
            );
        } catch (ImportFileTooLargeException) {
            return $this->responseFactory->fail(
                'File is too large (limit: ' . ImportService::MAX_FILE_SIZE . ' bytes).',
                httpCode: Status::PAYLOAD_TOO_LARGE,
            );
        } catch (ImportUploadFailedException) {
            return $this->responseFactory->fail('File upload failed.', httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (ImportUnsupportedFileException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($preview, new ImportPreviewPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Post(
        path: '/imports/commit',
        summary: 'Импортировать операции из сессии',
        description: 'Создаёт транзакции по маппингу колонок. Ошибки строк не прерывают импорт — уходят в errors[] сессии. Строки, уже импортированные ранее (по отпечатку), пропускаются и считаются в skippedDuplicates.',
        tags: ['Import'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                type: 'object',
                required: ['sessionId', 'mapping', 'defaults'],
                properties: [
                    new OA\Property(property: 'sessionId', type: 'integer', example: 1),
                    new OA\Property(
                        property: 'mapping',
                        type: 'object',
                        description: 'поле => индекс колонки (0-based): date, type, amount, currency, counterpartyName, counterpartyInn, category, project, description',
                        example: ['date' => 0, 'type' => 1, 'amount' => 2],
                    ),
                    new OA\Property(
                        property: 'defaults',
                        type: 'object',
                        required: ['walletId'],
                        description: 'walletId обязателен; categoryId — дефолтная категория (опционально)',
                        example: ['walletId' => 1],
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Импорт выполнен (imported/skipped/skippedDuplicates/errors)'),
            new OA\Response(response: 404, description: 'Сессия/файл/кошелёк не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Сессия уже импортирована', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или маппинга', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function commit(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'sessionId' => [new Required(), new Integer(min: 1)],
            'mapping' => [new Required(), new Each(new Integer(min: 0))],
            'defaults' => [new Required()],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $mappingData = is_array($data['mapping']) ? $data['mapping'] : [];

        /** @var array<string, mixed> $defaults */
        $defaults = is_array($data['defaults']) ? $data['defaults'] : [];

        /** @var array<string, int> $typedMapping */
        $typedMapping = [];

        foreach ($mappingData as $field => $index) {
            if (!is_string($field) || !ImportMapping::isKnownField($field)) {
                return $this->responseFactory->fail(
                    sprintf('Unknown mapping field "%s".', is_string($field) ? $field : gettype($field)),
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            if (!is_int($index)) {
                return $this->responseFactory->fail(
                    sprintf('Mapping value for "%s" must be an integer column index.', $field),
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            $typedMapping[$field] = $index;
        }

        $walletId = $defaults['walletId'] ?? null;

        if (!is_int($walletId) || $walletId < 1) {
            return $this->responseFactory->fail(
                '"defaults.walletId" is required and must be a positive integer.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        if (array_key_exists('categoryId', $defaults)
            && $defaults['categoryId'] !== null
            && (!is_int($defaults['categoryId']) || $defaults['categoryId'] < 1)
        ) {
            return $this->responseFactory->fail(
                '"defaults.categoryId" must be a positive integer or null.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $userId = $request->getAttribute('userId');

        try {
            $importResult = $this->service->commit(
                (int) $data['sessionId'],
                new ImportMapping($typedMapping, $defaults),
                is_scalar($userId) ? (string) $userId : '0',
            );
        } catch (ImportSessionNotFoundException) {
            return $this->responseFactory->notFound('Import session not found.');
        } catch (ImportFileNotFoundException) {
            return $this->responseFactory->notFound('Import file not found.');
        } catch (ImportWalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (ImportSessionAlreadyCommittedException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::CONFLICT,
            );
        } catch (ImportInvalidMappingException | ImportUnsupportedFileException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($importResult, new ImportResultPresenter());
    }

    #[OA\Get(
        path: '/imports/{id}',
        summary: 'Сессия импорта',
        tags: ['Import'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Сессия импорта'),
            new OA\Response(response: 404, description: 'Сессия не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $session = $this->service->find($id);
        } catch (ImportSessionNotFoundException) {
            return $this->responseFactory->notFound('Import session not found.');
        }

        return $this->responseFactory->success($session, new ImportSessionPresenter());
    }
}
