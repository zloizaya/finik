<?php

declare(strict_types=1);

namespace App\Module\Currency\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Currency\Api\CurrencyApiExceptionMapper;
use App\Module\Currency\Api\Presenter\CurrencyPresenter;
use App\Module\Currency\Domain\Exception\CurrencyValidationException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function filter_var;
use function is_array;
use function is_string;

/**
 * Справочник валют: CRUD и селект `/currency/codes`.
 *
 * Код валюты — первичный ключ и менять его нельзя; удаление используемой
 * валюты запрещено (409).
 */
final readonly class CurrencyDirectoryController
{
    private const ISO_4217_PATTERN = '/^[A-Za-z]{3}$/';

    public function __construct(
        private CurrencyServiceInterface $currencyService,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private CurrencyPresenter $presenter,
        private CurrencyApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/currencies',
        summary: 'Список валют справочника',
        description: '`active=true` — только активные. Для каждой валюты возвращается usageCount.',
        tags: ['Currency'],
        parameters: [
            new OA\Parameter(name: 'active', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Только активные валюты'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Справочник валют', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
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
            'active' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $onlyActive = array_key_exists('active', $query)
            && filter_var($query['active'], FILTER_VALIDATE_BOOLEAN);

        return $this->responseFactory->success(
            $this->currencyService->listCurrencies($onlyActive),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/currencies',
        summary: 'Создать валюту справочника',
        tags: ['Currency'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'code', type: 'string', example: 'GBP', description: 'ISO 4217, 3 буквы'),
                    new OA\Property(property: 'name', type: 'string', example: 'Фунт стерлингов'),
                    new OA\Property(property: 'symbol', type: 'string', nullable: true, example: '£'),
                    new OA\Property(property: 'minorUnits', type: 'integer', minimum: 0, maximum: 4, example: 2),
                    new OA\Property(property: 'isActive', type: 'boolean', example: true),
                    new OA\Property(property: 'sortOrder', type: 'integer', example: 100),
                ],
                required: ['code', 'name'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Валюта создана', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Валюта с таким кодом уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $result = $this->validator->validate($data, [
            'code' => [new Required(), new StringValue(), new Regex(self::ISO_4217_PATTERN), new Length(exactly: 3)],
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 128)],
            'symbol' => [new StringValue(skipOnEmpty: true), new Length(max: 8, skipOnEmpty: true)],
            'minorUnits' => [new Integer(min: 0, max: 4, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $currency = $this->currencyService->createCurrency(
                code: (string) $data['code'],
                name: (string) $data['name'],
                symbol: $this->symbol($data),
                minorUnits: isset($data['minorUnits']) ? (int) $data['minorUnits'] : 2,
                isActive: array_key_exists('isActive', $data) ? (bool) $data['isActive'] : true,
                sortOrder: isset($data['sortOrder']) ? (int) $data['sortOrder'] : 0,
            );
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($currency, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/currencies/{code}',
        summary: 'Обновить валюту справочника',
        description: 'Код валюты неизменяем; обновляются name, symbol, minorUnits, isActive, sortOrder.',
        tags: ['Currency'],
        parameters: [
            new OA\Parameter(name: 'code', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'GBP')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Валюта обновлена', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Валюта не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации/попытка сменить код', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function update(#[RouteArgument] string $code, ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 128)];
        }
        if (array_key_exists('symbol', $data)) {
            $rules['symbol'] = [new StringValue(skipOnEmpty: true), new Length(max: 8, skipOnEmpty: true)];
        }
        if (array_key_exists('minorUnits', $data)) {
            $rules['minorUnits'] = [new Integer(min: 0, max: 4)];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }
        if (array_key_exists('sortOrder', $data)) {
            $rules['sortOrder'] = [new Integer(min: 0)];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        // Смена кода запрещена — явная доменная ошибка 422.
        if (array_key_exists('code', $data)) {
            return $this->errors->toResponse(CurrencyValidationException::immutableCode());
        }

        /** @var array{
         *     name?: string,
         *     symbol?: string|null,
         *     minorUnits?: int,
         *     isActive?: bool,
         *     sortOrder?: int
         * } $payload
         */
        $payload = [];
        if (array_key_exists('name', $data)) {
            $payload['name'] = (string) $data['name'];
        }
        if (array_key_exists('symbol', $data)) {
            $payload['symbol'] = $this->symbol($data);
        }
        if (array_key_exists('minorUnits', $data)) {
            $payload['minorUnits'] = (int) $data['minorUnits'];
        }
        if (array_key_exists('isActive', $data)) {
            $payload['isActive'] = (bool) $data['isActive'];
        }
        if (array_key_exists('sortOrder', $data)) {
            $payload['sortOrder'] = (int) $data['sortOrder'];
        }

        try {
            $currency = $this->currencyService->updateCurrency($code, $payload);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($currency, $this->presenter);
    }

    #[OA\Delete(
        path: '/currencies/{code}',
        summary: 'Удалить валюту справочника',
        description: '409, если валюта используется в сделках, счетах, операциях, курсах или настройках.',
        tags: ['Currency'],
        parameters: [
            new OA\Parameter(name: 'code', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'GBP')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Валюта удалена', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Валюта не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Валюта используется', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function delete(#[RouteArgument] string $code): ResponseInterface
    {
        try {
            $this->currencyService->deleteCurrency($code);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function symbol(array $data): ?string
    {
        if (!array_key_exists('symbol', $data) || $data['symbol'] === null) {
            return null;
        }
        if (!is_string($data['symbol'])) {
            return null;
        }

        $symbol = trim($data['symbol']);

        return $symbol === '' ? null : $symbol;
    }
}
