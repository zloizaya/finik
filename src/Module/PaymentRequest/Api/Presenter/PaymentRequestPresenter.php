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

namespace App\Module\PaymentRequest\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Service\PaymentRequestServiceInterface;
use App\Module\PaymentRequest\Domain\ValueObject\BudgetTrafficLight;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;

/**
 * @implements PresenterInterface<PaymentRequest>
 */
final readonly class PaymentRequestPresenter implements PresenterInterface
{
    public function __construct(
        private PaymentRequestServiceInterface $paymentRequestService,
        private ProjectRepositoryInterface $projectRepository,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private WalletRepositoryInterface $walletRepository,
        private CategoryRepositoryInterface $categoryRepository,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PaymentRequest) {
            return [];
        }

        return $this->presentBase($value);
    }

    /**
     * Детальная карточка: базовые поля + светофор + маршрут согласования.
     *
     * @param array<int|string, mixed> $approvals
     */
    public function presentDetail(PaymentRequest $request, array $approvals): array
    {
        return $this->presentBase($request) + ['approvals' => $approvals];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBase(PaymentRequest $request): array
    {
        $projectId = $request->getProjectId();
        $counterpartyId = $request->getCounterpartyId();
        $walletId = $request->getWalletId();
        $categoryId = $request->getCategoryId();

        return [
            'id' => $request->getId(),
            'number' => $request->getNumber(),
            'status' => $request->getStatus()->value,
            'statusLabel' => $request->getStatus()->label(),
            'amount' => $request->getAmount(),
            'currency' => $request->getCurrency(),
            'dueDate' => $request->getDueDate()->format('Y-m-d'),
            'description' => $request->getDescription(),
            'projectId' => $projectId,
            'projectName' => $projectId === null
                ? null
                : $this->projectRepository->findById($projectId)?->getName(),
            'budgetId' => $request->getBudgetId(),
            'counterpartyId' => $counterpartyId,
            'counterpartyName' => $counterpartyId === null
                ? null
                : $this->counterpartyRepository->findById($counterpartyId)?->getName(),
            'walletId' => $walletId,
            'walletName' => $walletId === null
                ? null
                : $this->walletRepository->findById($walletId)?->getName(),
            'categoryId' => $categoryId,
            'categoryName' => $categoryId === null
                ? null
                : $this->categoryRepository->findById($categoryId)?->getName(),
            'createdBy' => $request->getCreatedBy(),
            'createdAt' => $request->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $request->getUpdatedAt()?->format(DATE_ATOM),
            'decidedAt' => $request->getDecidedAt()?->format(DATE_ATOM),
            'paidAt' => $request->getPaidAt()?->format(DATE_ATOM),
            'scheduledPaymentId' => $request->getScheduledPaymentId(),
            'trafficLight' => $this->trafficLight($request),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function trafficLight(PaymentRequest $request): ?array
    {
        if ($request->getBudgetId() === null) {
            return null;
        }

        $light = $this->paymentRequestService->trafficLight((int) $request->getId());

        return $light instanceof BudgetTrafficLight ? $light->toArray() : null;
    }
}