<?php

declare(strict_types=1);

namespace App\Module\Approval\Domain\Repository;

use App\Module\Approval\Domain\Entity\ApprovalRule;

interface ApprovalRuleRepositoryInterface
{
    public function findById(int $id): ?ApprovalRule;

    public function findAll(): array;

    public function findActiveRulesFor(string $entityType, int $amount): array;

    public function save(ApprovalRule $r): void;

    public function delete(ApprovalRule $r): void;
}
