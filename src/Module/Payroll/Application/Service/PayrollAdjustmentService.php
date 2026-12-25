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

namespace App\Module\Payroll\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\PayrollAdjustment;
use App\Module\Payroll\Domain\Enum\PayrollAdjustmentKind;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollAdjustmentNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollAdjustmentRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollAdjustmentServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function in_array;
use function is_bool;
use function is_int;
use function is_string;

final readonly class PayrollAdjustmentService implements PayrollAdjustmentServiceInterface
{
    private const ENTITY_TYPE = 'payroll_adjustment';

    public function __construct(
        private PayrollAdjustmentRepositoryInterface $adjustments,
        private EmployeeRepositoryInterface $employees,
        private AuditServiceInterface $audit,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $kind = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->adjustments->findPage($params, $employeeId, $kind, $from, $to);
    }

    public function findById(int $id): PayrollAdjustment
    {
        return $this->adjustments->findById($id) ?? throw PayrollAdjustmentNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): PayrollAdjustment
    {
        $employeeId = self::requiredPositiveInt($data, 'employeeId');
        $this->assertEmployee($employeeId);
        $period = self::parseDate($data['period'] ?? null, 'period');
        $kind = self::parseKind($data['kind'] ?? null);
        $amount = self::requiredPositiveInt($data, 'amount');
        $taxable = array_key_exists('taxable', $data) && $data['taxable'] !== null ? self::boolValue($data['taxable'], 'taxable') : true;
        $contributionBase = array_key_exists('contributionBase', $data) && $data['contributionBase'] !== null
            ? self::boolValue($data['contributionBase'], 'contributionBase')
            : true;
        $comment = self::optionalString($data['comment'] ?? null, 'comment');

        $adjustment = new PayrollAdjustment(
            $employeeId,
            $period,
            $kind,
            $amount,
            $taxable,
            $contributionBase,
            $comment,
            $actorId,
        );
        $this->adjustments->save($adjustment);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $adjustment->getId(),
            AuditAction::Create,
            $actorId,
            $this->snapshot($adjustment),
        );

        return $adjustment;
    }

    public function update(int $id, array $data): PayrollAdjustment
    {
        $adjustment = $this->findById($id);
        $changes = false;

        if (array_key_exists('employeeId', $data)) {
            $employeeId = self::requiredPositiveInt($data, 'employeeId');
            $this->assertEmployee($employeeId);
            $adjustment->changeEmployee($employeeId);
            $changes = true;
        }
        if (array_key_exists('period', $data)) {
            $adjustment->changePeriod(self::parseDate($data['period'], 'period'));
            $changes = true;
        }
        if (array_key_exists('kind', $data)) {
            $adjustment->changeKind(self::parseKind($data['kind']));
            $changes = true;
        }
        if (array_key_exists('amount', $data)) {
            $adjustment->changeAmount(self::positiveInt($data['amount'], 'amount'));
            $changes = true;
        }
        $taxable = $adjustment->isTaxable();
        $contributionBase = $adjustment->isContributionBase();
        $flagsChanged = false;
        if (array_key_exists('taxable', $data) && $data['taxable'] !== null) {
            $taxable = self::boolValue($data['taxable'], 'taxable');
            $flagsChanged = true;
        }
        if (array_key_exists('contributionBase', $data) && $data['contributionBase'] !== null) {
            $contributionBase = self::boolValue($data['contributionBase'], 'contributionBase');
            $flagsChanged = true;
        }
        if ($flagsChanged) {
            $adjustment->changeFlags($taxable, $contributionBase);
            $changes = true;
        }
        if (array_key_exists('comment', $data)) {
            $adjustment->changeComment(self::optionalString($data['comment'], 'comment'));
            $changes = true;
        }

        if (!$changes) {
            throw new InvalidArgumentException('No fields to update.');
        }

        $this->adjustments->save($adjustment);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            $this->snapshot($adjustment),
        );

        return $adjustment;
    }

    public function delete(int $id): void
    {
        $adjustment = $this->findById($id);
        $snapshot = $this->snapshot($adjustment);
        $this->adjustments->delete($adjustment);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Delete,
            null,
            $snapshot,
        );
    }

    private function assertEmployee(int $employeeId): void
    {
        if ($this->employees->findById($employeeId) === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(PayrollAdjustment $adjustment): array
    {
        return [
            'employeeId' => $adjustment->getEmployeeId(),
            'period' => $adjustment->getPeriod()->format('Y-m-d'),
            'kind' => $adjustment->getKind(),
            'amount' => $adjustment->getAmount(),
            'taxable' => $adjustment->isTaxable(),
            'contributionBase' => $adjustment->isContributionBase(),
            'comment' => $adjustment->getComment(),
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function requiredPositiveInt(array $data, string $field): int
    {
        if (!array_key_exists($field, $data)) {
            throw new InvalidArgumentException($field . ' is required.');
        }

        return self::positiveInt($data[$field], $field);
    }

    private static function positiveInt(mixed $value, string $field): int
    {
        if (!is_int($value) || $value < 1) {
            throw new InvalidArgumentException($field . ' must be a positive integer.');
        }

        return $value;
    }

    private static function boolValue(mixed $value, string $field): bool
    {
        if (!is_bool($value)) {
            throw new InvalidArgumentException($field . ' must be a boolean.');
        }

        return $value;
    }

    private static function parseKind(mixed $value): string
    {
        if (!is_string($value) || !in_array($value, PayrollAdjustmentKind::values(), true)) {
            throw new InvalidArgumentException('kind must be bonus, deduction or other.');
        }

        return $value;
    }

    private static function parseDate(mixed $value, string $field): DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }

        return $date;
    }

    private static function optionalString(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException($field . ' must be a string or null.');
        }

        return $value;
    }
}
