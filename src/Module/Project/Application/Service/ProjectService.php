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

namespace App\Module\Project\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Budget\Domain\Entity\Budget;
use App\Module\Budget\Domain\Repository\BudgetRepositoryInterface;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Project\Domain\Entity\Project;
use App\Module\Project\Domain\Entity\ProjectMember;
use App\Module\Project\Domain\Enum\ProjectMemberRole;
use App\Module\Project\Domain\Enum\ProjectStatus;
use App\Module\Project\Domain\Exception\ProjectAlreadyExistsException;
use App\Module\Project\Domain\Exception\ProjectMemberAlreadyExistsException;
use App\Module\Project\Domain\Exception\ProjectMemberNotFoundException;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Project\Domain\Service\ProjectAccessServiceInterface;
use App\Module\Project\Domain\Service\ProjectServiceInterface;
use App\Module\Project\Domain\ValueObject\ProjectPlanVsFact;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use ValueError;

final class ProjectService implements ProjectServiceInterface, ProjectAccessServiceInterface
{
    private const ENTITY_TYPE = 'project';

    private const ENTITY_TYPE_MEMBER = 'project_member';

    public function __construct(
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly ProjectMemberRepositoryInterface $memberRepository,
        private readonly BudgetRepositoryInterface $budgetRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly AuditServiceInterface $auditService,
        private readonly CategoryRepositoryInterface $categoryRepository,
    ) {
    }

    public function create(
        string $name,
        ?string $code,
        string $status,
        ?DateTimeImmutable $startsAt,
        ?DateTimeImmutable $endsAt,
        ?int $budgetAmount,
        string $currency,
        ?int $customerId,
        ?int $responsibleUserId,
        ?string $description,
        int $creatorUserId,
    ): Project {
        $name = trim($name);

        if ($this->projectRepository->findByName($name) !== null) {
            throw ProjectAlreadyExistsException::forName($name);
        }

        if ($code !== null && trim($code) !== '') {
            $code = trim($code);
            if ($this->projectRepository->findByCode($code) !== null) {
                throw ProjectAlreadyExistsException::forCode($code);
            }
        } else {
            $code = null;
        }

        $project = new Project(
            name: $name,
            code: $code,
            status: $this->normalizeStatus($status)->value,
            startsAt: $startsAt,
            endsAt: $endsAt,
            budgetAmount: $budgetAmount,
            currency: strtoupper($currency),
            customerId: $customerId,
            responsibleUserId: $responsibleUserId,
            description: $description,
        );

        if ($customerId !== null) {
            $this->getCounterparty($customerId);
        }
        if ($responsibleUserId !== null) {
            $this->getUser($responsibleUserId);
        }

        $this->projectRepository->save($project);
        $this->auditService->log(self::ENTITY_TYPE, (string) $project->getId(), AuditAction::Create);

        // Автор становится участником проекта с ролью руководителя —
        // иначе manager-автор не увидел бы свой проект в списке.
        $this->addMember((int) $project->getId(), $creatorUserId, ProjectMemberRole::MANAGER->value);

        return $project;
    }

    public function findById(int $id): ?Project
    {
        return $this->projectRepository->findById($id);
    }

    public function findByIds(array $ids, ?array $allowedIds = null): array
    {
        if ($allowedIds === []) {
            return [];
        }

        $projects = $this->projectRepository->findByIds($ids);

        if ($allowedIds === null) {
            return $projects;
        }

        return array_values(array_filter(
            $projects,
            static fn (Project $project): bool => in_array($project->getId(), $allowedIds, true),
        ));
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?array $allowedIds = null,
        ?string $search = null,
    ): PaginatedResult {
        return $this->projectRepository->findPage($params, $status, $allowedIds, $search);
    }

    public function update(int $id, array $changes): Project
    {
        $project = $this->getProject($id);
        $before = $this->snapshot($project);

        if (array_key_exists('name', $changes)) {
            $name = trim((string) $changes['name']);
            $existing = $this->projectRepository->findByName($name);
            if ($existing !== null && $existing->getId() !== $project->getId()) {
                throw ProjectAlreadyExistsException::forName($name);
            }
            $project->changeName($name);
        }

        if (array_key_exists('code', $changes)) {
            $code = $changes['code'] === null || trim((string) $changes['code']) === ''
                ? null
                : trim((string) $changes['code']);
            if ($code !== null) {
                $existing = $this->projectRepository->findByCode($code);
                if ($existing !== null && $existing->getId() !== $project->getId()) {
                    throw ProjectAlreadyExistsException::forCode($code);
                }
            }
            $project->changeCode($code);
        }

        if (array_key_exists('status', $changes)) {
            $project->setStatus($this->normalizeStatus((string) $changes['status']));
        }

        if (array_key_exists('startsAt', $changes) || array_key_exists('endsAt', $changes)) {
            $project->changePeriod(
                array_key_exists('startsAt', $changes) ? $this->toDateTime($changes['startsAt']) : $project->getStartsAt(),
                array_key_exists('endsAt', $changes) ? $this->toDateTime($changes['endsAt']) : $project->getEndsAt(),
            );
        }

        if (array_key_exists('budgetAmount', $changes)) {
            $project->changeBudgetAmount($changes['budgetAmount'] === null ? null : (int) $changes['budgetAmount']);
        }

        if (array_key_exists('currency', $changes)) {
            $project->changeCurrency((string) $changes['currency']);
        }

        if (array_key_exists('customerId', $changes)) {
            if ($changes['customerId'] !== null) {
                $this->getCounterparty((int) $changes['customerId']);
            }
            $project->changeCustomer($changes['customerId'] === null ? null : (int) $changes['customerId']);
        }

        if (array_key_exists('responsibleUserId', $changes)) {
            if ($changes['responsibleUserId'] !== null) {
                $this->getUser((int) $changes['responsibleUserId']);
            }
            $project->changeResponsible(
                $changes['responsibleUserId'] === null ? null : (int) $changes['responsibleUserId'],
            );
        }

        if (array_key_exists('description', $changes)) {
            $project->changeDescription($changes['description'] === null ? null : (string) $changes['description']);
        }

        $this->projectRepository->save($project);
        $this->auditUpdateWithDiff($project, $before);

        return $project;
    }

    public function delete(int $id): void
    {
        $project = $this->getProject($id);
        $this->projectRepository->delete($project);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function restore(int $id): void
    {
        $project = $this->projectRepository->findWithDeleted($id);

        if ($project === null) {
            throw ProjectNotFoundException::forId($id);
        }

        $project->restore();
        $this->projectRepository->save($project);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
    }

    public function members(int $projectId): array
    {
        $this->getProject($projectId);

        return $this->memberRepository->findByProject($projectId);
    }

    public function addMember(int $projectId, int $userId, string $role): ProjectMember
    {
        $this->getProject($projectId);
        $this->getUser($userId);

        if (!in_array($role, ProjectMemberRole::values(), true)) {
            throw new \InvalidArgumentException("Unknown project member role \"{$role}\".");
        }

        if ($this->memberRepository->findByProjectAndUser($projectId, $userId) !== null) {
            throw ProjectMemberAlreadyExistsException::forUser($userId);
        }

        $member = new ProjectMember($projectId, $userId, $role);
        $this->memberRepository->save($member);

        $this->auditService->log(
            self::ENTITY_TYPE_MEMBER,
            (string) $member->getId(),
            AuditAction::Create,
        );

        return $member;
    }

    public function removeMember(int $projectId, int $userId): void
    {
        $this->getProject($projectId);

        $member = $this->memberRepository->findByProjectAndUser($projectId, $userId);

        if ($member === null) {
            throw ProjectMemberNotFoundException::forUser($userId);
        }

        $this->memberRepository->delete($member);
        $this->auditService->log(
            self::ENTITY_TYPE_MEMBER,
            (string) $member->getId(),
            AuditAction::Delete,
        );
    }

    public function planVsFact(int $projectId, DateTimeImmutable $from, DateTimeImmutable $to): ProjectPlanVsFact
    {
        $project = $this->getProject($projectId);

        if ($from > $to) {
            throw new \InvalidArgumentException('From must be less than or equal to to.');
        }

        // Бюджеты проекта, пересекающие период (пропорции считает калькулятор).
        $budgets = [];
        foreach ($this->budgetRepository->findByProject($projectId) as $budget) {
            if ($budget->getPeriodStart() > $to || $budget->getPeriodEnd() < $from) {
                continue;
            }
            $budgets[] = $this->budgetRow($budget);
        }

        /** @var list<array{type: string, categoryId: int|null, categoryName: string|null, total: int}> $factRows */
        $factRows = [];
        foreach ($this->transactionRepository->aggregatePeriodTotals($from, $to, $projectId) as $row) {
            $key = $row->type . '|' . ($row->categoryId ?? -1);
            if (!isset($factRows[$key])) {
                $factRows[$key] = [
                    'type' => $row->type,
                    'categoryId' => $row->categoryId,
                    'categoryName' => $row->categoryName,
                    'total' => 0,
                ];
            }
            $factRows[$key]['total'] += $row->total;
        }
        $factRows = array_values($factRows);

        /** @var list<array{id: int, date: string, amount: int, categoryId: int|null, categoryName: string|null, description: string|null}> $expenses */
        $expenses = [];
        foreach ($this->transactionRepository->findExpensesByProject($projectId, $from, $to) as $transaction) {
            $categoryId = $transaction->getCategoryId();
            $category = $categoryId === null ? null : $this->categoryRepository->findById($categoryId);

            $expenses[] = [
                'id' => (int) $transaction->getId(),
                'date' => $transaction->getDate()->format('Y-m-d'),
                'amount' => $transaction->getAmount(),
                'categoryId' => $categoryId,
                'categoryName' => $category?->getName(),
                'description' => $transaction->getDescription(),
            ];
        }

        return ProjectPlanVsFactCalculator::calculate(
            from: $from,
            to: $to,
            project: [
                'budgetAmount' => $project->getBudgetAmount(),
                'startsAt' => $project->getStartsAt(),
                'endsAt' => $project->getEndsAt(),
            ],
            budgets: $budgets,
            factRows: $factRows,
            expenses: $expenses,
        );
    }

    public function memberProjectIds(string $userId): array
    {
        if (!ctype_digit($userId)) {
            return [];
        }

        return $this->memberRepository->findProjectIdsByUser((int) $userId);
    }

    public function managerProjectIds(string $userId): array
    {
        if (!ctype_digit($userId)) {
            return [];
        }

        return $this->memberRepository->findManagerProjectIdsByUser((int) $userId);
    }

    /**
     * @return array{limit: int, periodStart: DateTimeImmutable, periodEnd: DateTimeImmutable, categoryId: int|null, categoryName: string|null}
     */
    private function budgetRow(Budget $budget): array
    {
        $categoryId = $budget->getCategoryId();
        $category = $categoryId === null ? null : $this->categoryRepository->findById($categoryId);

        return [
            'limit' => $budget->getLimit(),
            'periodStart' => $budget->getPeriodStart(),
            'periodEnd' => $budget->getPeriodEnd(),
            'categoryId' => $categoryId,
            'categoryName' => $category?->getName(),
        ];
    }

    private function normalizeStatus(string $status): ProjectStatus
    {
        try {
            return ProjectStatus::from($status);
        } catch (ValueError) {
            throw new \InvalidArgumentException("Unknown project status \"{$status}\".");
        }
    }

    private function toDateTime(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        return new DateTimeImmutable((string) $value);
    }

    private function getProject(int $id): Project
    {
        $project = $this->projectRepository->findById($id);

        if ($project === null) {
            throw ProjectNotFoundException::forId($id);
        }

        return $project;
    }

    private function getUser(int $userId): void
    {
        if ($this->userRepository->findById($userId) === null) {
            throw UserNotFoundException::forId($userId);
        }
    }

    private function getCounterparty(int $counterpartyId): void
    {
        if ($this->counterpartyRepository->findById($counterpartyId) === null) {
            throw CounterpartyNotFoundException::forId($counterpartyId);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Project $project): array
    {
        return [
            'name' => $project->getName(),
            'code' => $project->getCode(),
            'status' => $project->getStatusValue(),
            'startsAt' => $project->getStartsAt()?->format('Y-m-d'),
            'endsAt' => $project->getEndsAt()?->format('Y-m-d'),
            'budgetAmount' => $project->getBudgetAmount(),
            'currency' => $project->getCurrency(),
            'customerId' => $project->getCustomerId(),
            'responsibleUserId' => $project->getResponsibleUserId(),
            'description' => $project->getDescription(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(Project $project, array $before): void
    {
        $changes = $this->auditService->diff($before, $this->snapshot($project));

        if ($changes === []) {
            return;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $project->getId(),
            AuditAction::Update,
            null,
            $changes,
        );
    }
}
