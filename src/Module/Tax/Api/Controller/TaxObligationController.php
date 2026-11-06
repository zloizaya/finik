<?php

declare(strict_types=1);

namespace App\Module\Tax\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Tax\Domain\Entity\TaxObligation;
use App\Module\Tax\Domain\Exception\TaxObligationConflictException;
use App\Module\Tax\Domain\Exception\TaxObligationNotFoundException;
use App\Module\Tax\Domain\Exception\TaxObligationValidationException;
use App\Module\Tax\Domain\Service\TaxCalendarServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function is_array;

final readonly class TaxObligationController
{
    public function __construct(
        private TaxCalendarServiceInterface $service,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(path: '/tax/obligations', summary: 'Создать налоговое обязательство', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }
        try {
            return $this->responseFactory->success($this->present($this->service->create($data)))->withStatus(Status::CREATED);
        } catch (TaxObligationValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (TaxObligationConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Get(path: '/tax/obligations/{id}', summary: 'Налоговое обязательство', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->present($this->find($id)));
        } catch (TaxObligationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Patch(path: '/tax/obligations/{id}', summary: 'Изменить налоговое обязательство', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data) || $data === []) {
            return $this->responseFactory->fail('body: Empty or invalid JSON body.');
        }
        try {
            return $this->responseFactory->success($this->present($this->service->update($id, $data)));
        } catch (TaxObligationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaxObligationConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Delete(path: '/tax/obligations/{id}', summary: 'Удалить налоговое обязательство', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);

            return $this->responseFactory->success(['deleted' => true]);
        } catch (TaxObligationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tax/obligations/{id}/pay', summary: 'Отметить обязательство оплаченным', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function pay(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $transactionId = isset($data['transaction_id']) && $data['transaction_id'] !== '' ? (int) $data['transaction_id'] : null;
        $paidAt = isset($data['paid_at']) && $data['paid_at'] !== '' ? (string) $data['paid_at'] : null;
        try {
            return $this->responseFactory->success($this->present($this->service->markPaid($id, $transactionId, $paidAt)));
        } catch (TaxObligationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaxObligationConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (TaxObligationValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Post(path: '/tax/obligations/{id}/cancel', summary: 'Отменить обязательство', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function cancel(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->present($this->service->cancel($id)));
        } catch (TaxObligationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaxObligationConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    private function find(int $id): TaxObligation
    {
        return $this->service->findById($id);
    }

    /** @return array<string, mixed> */
    private function present(TaxObligation $item): array
    {
        return [
            'id' => $item->getId(),
            'taxProfileId' => $item->getTaxProfileId(),
            'kind' => $item->getKind()->value,
            'periodStart' => $item->getPeriodStart()->format('Y-m-d'),
            'periodEnd' => $item->getPeriodEnd()->format('Y-m-d'),
            'dueDate' => $item->getDueDate()->format('Y-m-d'),
            'amount' => $item->getAmount(),
            'status' => $item->getStatus()->value,
            'paidAt' => $item->getPaidAt()?->format(DATE_ATOM),
            'transactionId' => $item->getTransactionId(),
            'note' => $item->getNote(),
        ];
    }
}
