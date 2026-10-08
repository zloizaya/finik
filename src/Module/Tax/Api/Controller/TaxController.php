<?php

declare(strict_types=1);

namespace App\Module\Tax\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\ResponseFactory;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Tax\Application\Service\TaxServiceInterface;
use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Enum\TaxRegime;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;
use DateTimeImmutable;

final readonly class TaxController
{
    public function __construct(
        private TaxServiceInterface $taxService,
        private TaxProfileRepositoryInterface $taxProfileRepository,
        private LegalEntityRepositoryInterface $legalEntityRepository,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

        #[OA\Get(
        path: '/tax/profile',
        summary: 'Текущий налоговый профиль',
        description: 'Профили раздельные по юрлицам: без legalEntityId — глобальный (без юрлица).',
        tags: ['Tax'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Профиль конкретного юрлица (этап N4)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Активный профиль', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Активный профиль не создан', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function profile(ServerRequestInterface $request): ResponseInterface
    {
        $legalEntityId = $this->legalEntityIdQuery($request);
        $profile = $this->taxProfileRepository->findActiveForLegalEntity($legalEntityId);
        if (!$profile) {
            return $this->responseFactory->notFound('Tax profile not found.');
        }
        return $this->responseFactory->success($this->profileToArray($profile));
    }

        #[OA\Post(
        path: '/tax/profile',
        summary: 'Создать/заменить налоговый профиль',
        description: 'Активный профиль один на область (глобальную или юрлица): прежний в этой области удаляется. Ответ 200 (не 201).',
        tags: ['Tax'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'regime', type: 'string', enum: ['usn_income', 'usn_income_expense', 'patent', 'osno']),
                    new OA\Property(property: 'rate', type: 'integer', example: 6),
                    new OA\Property(property: 'region', type: 'string', example: '77'),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'Привязка профиля к юрлицу (этап N4); без него — глобальный профиль'),
                ],
                required: ['regime', 'rate'],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Созданный профиль', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody() ?? [];
        if (!is_array($data)) {
            return $this->responseFactory->fail('Invalid payload');
        }
        $result = $this->validator->validate($data, [
            'regime' => [new Required(), new In(['usn_income', 'usn_income_expense', 'patent', 'osno'])],
            'rate' => [new Integer(min: 1, max: 100, skipOnEmpty: true)],
            // Длина — отдельным правилом: у `StringValue` параметра max нет.
            'region' => [new StringValue(skipOnEmpty: true), new Length(max: 20, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $legalEntityId = null;
        if (array_key_exists('legalEntityId', $data) && $data['legalEntityId'] !== null && $data['legalEntityId'] !== '') {
            $legalEntityId = (int) $data['legalEntityId'];
            if ($this->legalEntityRepository->findById($legalEntityId) === null) {
                return $this->responseFactory->notFound(LegalEntityNotFoundException::forId($legalEntityId)->getMessage());
            }
        }

        // Активный профиль один на область: прежний глобальный заменяется
        // глобальным, профиль юрлица — профилем того же юрлица.
        $existing = $this->taxProfileRepository->findActiveForLegalEntity($legalEntityId);
        if ($existing) {
            $this->taxProfileRepository->delete($existing);
        }
        $regimeVal = $data['regime'] ?? null;
        $regime = is_string($regimeVal) ? TaxRegime::tryFrom($regimeVal) : null;
        if ($regime === null) {
            return $this->responseFactory->fail('Invalid payload');
        }
        $rate = isset($data['rate']) && is_numeric($data['rate']) ? (int)$data['rate'] : null;
        $region = isset($data['region']) && is_string($data['region']) && $data['region'] !== ''
            ? $data['region']
            : null;
        $isActive = isset($data['isActive']) && is_bool($data['isActive']) ? $data['isActive'] : true;
        $profile = new TaxProfile(
            $regime,
            $rate,
            $region,
            $isActive,
            $legalEntityId,
        );
        $this->taxProfileRepository->save($profile);
        return $this->responseFactory->success($this->profileToArray($profile));
    }

        #[OA\Get(
        path: '/tax/calculation',
        summary: 'Расчёт налога за период',
        description: 'Профиль не обязателен: без него режим usn_income, ставка 6. contributions всегда 0. C legalEntityId (или скоупом restricted-пользователя) суммы считаются только по операциям юрлица, режим — профиль юрлица → реквизиты юрлица → глобальный профиль.',
        tags: ['Tax'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-01-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-03-31')),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Юрлицо (этап N4); несуществующее → 404, чужое restricted-пользователю → 403'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Расчёт: regime/rate/taxBase/taxAmount/contributions/totalToPay/dueDates', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function calculation(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $fromParam = $query['from'] ?? null;
        $toParam = $query['to'] ?? null;
        $from = is_string($fromParam) ? $fromParam : '';
        $to = is_string($toParam) ? $toParam : '';
        $scope = LegalEntityScope::effective($request);
        try {
            $res = $this->taxService->calculate($from, $to, $scope);
            return $this->responseFactory->success($res);
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (\Throwable $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: 422);
        }
    }

        #[OA\Get(
        path: '/tax/calculation/consolidated',
        summary: 'Консолидированный расчёт налога по юрлицам',
        description: 'Итог по всем юрлицам в границах скоупа + разбивка byEntity (regime/rate/taxBase/taxAmount). Юрлица без операций попадают в byEntity с нулями.',
        tags: ['Tax'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-01-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-03-31')),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Ограничить одним юрлицом (этап N4)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'from/to/total + byEntity[]', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function calculationConsolidated(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $fromParam = $query['from'] ?? null;
        $toParam = $query['to'] ?? null;
        $from = is_string($fromParam) ? $fromParam : '';
        $to = is_string($toParam) ? $toParam : '';
        $scope = LegalEntityScope::effective($request);
        try {
            $res = $this->taxService->consolidated($from, $to, $scope);
            return $this->responseFactory->success($res);
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (\Throwable $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: 422);
        }
    }

        #[OA\Get(
        path: '/tax/calendar',
        summary: 'Календарь сроков уплаты',
        description: 'Заглушка: dueDates всегда пуст.',
        tags: ['Tax'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'year', in: 'query', schema: new OA\Schema(type: 'integer', example: 2026)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Календарь (dueDates: [])', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function calendar(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $yearParam = $query['year'] ?? null;
        $year = is_numeric($yearParam) ? (int)$yearParam : (int)date('Y');
        return $this->responseFactory->success(['year' => $year, 'dueDates' => []]);
    }

    private function profileToArray(TaxProfile $p): array
    {
        return [
            'id' => $p->getId(),
            'regime' => $p->getRegime()->value,
            'rate' => $p->getRate(),
            'region' => $p->getRegion(),
            'legalEntityId' => $p->getLegalEntityId(),
            'isActive' => $p->isActive(),
            'createdAt' => $p->getCreatedAt()->format('c'),
        ];
    }

    /**
     * Явный `?legalEntityId=` из query: null — не задан/не число (scope
     * ограничен middleware-ом на нечисловые значения для restricted-ролей).
     */
    private function legalEntityIdQuery(ServerRequestInterface $request): ?int
    {
        $value = $request->getQueryParams()['legalEntityId'] ?? null;
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }
}
