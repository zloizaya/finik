<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Employee\Domain\Entity\StaffPosition;
use App\Module\Employee\Domain\Entity\StaffUnit;
use App\Module\Employee\Domain\Enum\StaffPositionStatus;
use App\Module\Employee\Domain\Exception\StaffPositionConflictException;
use App\Module\Employee\Domain\Exception\StaffPositionInUseException;
use App\Module\Employee\Domain\Exception\StaffPositionNotFoundException;
use App\Module\Employee\Domain\Exception\StaffUnitConflictException;
use App\Module\Employee\Domain\Exception\StaffUnitNotFoundException;
use App\Module\Employee\Domain\Repository\StaffPositionRepositoryInterface;
use App\Module\Employee\Domain\Repository\StaffUnitRepositoryInterface;
use App\Module\Employee\Domain\Service\StaffingServiceInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function is_array;
use function is_int;
use function is_string;
use function str_contains;
use function trim;

final readonly class StaffingService implements StaffingServiceInterface
{
    public function __construct(
        private StaffPositionRepositoryInterface $positions,
        private StaffUnitRepositoryInterface $units,
        private EmployeeRepositoryInterface $employees,
        private ?DepartmentRepositoryInterface $departments,
        private AuditServiceInterface $audit,
    ) {
    }

    public function findPositions(bool $activeOnly = false, ?int $departmentId = null): array
    {
        return array_map(fn (StaffPosition $p): array => $this->presentPosition($p), $this->positions->findAll($activeOnly, $departmentId));
    }

    public function findPosition(int $id): array
    {
        return $this->presentPosition($this->position($id));
    }

    public function createPosition(array $data, ?int $actorId = null): array
    {
        $code = $this->requiredString($data, 'code', 64);
        if ($this->positions->findByCode($code) !== null) {
            throw StaffPositionConflictException::duplicateCode($code);
        }
        $position = new StaffPosition(
            $this->requiredString($data, 'name', 255),
            $code,
            $this->optionalInt($data, 'departmentId'),
            $this->int($data, 'salaryMinKopecks', 0),
            $this->int($data, 'salaryMaxKopecks', 0),
            $this->stringOr($data, 'rate', '1.00'),
            $this->stringOr($data, 'status', StaffPositionStatus::ACTIVE->value),
            $this->int($data, 'sortOrder', 0),
        );
        $this->assertDepartment($position->getDepartmentId());
        $this->savePosition($position, $code);
        $this->audit->log('staff-position', (string) $position->getId(), AuditAction::Create, $actorId, $this->presentPosition($position));

        return $this->presentPosition($position);
    }

    public function updatePosition(int $id, array $data, ?int $actorId = null): array
    {
        $position = $this->position($id);
        $changes = [];
        foreach (['name', 'rate', 'status'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $field === 'name' ? $this->requiredString($data, 'name', 255) : ($field === 'rate' ? StaffPosition::normalizeRate($data['rate']) : StaffPositionStatus::from((string) $data['status'])->value);
            }
        }
        if (array_key_exists('code', $data)) {
            $code = $this->requiredString($data, 'code', 64);
            $other = $this->positions->findByCode($code);
            if ($other !== null && $other->getId() !== $position->getId()) {
                throw StaffPositionConflictException::duplicateCode($code);
            }
            $changes['code'] = $code;
        }
        foreach (['salaryMinKopecks', 'salaryMaxKopecks', 'sortOrder'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $this->int($data, $field, 0);
            }
        }
        if (array_key_exists('departmentId', $data)) {
            $changes['departmentId'] = $this->optionalInt($data, 'departmentId');
            $this->assertDepartment($changes['departmentId']);
        }
        if ($changes === []) {
            throw new InvalidArgumentException('No fields to update.');
        }
        $position->update($changes);
        $this->savePosition($position, $position->getCode());
        $this->audit->log('staff-position', (string) $position->getId(), AuditAction::Update, $actorId, $this->presentPosition($position));

        return $this->presentPosition($position);
    }

    public function deletePosition(int $id, ?int $actorId = null): void
    {
        $position = $this->position($id);
        $usage = $this->units->countByPosition($id);
        if ($usage > 0) {
            throw new StaffPositionInUseException($usage);
        }
        $this->positions->delete($position);
        $this->audit->log('staff-position', (string) $id, AuditAction::Delete, $actorId);
    }

    public function findUnits(?int $positionId = null, ?int $employeeId = null, bool $activeOnly = false): array
    {
        return array_map(fn (StaffUnit $u): array => $this->presentUnit($u), $this->units->findAll($positionId, $employeeId, $activeOnly));
    }

    public function findUnit(int $id): array
    {
        return $this->presentUnit($this->unit($id));
    }

    public function createUnit(array $data, ?int $actorId = null): array
    {
        $position = $this->position($this->requiredInt($data, 'positionId'));
        $employeeId = $this->optionalInt($data, 'employeeId');
        if ($employeeId !== null) {
            $this->assertEmployee($employeeId);
            if ($this->units->findActiveByEmployee($employeeId) !== null) {
                throw StaffUnitConflictException::employeeAlreadyAssigned($employeeId);
            }
        }
        $unit = new StaffUnit(
            (int) $position->getId(),
            $this->stringOr($data, 'rate', $position->getRate()),
            $this->int($data, 'salaryKopecks', $position->getSalaryMinKopecks()),
            $this->requiredDate($data, 'startDate'),
            $employeeId,
            $this->optionalDate($data, 'endDate'),
        );
        $this->saveUnit($unit, $employeeId);
        $this->audit->log('staff-unit', (string) $unit->getId(), AuditAction::Create, $actorId, $this->presentUnit($unit));

        return $this->presentUnit($unit);
    }

    public function updateUnit(int $id, array $data, ?int $actorId = null): array
    {
        $unit = $this->unit($id);
        $changes = [];
        foreach (['rate', 'salaryKopecks', 'positionId'] as $field) {
            if (array_key_exists($field, $data)) {
                if ($field === 'rate') {
                    $changes[$field] = StaffPosition::normalizeRate($data[$field]);
                } elseif ($field === 'positionId') {
                    $changes[$field] = $this->requiredInt($data, 'positionId');
                    $this->position($changes[$field]);
                } else {
                    $changes[$field] = $this->int($data, $field, 0);
                }
            }
        }
        foreach (['startDate', 'endDate'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $field === 'startDate' ? $this->requiredDate($data, $field) : $this->optionalDate($data, $field);
            }
        }
        $newEmployeeId = $unit->getEmployeeId();
        if (array_key_exists('employeeId', $data)) {
            $newEmployeeId = $this->optionalInt($data, 'employeeId');
            $changes['employeeId'] = $newEmployeeId;
            if ($newEmployeeId !== null) {
                $this->assertEmployee($newEmployeeId);
                $conflict = $this->units->findActiveByEmployee($newEmployeeId, $id);
                if ($conflict !== null && $unit->getEndDate() === null) {
                    throw StaffUnitConflictException::employeeAlreadyAssigned($newEmployeeId);
                }
            }
        }
        if ($changes === []) {
            throw new InvalidArgumentException('No fields to update.');
        }
        $unit->update($changes);
        $this->saveUnit($unit, $newEmployeeId);
        $this->audit->log('staff-unit', (string) $unit->getId(), AuditAction::Update, $actorId, $this->presentUnit($unit));

        return $this->presentUnit($unit);
    }

    public function deleteUnit(int $id, ?int $actorId = null): void
    {
        $unit = $this->unit($id);
        $this->units->delete($unit);
        $this->audit->log('staff-unit', (string) $id, AuditAction::Delete, $actorId);
    }

    public function releaseUnit(int $id, ?string $endDate, ?int $actorId = null): array
    {
        $unit = $this->unit($id);
        $date = $endDate === null || $endDate === '' ? new DateTimeImmutable('today') : $this->parseDate($endDate, 'endDate');
        $unit->release($date);
        $this->units->save($unit);
        $this->audit->log('staff-unit', (string) $id, AuditAction::Update, $actorId, ['endDate' => $unit->getEndDate()?->format('Y-m-d')]);

        return $this->presentUnit($unit);
    }

    public function coverage(?int $departmentId = null): array
    {
        $positions = $this->positions->findAll(true, $departmentId);
        $allUnits = $this->units->findAll(null, null, true);
        $byPosition = [];
        foreach ($allUnits as $unit) {
            if ($unit->isActiveOn(new DateTimeImmutable('today'))) {
                $byPosition[$unit->getPositionId()][] = $unit;
            }
        }
        $rows = [];
        $totals = ['units' => 0, 'occupied' => 0, 'vacant' => 0, 'occupiedRateH' => 0, 'vacantRateH' => 0];
        foreach ($positions as $position) {
            $units = $byPosition[$position->getId()] ?? [];
            $occupied = 0;
            $occH = 0;
            $vacH = 0;
            foreach ($units as $unit) {
                $rateH = StaffPosition::rateToHundredths($unit->getRate());
                if ($unit->getEmployeeId() !== null) {
                    $occupied++;
                    $occH += $rateH;
                } else {
                    $vacH += $rateH;
                }
            }
            $vacant = count($units) - $occupied;
            $rows[] = [
                'positionId' => $position->getId(),
                'name' => $position->getName(),
                'code' => $position->getCode(),
                'departmentId' => $position->getDepartmentId(),
                'departmentName' => $this->departmentName($position->getDepartmentId()),
                'units' => count($units),
                'occupied' => $occupied,
                'vacant' => $vacant,
                'occupiedRate' => StaffPosition::formatHundredths($occH),
                'vacantRate' => StaffPosition::formatHundredths($vacH),
            ];
            $totals['units'] += count($units);
            $totals['occupied'] += $occupied;
            $totals['vacant'] += $vacant;
            $totals['occupiedRateH'] += $occH;
            $totals['vacantRateH'] += $vacH;
        }

        return [
            'asOf' => (new DateTimeImmutable('today'))->format('Y-m-d'),
            'departmentId' => $departmentId,
            'positions' => $rows,
            'totals' => [
                'units' => $totals['units'],
                'occupied' => $totals['occupied'],
                'vacant' => $totals['vacant'],
                'occupiedRate' => StaffPosition::formatHundredths($totals['occupiedRateH']),
                'vacantRate' => StaffPosition::formatHundredths($totals['vacantRateH']),
            ],
        ];
    }

    private function savePosition(StaffPosition $position, string $code): void
    {
        try {
            $this->positions->save($position);
        } catch (ConstrainException $e) {
            if (str_contains($e->getMessage(), 'staff_positions')) {
                throw StaffPositionConflictException::duplicateCode($code);
            }
            throw $e;
        }
    }

    private function saveUnit(StaffUnit $unit, ?int $employeeId): void
    {
        try {
            $this->units->save($unit);
        } catch (ConstrainException $e) {
            if ($employeeId !== null && str_contains($e->getMessage(), 'staff_units_active_employee')) {
                throw StaffUnitConflictException::employeeAlreadyAssigned($employeeId);
            }
            throw $e;
        }
    }

    private function presentPosition(StaffPosition $p): array
    {
        return [
            'id' => $p->getId(),
            'name' => $p->getName(),
            'code' => $p->getCode(),
            'departmentId' => $p->getDepartmentId(),
            'departmentName' => $this->departmentName($p->getDepartmentId()),
            'salaryMinKopecks' => $p->getSalaryMinKopecks(),
            'salaryMaxKopecks' => $p->getSalaryMaxKopecks(),
            'rate' => $p->getRate(),
            'status' => $p->getStatus()->value,
            'statusLabel' => $p->getStatus()->label(),
            'sortOrder' => $p->getSortOrder(),
            'createdAt' => $p->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $p->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    private function presentUnit(StaffUnit $u): array
    {
        $position = $this->positions->findById($u->getPositionId());
        $employee = $u->getEmployeeId() === null ? null : $this->employees->findById($u->getEmployeeId());

        return [
            'id' => $u->getId(),
            'positionId' => $u->getPositionId(),
            'positionName' => $position?->getName(),
            'departmentId' => $position?->getDepartmentId(),
            'employeeId' => $u->getEmployeeId(),
            'employeeName' => $employee?->getFullName(),
            'rate' => $u->getRate(),
            'salaryKopecks' => $u->getSalaryKopecks(),
            'startDate' => $u->getStartDate()->format('Y-m-d'),
            'endDate' => $u->getEndDate()?->format('Y-m-d'),
            'isActive' => $u->isActiveOn(new DateTimeImmutable('today')),
            'createdAt' => $u->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $u->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    private function position(int $id): StaffPosition
    {
        return $this->positions->findById($id) ?? throw StaffPositionNotFoundException::forId($id);
    }

    private function unit(int $id): StaffUnit
    {
        return $this->units->findById($id) ?? throw StaffUnitNotFoundException::forId($id);
    }

    private function assertEmployee(int $id): void
    {
        if ($this->employees->findById($id) === null) {
            throw EmployeeNotFoundException::forId($id);
        }
    }

    private function assertDepartment(?int $id): void
    {
        if ($id !== null && $this->departments !== null && $this->departments->findById($id) === null) {
            throw new InvalidArgumentException('Department not found.');
        }
    }

    private function departmentName(?int $id): ?string
    {
        return $id === null ? null : $this->departments?->findById($id)?->getName();
    }

    private function requiredString(array $data, string $field, int $max): string
    {
        $v = $data[$field] ?? null;
        if (!is_string($v) || trim($v) === '' || mb_strlen(trim($v)) > $max) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return trim($v);
    }

    private function stringOr(array $data, string $field, string $default): string
    {
        if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
            return $default;
        }
        if (!is_string($data[$field])) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return (string) $data[$field];
    }

    private function int(array $data, string $field, int $default): int
    {
        if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
            return $default;
        }
        if (!is_numeric($data[$field]) || (int) $data[$field] < 0) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return (int) $data[$field];
    }

    private function requiredInt(array $data, string $field): int
    {
        $v = $data[$field] ?? null;
        if (!is_numeric($v) || (int) $v < 1) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return (int) $v;
    }

    private function optionalInt(array $data, string $field): ?int
    {
        if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
            return null;
        }
        if (!is_numeric($data[$field]) || (int) $data[$field] < 1) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return (int) $data[$field];
    }

    private function requiredDate(array $data, string $field): DateTimeImmutable
    {
        $v = $data[$field] ?? null;
        if (!is_string($v)) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return $this->parseDate($v, $field);
    }

    private function optionalDate(array $data, string $field): ?DateTimeImmutable
    {
        if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
            return null;
        }
        if (!is_string($data[$field])) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return $this->parseDate($data[$field], $field);
    }

    private function parseDate(string $value, string $field): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return $date;
    }
}
