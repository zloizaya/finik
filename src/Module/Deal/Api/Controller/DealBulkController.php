<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealBulkResultPresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Service\DealAccessServiceInterface;
use App\Module\Deal\Domain\Service\DealBulkServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\Rule\Count;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function array_map;
use function is_array;

final readonly class DealBulkController
{
    private const ACTIONS = [
        'move_stage',
        'move_pipeline',
        'assign',
        'change_type',
        'add_tags',
        'remove_tags',
        'delete',
        'restore',
    ];

    public function __construct(
        private DealBulkServiceInterface $service,
        private DealAccessServiceInterface $dealAccess,
        private DealRepositoryInterface $deals,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealBulkResultPresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Post(
        path: '/deals/bulk',
        summary: 'Массовая операция над сделками',
        description: 'До 200 id, частичный результат {applied, skipped, errors, updated}.',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Результат массовой операции'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        $result = $this->validator->validate($data, [
            'action' => [new Required(), new In(self::ACTIONS)],
            'ids' => [new Required(), new Each(new Integer(min: 1)), new Count(min: 1, max: 200)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array<string, mixed> $payload */
        $payload = $data;
        unset($payload['action'], $payload['ids']);

        /** @var list<int> $ids */
        $ids = array_map(static fn(mixed $id): int => (int) $id, (array) $data['ids']);

        $restrictedId = $this->dealAccess->restrictedResponsibleId();
        if ($restrictedId !== null) {
            foreach ($ids as $id) {
                $deal = $this->deals->findWithDeleted($id);
                if ($deal === null || $deal->getResponsibleId() !== $restrictedId) {
                    return $this->responseFactory->notFound('Deal not found.');
                }
            }
        }

        try {
            $resultData = $this->service->execute(
                (string) $data['action'],
                $ids,
                $payload,
                $this->currentUser->get(),
            );
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($resultData, $this->presenter);
    }
}
