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

namespace App\Module\Assistant\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\ResponseFactory;
use App\Module\Assistant\Domain\Exception\AssistantIntentNotRecognizedException;
use App\Module\Assistant\Domain\Service\AssistantServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use OpenApi\Attributes as OA;

/**
 * Ассистент-навигатор: POST /assistant/ask — вопрос на русском → интент +
 * текстовый ответ + структурированные данные. Нераспознанный вопрос → 422
 * со списком интентов (явный отказ, без «галлюцинаций»).
 */
final readonly class AssistantController
{
    public function __construct(
        private AssistantServiceInterface $assistantService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Post(
        path: '/assistant/ask',
        summary: 'Вопрос ассистенту-навигатору (без LLM)',
        description: 'Детерминированный разбор вопроса: траты по категории за период, дебиторка, прогноз кассовых разрывов, топ контрагентов, аномалии, остатки кошельков.',
        tags: ['Assistant'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                type: 'object',
                required: ['question'],
                properties: [
                    new OA\Property(
                        property: 'question',
                        type: 'string',
                        minLength: 3,
                        maxLength: 1000,
                        example: 'сколько потратили на аренду за январь',
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Ответ: intent, answer (текст на русском), data (структурированный результат), sourceEndpoint (использованный отчёт)',
                content: new OA\JsonContent(
                    type: 'object',
                    properties: [
                        new OA\Property(property: 'intent', type: 'string', example: 'spend_by_category'),
                        new OA\Property(property: 'answer', type: 'string', example: 'За 2026-01-01..2026-01-31 расходы «Аренда» — 45 000,00 ₽ (12% всех расходов).'),
                        new OA\Property(property: 'data', type: 'object', description: 'Намерение-зависимые данные'),
                        new OA\Property(property: 'sourceEndpoint', type: 'string', example: '/reports/income-statement'),
                    ],
                ),
            ),
            new OA\Response(response: 422, description: 'Вопрос не распознан или ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function ask(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            $data = [];
        }

        $validated = $this->validator->validate($data, [
            'question' => [
                new Required(),
                new StringValue(skipOnEmpty: true),
                new Length(min: 3, max: 1000),
            ],
        ]);

        if (!$validated->isValid()) {
            return $this->responseFactory->failValidation($validated);
        }

        $allowedWalletIds = $request->getAttribute('allowedWalletIds');
        if (!is_array($allowedWalletIds)) {
            $allowedWalletIds = null;
        }
        /** @var list<int>|null $allowedWalletIds */

        try {
            $answer = $this->assistantService->ask(
                (string) $data['question'],
                $allowedWalletIds,
                LegalEntityScope::effectiveList($request),
            );
        } catch (AssistantIntentNotRecognizedException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($answer->toArray());
    }
}
