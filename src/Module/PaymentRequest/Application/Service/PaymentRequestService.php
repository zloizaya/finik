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

namespace App\Module\PaymentRequest\Application\Service;

use App\Module\Budget\Domain\Entity\Budget;
use App\Module\Budget\Domain\Repository\BudgetRepositoryInterface;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequestApproval;
use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use App\Module\PaymentRequest\Domain\Enum\PaymentApprovalStatus;
use App\Module\PaymentRequest\Domain\Enum\PaymentRequestStatus;
use App\Module\PaymentRequest\Domain\Enum\StepMode;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestApprovalException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestInvalidTransitionException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestNotFoundException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestPaymentException;
use App\Module\PaymentRequest\Domain\Repository\ApprovalRouteRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestApprovalRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Module\PaymentRequest\Domain\Service\ApprovalRouteResolverInterface;
use App\Module\PaymentRequest\Domain\Service\PaymentRequestServiceInterface;
use App\Module\PaymentRequest\Domain\ValueObject\BudgetTrafficLight;
use App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use Yiisoft\Rbac\ManagerInterface;

use function array_key_exists;
use function in_array;
use function intval;
use function sprintf;

final readonly class PaymentRequestService implements PaymentRequestServiceInterface
{
    public function __construct(
        private PaymentRequestRepositoryInterface $requests,
        private PaymentRequestApprovalRepositoryInterface $approvals,
        private ApprovalRouteRepositoryInterface $routes,
        private ApprovalRouteResolverInterface $routeResolver,
        private BudgetRepositoryInterface $budgets,
        private TransactionRepositoryInterface $transactions,
        private TransactionServiceInterface $transactionService,
        private ScheduledPaymentServiceInterface $scheduledPayments,
        private SettingsServiceInterface $settings,
        private ManagerInterface $rbac,
        private ApprovalNotifier $approvalNotifier,
    ) {
    }

    public function create(
        int $amount,
        string $currency,
        DateTimeImmutable $dueDate,
        int $createdBy,
        ?int $projectId = null,
        ?int $budgetId = null,
        ?int $counterpartyId = null,
        ?int $walletId = null,
        ?int $categoryId = null,
        ?string $description = null,
    ): PaymentRequest {
        $request = new PaymentRequest(
            number: $this->nextNumber($dueDate),
            amount: $amount,
            currency: $currency,
            dueDate: $dueDate,
            createdBy: $createdBy,
            projectId: $projectId,
            budgetId: $budgetId,
            counterpartyId: $counterpartyId,
            walletId: $walletId,
            categoryId: $categoryId,
            description: $description,
        );

        $this->requests->save($request);

        return $request;
    }

    public function findById(int $id): ?PaymentRequest
    {
        return $this->requests->findById($id);
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $projectId = null,
        ?array $allowedProjectIds = null,
    ): PaginatedResult {
        /** @var PaginatedResult<PaymentRequest> $page */
        $page = $this->requests->findPage($params, $status, $projectId, $allowedProjectIds);

        return $page;
    }

    public function update(int $id, array $changes): PaymentRequest
    {
        $request = $this->mustFind($id);

        if ($request->getStatus() !== PaymentRequestStatus::DRAFT) {
            throw PaymentRequestInvalidTransitionException::fromState(
                $request->getStatus()->value,
                PaymentRequestStatus::DRAFT->value,
            );
        }

        if (array_key_exists('amount', $changes)) {
            $request->changeAmount((int) $changes['amount']);
        }
        if (array_key_exists('currency', $changes)) {
            $request->changeCurrency((string) $changes['currency']);
        }
        if (array_key_exists('projectId', $changes)) {
            $request->changeProject($changes['projectId'] === null ? null : (int) $changes['projectId']);
        }
        if (array_key_exists('budgetId', $changes)) {
            $request->changeBudget($changes['budgetId'] === null ? null : (int) $changes['budgetId']);
        }
        if (array_key_exists('counterpartyId', $changes)) {
            $request->changeCounterparty($changes['counterpartyId'] === null ? null : (int) $changes['counterpartyId']);
        }
        if (array_key_exists('walletId', $changes)) {
            $request->changeWallet($changes['walletId'] === null ? null : (int) $changes['walletId']);
        }
        if (array_key_exists('categoryId', $changes)) {
            $request->changeCategory($changes['categoryId'] === null ? null : (int) $changes['categoryId']);
        }
        if (array_key_exists('dueDate', $changes)) {
            $request->changeDueDate(new DateTimeImmutable((string) $changes['dueDate']));
        }
        if (array_key_exists('description', $changes)) {
            $request->changeDescription(
                $changes['description'] === null || $changes['description'] === ''
                    ? null
                    : (string) $changes['description'],
            );
        }

        $this->requests->save($request);

        return $request;
    }

    public function delete(int $id): void
    {
        $request = $this->mustFind($id);

        if (!$this->isDeletable($request->getStatus())) {
            throw PaymentRequestInvalidTransitionException::fromState(
                $request->getStatus()->value,
                'deleted',
            );
        }

        $this->requests->delete($request);
    }

    public function submit(int $id): PaymentRequest
    {
        $request = $this->mustFind($id);

        if ($request->getStatus() !== PaymentRequestStatus::DRAFT) {
            throw PaymentRequestInvalidTransitionException::alreadySubmitted();
        }

        $rows = $this->buildApprovalRows($request);

        // Переподача: старые токены внешнего согласования больше не действуют.
        if ($rows !== []) {
            $this->approvalNotifier->purge((int) $request->getId());
        }

        $this->approvals->deleteByRequest((int) $request->getId());
        /** @var list<PaymentRequestApproval> $approvals */
        $approvals = [];
        foreach ($rows as $row) {
            $approval = new PaymentRequestApproval(
                requestId: (int) $request->getId(),
                approverId: $row['approverId'],
                order: $row['order'],
                mode: $row['mode'],
                decidedVia: DecidedVia::WEB,
            );
            $this->approvals->save($approval);
            $approvals[] = $approval;
        }

        $request->submit();
        $this->requests->save($request);

        if ($rows === []) {
            // Нет подходящего маршрута — авто-согласование.
            $request->markApproved(new DateTimeImmutable());
            $this->requests->save($request);
        } else {
            $this->approvalNotifier->notify($request, $approvals, new DateTimeImmutable());
        }

        return $request;
    }

    public function resendExternalApprovals(int $id): int
    {
        $request = $this->mustFind($id);

        if ($request->getStatus() !== PaymentRequestStatus::PENDING) {
            throw PaymentRequestInvalidTransitionException::fromState(
                $request->getStatus()->value,
                'resent',
            );
        }

        $rows = $this->approvals->findByRequest($id);
        if ($rows === []) {
            throw new PaymentRequestApprovalException('Approval step is not assigned to anyone.');
        }

        // Старые ссылки перестают действовать, согласующие получают новые.
        $this->approvalNotifier->purge((int) $request->getId());
        $this->approvalNotifier->notify($request, $rows, new DateTimeImmutable());

        $approvers = [];
        foreach ($rows as $row) {
            $approvers[$row->getApproverId()] = true;
        }

        return count($approvers);
    }

    public function approve(
        int $id,
        int $approverId,
        string $comment = '',
        DecidedVia $via = DecidedVia::WEB,
    ): PaymentRequest {
        return $this->decide($id, $approverId, $comment, approve: true, via: $via);
    }

    public function reject(
        int $id,
        int $approverId,
        string $comment = '',
        DecidedVia $via = DecidedVia::WEB,
    ): PaymentRequest {
        return $this->decide($id, $approverId, $comment, approve: false, via: $via);
    }

    private function decide(
        int $id,
        int $approverId,
        string $comment,
        bool $approve,
        DecidedVia $via = DecidedVia::WEB,
    ): PaymentRequest {
        $request = $this->mustFind($id);

        if ($request->getStatus() !== PaymentRequestStatus::PENDING) {
            throw new PaymentRequestApprovalException('Approval is only possible while the request is pending.');
        }

        $rows = $this->approvals->findByRequest($id);
        if ($rows === []) {
            throw new PaymentRequestApprovalException('Approval step is not assigned to anyone.');
        }

        $byOrder = $this->groupByOrder($rows);
        $blockingOrder = $this->blockingOrder($byOrder);
        if ($blockingOrder === null) {
            throw PaymentRequestApprovalException::alreadyDecided();
        }

        $myRow = null;
        foreach ($rows as $row) {
            if ($row->getApproverId() === $approverId) {
                $myRow = $row;
                break;
            }
        }

        if ($myRow === null) {
            throw PaymentRequestApprovalException::forbiddenForApprover();
        }
        if ($myRow->getOrder() !== $blockingOrder) {
            throw PaymentRequestApprovalException::orderViolation($blockingOrder);
        }
        if ($myRow->isDecided()) {
            throw PaymentRequestApprovalException::alreadyDecided();
        }

        $now = new DateTimeImmutable();
        if ($approve) {
            $myRow->approve($comment, $via, $now);
        } else {
            $myRow->reject($comment, $via, $now);
        }
        $this->approvals->save($myRow);

        if ($approve) {
            // Заявка согласована только когда пройдены ВСЕ группы шагов.
            if ($this->blockingOrder($this->groupByOrder($this->approvals->findByRequest($id))) === null) {
                $request->markApproved($now);
                $this->requests->save($request);
            }
        } else {
            $request->markRejected($now);
            $this->requests->save($request);
        }

        return $request;
    }

    public function pay(
        int $id,
        string $mode = 'immediate',
        ?int $walletId = null,
        ?DateTimeImmutable $paidAt = null,
    ): PaymentRequest {
        $request = $this->mustFind($id);

        if ($request->getStatus() !== PaymentRequestStatus::APPROVED) {
            throw PaymentRequestInvalidTransitionException::fromState(
                $request->getStatus()->value,
                PaymentRequestStatus::PAID->value,
            );
        }

        $now = $paidAt ?? new DateTimeImmutable();

        if ($mode === 'immediate') {
            $walletId ??= $request->getWalletId();
            if ($walletId === null) {
                throw PaymentRequestPaymentException::walletRequired();
            }

            $this->transactionService->createExpense(
                walletId: $walletId,
                amount: $request->getAmount(),
                date: $request->getDueDate(),
                categoryId: $request->getCategoryId(),
                description: $request->getDescription()
                    ?? 'Оплата по заявке ' . $request->getNumber(),
                vatRate: null,
                counterpartyId: $request->getCounterpartyId(),
                vatIncluded: true,
                projectId: $request->getProjectId(),
            );
        } elseif ($mode === 'schedule') {
            $scheduled = $this->scheduledPayments->create(
                dueDate: $request->getDueDate(),
                amount: $request->getAmount(),
                direction: 'out',
                currency: $request->getCurrency(),
                counterpartyId: $request->getCounterpartyId(),
                walletId: $request->getWalletId(),
                categoryId: $request->getCategoryId(),
                description: $request->getDescription()
                    ?? 'Оплата по заявке ' . $request->getNumber(),
                projectId: $request->getProjectId(),
            );
            $request->linkScheduledPayment((int) $scheduled->getId());
        } else {
            throw PaymentRequestPaymentException::unsupportedMode($mode);
        }

        $request->markPaid($now);
        $this->requests->save($request);

        return $request;
    }

    public function trafficLight(int $id): ?BudgetTrafficLight
    {
        $request = $this->mustFind($id);

        $budgetId = $request->getBudgetId();
        if ($budgetId === null) {
            return null;
        }
        $budget = $this->resolveBudget($budgetId);
        if ($budget === null) {
            return null;
        }

        return $this->computeLight(
            budget: $budget,
            requestedAmount: $request->getAmount(),
            asOf: $request->getDueDate(),
            excludeId: (int) $request->getId(),
        );
    }

    public function previewTrafficLight(int $amount, int $budgetId, DateTimeImmutable $dueDate): BudgetTrafficLight
    {
        $budget = $this->resolveBudget($budgetId);
        if ($budget === null) {
            throw PaymentRequestPaymentException::budgetNotFound($budgetId);
        }

        return $this->computeLight($budget, $amount, $dueDate, 0);
    }

    private function computeLight(Budget $budget, int $requestedAmount, DateTimeImmutable $asOf, int $excludeId): BudgetTrafficLight
    {
        $spent = $this->transactions->sumExpensesTotal(
            categoryId: $budget->getCategory()?->getId(),
            from: $budget->getPeriodStart(),
            to: $budget->getPeriodEnd(),
            projectId: $budget->getProjectId(),
        );

        $committed = $this->requests->sumCommitted(
            budgetId: (int) $budget->getId(),
            projectId: $budget->getProjectId(),
            asOf: $asOf,
            excludeId: $excludeId,
        );

        return BudgetTrafficLight::calculate(
            budgetAmount: $budget->getLimit(),
            spent: $spent,
            committed: $committed,
            requestedAmount: $requestedAmount,
            warningThreshold: $this->settings->getBudgetWarningThreshold(),
        );
    }

    private function resolveBudget(int $budgetId): ?Budget
    {
        $budget = $this->budgets->findById($budgetId);

        return $budget !== null && $budget->getDeletedAt() === null ? $budget : null;
    }

    /**
     * @return list<array{order: int, mode: \App\Module\PaymentRequest\Domain\Enum\StepMode, approverId: int}>
     */
    private function buildApprovalRows(PaymentRequest $request): array
    {
        $matched = null;
        foreach ($this->routes->findActive() as $route) {
            if ($this->routeResolver->match(
                route: $route,
                amount: $request->getAmount(),
                projectId: $request->getProjectId(),
                categoryId: $request->getCategoryId(),
            )) {
                $matched = $route;
                break;
            }
        }

        if ($matched === null) {
            return [];
        }

        $userIdsForRole = fn (string $role): array => $this->userIdsForRole($role);

        return $this->routeResolver->resolveSteps($matched, $userIdsForRole);
    }

    /**
     * Пользователи роли (включая роли-родители) как положительные int.
     *
     * @return list<int>
     */
    private function userIdsForRole(string $role): array
    {
        $result = [];
        /** @var list<string|int> $ids */
        $ids = $this->rbac->getUserIdsByRoleName($role);

        foreach ($ids as $id) {
            $user = intval($id);
            if ($user > 0) {
                $result[] = $user;
            }
        }

        return $result;
    }

    /**
     * @param list<PaymentRequestApproval> $rows
     * @return array<int, list<PaymentRequestApproval>>
     */
    private function groupByOrder(array $rows): array
    {
        $byOrder = [];
        foreach ($rows as $row) {
            $byOrder[$row->getOrder()][] = $row;
        }
        ksort($byOrder);

        return $byOrder;
    }

    /**
     * Номер первого (по порядку) шага, который ещё не пройден.
     * null — все шаги пройдены (заявка согласована).
     *
     * @param array<int, list<PaymentRequestApproval>> $byOrder
     */
    private function blockingOrder(array $byOrder): ?int
    {
        foreach ($byOrder as $order => $group) {
            if (!$this->groupPassed($group)) {
                return $order;
            }
        }

        return null;
    }

    /**
     * @param list<PaymentRequestApproval> $group
     */
    private function groupPassed(array $group): bool
    {
        if ($group === []) {
            return true;
        }

        if ($group[0]->getMode() === StepMode::ANY) {
            foreach ($group as $row) {
                if ($row->getStatus() === PaymentApprovalStatus::APPROVED) {
                    return true;
                }
            }

            return false;
        }

        foreach ($group as $row) {
            if ($row->getStatus() !== PaymentApprovalStatus::APPROVED) {
                return false;
            }
        }

        return true;
    }

    private function mustFind(int $id): PaymentRequest
    {
        $request = $this->requests->findById($id);
        if ($request === null) {
            throw PaymentRequestNotFoundException::forId($id);
        }

        return $request;
    }

    private function nextNumber(DateTimeImmutable $date): string
    {
        $prefix = sprintf('PR-%s-', $date->format('Ymd'));
        $seq = $this->requests->countByNumberPrefix($prefix) + 1;

        return $prefix . sprintf('%03d', $seq);
    }

    private function isDeletable(PaymentRequestStatus $status): bool
    {
        return in_array(
            $status,
            [
                PaymentRequestStatus::DRAFT,
                PaymentRequestStatus::PENDING,
                PaymentRequestStatus::REJECTED,
                PaymentRequestStatus::CANCELLED,
            ],
            true,
        );
    }
}