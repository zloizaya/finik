<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Service;

use App\Module\Tax\Domain\Entity\TaxCalendarRule;
use App\Module\Tax\Domain\Entity\TaxObligation;
use DateTimeImmutable;

interface TaxCalendarServiceInterface
{
    /** @return array<string, mixed> */
    /** @return array{created: int, skipped: int, year: int, reason: ?string} */
    public function generateForYear(int $year, ?int $profileId = null): array;
    /** @param array<string, mixed> $filters */
    public function list(int $year, array $filters = []): array;
    /** @return list<TaxObligation> */
    public function upcoming(int $days = 30, ?DateTimeImmutable $asOf = null): array;
    public function findById(int $id): TaxObligation;
    public function create(array $data, ?int $actorId = null): TaxObligation;
    public function update(int $id, array $data, ?int $actorId = null): TaxObligation;
    public function delete(int $id, ?int $actorId = null): void;
    public function markPaid(int $id, ?int $transactionId = null, ?string $paidAt = null, ?int $actorId = null): TaxObligation;
    public function cancel(int $id, ?int $actorId = null): TaxObligation;
    public function overdueDetection(?DateTimeImmutable $asOf = null): int;
    /** @return list<TaxCalendarRule> */
    public function rules(): array;
    public function updateRule(int $id, array $data): TaxCalendarRule;
}
