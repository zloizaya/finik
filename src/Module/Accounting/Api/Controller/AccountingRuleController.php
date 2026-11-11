<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Accounting\Api\AccountingApiExceptionMapper;
use App\Module\Accounting\Api\Presenter\AccountingRulePresenter;
use App\Module\Accounting\Domain\Service\AccountingRuleServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

/**
 * Правила автоматических проводок.
 */
final readonly class AccountingRuleController
{
    public function __construct(
        private AccountingRuleServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private AccountingRulePresenter $presenter,
        private AccountingApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/accounting/rules',
        summary: 'Список правил проводок',
        tags: ['Accounting'],
        responses: [
            new OA\Response(response: 200, description: 'Правила', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->service->findAll(),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Patch(
        path: '/accounting/rules/{id}',
        summary: 'Обновить правило проводки',
        description: 'НДС включается только при applyVat=true, vatAccountId и положительном vatRateBp.',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Правило обновлено', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Правило/счёт не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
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
        if (array_key_exists('debitAccountId', $data)) {
            $rules['debitAccountId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('creditAccountId', $data)) {
            $rules['creditAccountId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('vatAccountId', $data)) {
            $rules['vatAccountId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('vatRateBp', $data)) {
            $rules['vatRateBp'] = [new Integer(min: 0, max: 10_000, skipOnEmpty: true)];
        }
        if (array_key_exists('applyVat', $data)) {
            $rules['applyVat'] = [new BooleanValue()];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{
         *     debitAccountId?: int,
         *     creditAccountId?: int,
         *     vatAccountId?: int|null,
         *     vatRateBp?: int|null,
         *     applyVat?: bool,
         *     isActive?: bool
         * } $payload
         */
        $payload = [];
        foreach (['debitAccountId', 'creditAccountId'] as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = (int) $data[$field];
            }
        }
        if (array_key_exists('vatAccountId', $data)) {
            $payload['vatAccountId'] = $data['vatAccountId'] === null || $data['vatAccountId'] === ''
                ? null
                : (int) $data['vatAccountId'];
        }
        if (array_key_exists('vatRateBp', $data)) {
            $payload['vatRateBp'] = $data['vatRateBp'] === null || $data['vatRateBp'] === ''
                ? null
                : (int) $data['vatRateBp'];
        }
        if (array_key_exists('applyVat', $data)) {
            $payload['applyVat'] = (bool) $data['applyVat'];
        }
        if (array_key_exists('isActive', $data)) {
            $payload['isActive'] = (bool) $data['isActive'];
        }

        try {
            $rule = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($rule, $this->presenter);
    }
}
