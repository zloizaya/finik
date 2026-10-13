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

namespace App\Module\Categorization\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Categorization\Domain\Service\AutoCategorizationServiceInterface;
use App\Module\Categorization\Domain\ValueObject\ApplyResult;
use App\Module\Categorization\Domain\ValueObject\DryRunResult;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

/**
 * Батч-автокатегоризация операций: dry-run (предпросмотр) и apply (применение).
 */
final readonly class CategorizationController
{
    public function __construct(
        private ResponseFactory $responseFactory,
        private AutoCategorizationServiceInterface $autoCategorizationService,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Post(
        path: '/categorization/dry-run',
        summary: 'Dry-run автокатегоризации',
        description: 'Показывает, какие правила сработали бы на указанных операциях (ничего не изменяет). '
            . 'confidence = доля условий правила, совпавших с операцией; `matchedRules` — все правила-кандидаты '
            . '(порядок `priority ASC, id ASC`, категории чужого типа пропускаются).',
        tags: ['Categorization'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(
                        property: 'transactionIds',
                        type: 'array',
                        items: new OA\Items(type: 'integer'),
                        example: [101, 102],
                        description: 'Операции, для которых строятся предложения',
                    ),
                ],
                required: ['transactionIds'],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Предложения и сводка', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function dryRun(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            $data = [];
        }

        $result = $this->validator->validate($data, [
            'transactionIds' => [new Required(), new Each(new Integer(min: 1))],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var list<int> $transactionIds */
        $transactionIds = $data['transactionIds'];
        $dryRun = $this->autoCategorizationService->dryRun($transactionIds);

        return $this->responseFactory->success($this->formatDryRun($dryRun));
    }

    #[OA\Post(
        path: '/categorization/apply',
        summary: 'Применить автокатегоризацию',
        description: 'Проставляет категории по совпавшим правилам. '
            . 'Идемпотентна: уже проставленная категория не перезаписывается, повторный запуск не создаёт записей. '
            . 'Ни одна ошибка на отдельной операции не прерывает батч — они попадают в `errors`.',
        tags: ['Categorization'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(
                        property: 'transactionIds',
                        type: 'array',
                        items: new OA\Items(type: 'integer'),
                        example: [101, 102],
                        description: 'Операции, к которым применяются правила',
                    ),
                ],
                required: ['transactionIds'],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Применено/пропущено/ошибки', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function apply(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            $data = [];
        }

        $result = $this->validator->validate($data, [
            'transactionIds' => [new Required(), new Each(new Integer(min: 1))],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var list<int> $transactionIds */
        $transactionIds = $data['transactionIds'];
        $apply = $this->autoCategorizationService->apply($transactionIds);

        return $this->responseFactory->success($this->formatApply($apply));
    }

    /**
     * @return array{
     *     suggestions: list<array{
     *         transactionId:int,
     *         categoryId:?int,
     *         projectId:?int,
     *         confidence:float,
     *         matchedRules:list<array{ruleId:int, matchedConditions:list<string>}>
     *     }>,
     *     summary: array{total:int, matched:int, unmatched:int}
     * }
     */
    private function formatDryRun(DryRunResult $dryRun): array
    {
        return $dryRun->toArray();
    }

    /**
     * @return array{applied:int, skipped:int, errors:list<array{transactionId:int, message:string}>}
     */
    private function formatApply(ApplyResult $apply): array
    {
        return $apply->toArray();
    }
}
