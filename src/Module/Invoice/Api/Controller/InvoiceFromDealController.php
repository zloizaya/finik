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

namespace App\Module\Invoice\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Repository\DealItemRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use App\Module\Invoice\Api\Presenter\InvoicePresenter;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Service\InvoiceItemServiceInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function is_array;

final readonly class InvoiceFromDealController
{
    public function __construct(
        private DealRepositoryInterface $deals,
        private DealItemRepositoryInterface $dealItems,
        private InvoiceServiceInterface $invoices,
        private InvoiceItemServiceInterface $invoiceItems,
        private InvoicePresenter $presenter,
        private ResponseFactory $responseFactory,
        private DocumentNumberingServiceInterface $numbering,
    ) {
    }

    #[OA\Post(
        path: '/invoices/from-deal/{dealId}',
        summary: 'Создать счёт из сделки с копированием позиций',
        tags: ['Invoice'],
        responses: [
            new OA\Response(response: 201, description: 'Счёт создан'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
            new OA\Response(response: 422, description: 'У сделки нет получателя'),
        ],
    )]
    public function create(ServerRequestInterface $request, #[RouteArgument] int $dealId): ResponseInterface
    {
        $deal = $this->deals->findById($dealId);
        if ($deal === null) {
            return $this->responseFactory->notFound(DealNotFoundException::forId($dealId)->getMessage());
        }

        if ($deal->getCounterpartyId() === null && $deal->getContactId() === null) {
            return $this->responseFactory->fail(
                'У сделки не заполнен контрагент или контакт.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        $items = $this->dealItems->findByDeal($dealId);
        $amount = $deal->getAmount();
        if ($items !== []) {
            $amount = 0;
            foreach ($items as $item) {
                $amount += $item->getAmount();
            }
        }

        $issuedAt = new \DateTimeImmutable();
        if (isset($data['issuedAt']) && (string) $data['issuedAt'] !== '') {
            $issuedAt = new \DateTimeImmutable((string) $data['issuedAt']);
        }
        $dueAt = $issuedAt->modify('+30 days');
        if (isset($data['dueAt']) && (string) $data['dueAt'] !== '') {
            $dueAt = new \DateTimeImmutable((string) $data['dueAt']);
        }

        try {
            $number = isset($data['number']) && trim((string) $data['number']) !== ''
                ? (string) $data['number']
                : ($this->numbering->isEnabled('invoice')
                    ? $this->numbering->generate('invoice', $issuedAt)
                    : 'СЧ-' . $dealId . '-' . $issuedAt->format('YmdHis'));
            $invoice = $this->invoices->create(
                number: $number,
                counterpartyId: $deal->getCounterpartyId(),
                kind: InvoiceKind::from((string) ($data['kind'] ?? InvoiceKind::RECEIVABLE->value))->value,
                issuedAt: $issuedAt,
                amount: $amount,
                dueAt: $dueAt,
                contractId: $deal->getContractId(),
                currency: $deal->getCurrency(),
                description: isset($data['description'])
                    ? (string) $data['description']
                    : 'Счёт по сделке «' . $deal->getTitle() . '»',
                projectId: $deal->getProjectId(),
                legalEntityId: $deal->getLegalEntityId(),
                dealId: $dealId,
                contactId: $deal->getContactId(),
                discountPercent: isset($data['discountPercent']) && $data['discountPercent'] !== ''
                    ? (int) $data['discountPercent']
                    : 0,
                legalEntityRequisiteId: isset($data['legalEntityRequisiteId']) && $data['legalEntityRequisiteId'] !== ''
                    ? (int) $data['legalEntityRequisiteId']
                    : null,
                counterpartyRequisiteId: isset($data['counterpartyRequisiteId']) && $data['counterpartyRequisiteId'] !== ''
                    ? (int) $data['counterpartyRequisiteId']
                    : null,
            );

            if ($items !== []) {
                $rows = [];
                foreach ($items as $index => $item) {
                    $rows[] = [
                        'name' => $item->getName(),
                        'quantity' => $item->getQuantity(),
                        'price' => $item->getPrice(),
                        'productId' => $item->getProductId(),
                        'unit' => $item->getUnit(),
                        'vatRate' => $item->getVatRate(),
                        'discountPercent' => $item->getDiscountPercent(),
                        'sortOrder' => $index * 10,
                    ];
                }
                $this->invoiceItems->replace((int) $invoice->getId(), $rows);
                $invoice = $this->invoices->findById((int) $invoice->getId()) ?? $invoice;
            }
        } catch (\Throwable $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory
            ->success($invoice, $this->presenter)
            ->withStatus(Status::CREATED);
    }
}
