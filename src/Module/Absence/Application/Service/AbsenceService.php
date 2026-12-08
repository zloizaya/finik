<?php

declare(strict_types=1);

namespace App\Module\Absence\Application\Service;

use App\Module\Absence\Domain\Entity\Absence;
use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Absence\Domain\Exception\AbsenceNotFoundException;
use App\Module\Absence\Domain\Exception\AbsenceOverlapException;
use App\Module\Absence\Domain\Exception\AbsenceTypeNotFoundException;
use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Absence\Domain\Service\AbsenceServiceInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function ctype_digit;
use function is_int;
use function is_string;
use function sprintf;
use function strcmp;
use function trim;
use function usort;

final readonly class AbsenceService implements AbsenceServiceInterface
{
    private const ENTITY_TYPE = 'absence';

    public function __construct(
        private AbsenceRepositoryInterface $absences,
        private AbsenceTypeRepositoryInterface $types,
        private EmployeeRepositoryInterface $employees,
        private AuditServiceInterface $audit,
    ) {}

    public function findAll(array $filters = []): array
    {
        return $this->absences->findAll([
            'from' => $this->dateOrNull($filters['from'] ?? null),
            'to' => $this->dateOrNull($filters['to'] ?? null),
            'employeeId' => $filters['employeeId'] ?? null,
            'typeId' => $filters['typeId'] ?? null,
        ]);
    }

    public function findById(int $id): Absence
    {
        return $this->absences->findById($id) ?? throw AbsenceNotFoundException::forId($id);
    }

    public function calendar(string $from, string $to): array
    {
        $fromDate = $this->date($from);
        $toDate = $this->date($to);
        if ($fromDate > $toDate) {
            throw new InvalidArgumentException('Calendar start must not be after end.');
        }

        $absences = $this->absences->findAll(['from' => $fromDate, 'to' => $toDate]);
        $types = $this->typeMap();

        $days = [];
        foreach ($absences as $absence) {
            $absenceId = $absence->getId();
            if ($absenceId === null) {
                continue;
            }

            $type = $types[$absence->getTypeId()] ?? null;
            $cursor = $absence->getStartDate() > $fromDate ? $absence->getStartDate() : $fromDate;
            $last = $absence->getEndDate() < $toDate ? $absence->getEndDate() : $toDate;

            while ($cursor <= $last) {
                $date = $cursor->format('Y-m-d');
                $days[] = [
                    'date' => $date,
                    'employeeId' => $absence->getEmployeeId(),
                    'absenceId' => $absenceId,
                    'typeId' => $absence->getTypeId(),
                    'color' => $type?->getColor() ?? AbsenceType::DEFAULT_COLOR,
                    'isStart' => $date === $absence->getStartDate()->format('Y-m-d'),
                    'isEnd' => $date === $absence->getEndDate()->format('Y-m-d'),
                ];
                $cursor = $cursor->modify('+1 day');
            }
        }

        usort(
            $days,
            static fn(array $a, array $b): int => [$a['date'], $a['employeeId'], $a['absenceId']]
                <=> [$b['date'], $b['employeeId'], $b['absenceId']],
        );

        return [
            'from' => $fromDate->format('Y-m-d'),
            'to' => $toDate->format('Y-m-d'),
            'employees' => $this->employees(),
            'days' => $days,
        ];
    }

    public function employees(): array
    {
        $employees = [];
        foreach ($this->employees->findAll(null, null, null) as $employee) {
            $id = $employee->getId();
            if ($id === null) {
                continue;
            }

            $employees[] = [
                'employeeId' => $id,
                'fullName' => $employee->getFullName(),
                'position' => $employee->getPosition(),
                'status' => $employee->getStatus(),
            ];
        }

        usort(
            $employees,
            static fn(array $a, array $b): int => strcmp((string) $a['fullName'], (string) $b['fullName'])
                ?: ((int) $a['employeeId'] <=> (int) $b['employeeId']),
        );

        return $employees;
    }

    public function create(array $data, ?int $actorId = null): Absence
    {
        $employeeId = $this->positiveInt($data['employeeId'] ?? null, 'employeeId');
        $typeId = $this->positiveInt($data['typeId'] ?? null, 'typeId');
        $this->assertEmployee($employeeId);
        $type = $this->types->findById($typeId) ?? throw AbsenceTypeNotFoundException::forId($typeId);
        if (!$type->isActive()) {
            throw new InvalidArgumentException('Absence type is inactive.');
        }

        $startDate = $this->date($data['startDate'] ?? '');
        $endDate = $this->date($data['endDate'] ?? '');

        $conflict = $this->absences->findOverlapping($employeeId, $startDate, $endDate);
        if ($conflict !== null) {
            throw AbsenceOverlapException::forAbsence($conflict, $this->typeName($conflict));
        }

        $absence = new Absence(
            $employeeId,
            $type->getId() ?? $typeId,
            $startDate,
            $endDate,
            $this->stringOrNull($data['comment'] ?? null),
            $actorId,
        );
        $this->absences->save($absence);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $absence->getId(),
            AuditAction::Create,
            $actorId,
            ['employeeId' => $absence->getEmployeeId(), 'typeId' => $absence->getTypeId()],
        );

        return $absence;
    }

    public function update(int $id, array $data, ?int $actorId = null): Absence
    {
        $absence = $this->findById($id);
        $before = $this->snapshot($absence);

        if (array_key_exists('employeeId', $data)) {
            $employeeId = $this->positiveInt($data['employeeId'], 'employeeId');
            $this->assertEmployee($employeeId);
            $absence->changeEmployee($employeeId);
        }
        if (array_key_exists('typeId', $data)) {
            $typeId = $this->positiveInt($data['typeId'], 'typeId');
            $type = $this->types->findById($typeId) ?? throw AbsenceTypeNotFoundException::forId($typeId);
            if (!$type->isActive()) {
                throw new InvalidArgumentException('Absence type is inactive.');
            }
            $absence->changeType($typeId);
        }

        $startDate = array_key_exists('startDate', $data)
            ? $this->date($data['startDate'])
            : $absence->getStartDate();
        $endDate = array_key_exists('endDate', $data)
            ? $this->date($data['endDate'])
            : $absence->getEndDate();
        if ($startDate != $absence->getStartDate() || $endDate != $absence->getEndDate()) {
            $absence->changeDates($startDate, $endDate);
        }

        if (array_key_exists('comment', $data)) {
            $absence->changeComment($this->stringOrNull($data['comment']));
        }

        $conflict = $this->absences->findOverlapping(
            $absence->getEmployeeId(),
            $absence->getStartDate(),
            $absence->getEndDate(),
            $id,
        );
        if ($conflict !== null) {
            throw AbsenceOverlapException::forAbsence($conflict, $this->typeName($conflict));
        }

        $this->absences->save($absence);
        $changes = $this->audit->diff($before, $this->snapshot($absence));
        if ($changes !== []) {
            $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        return $absence;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $absence = $this->findById($id);
        $absence->markDeleted();
        $this->absences->save($absence);
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    /**
     * @return array<int, AbsenceType>
     */
    private function typeMap(): array
    {
        $map = [];
        foreach ($this->types->findAll() as $type) {
            $id = $type->getId();
            if ($id !== null) {
                $map[$id] = $type;
            }
        }

        return $map;
    }

    private function typeName(Absence $absence): string
    {
        return $this->types->findById($absence->getTypeId())?->getName() ?? 'Отсутствие';
    }

    private function assertEmployee(int $employeeId): void
    {
        if ($this->employees->findById($employeeId) === null) {
            throw new InvalidArgumentException(sprintf('Employee %d not found.', $employeeId));
        }
    }

    private function positiveInt(mixed $value, string $field): int
    {
        if (is_int($value)) {
            $result = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $result = (int) $value;
        } else {
            throw new InvalidArgumentException(sprintf('Field "%s" must be a positive integer.', $field));
        }

        if ($result < 1) {
            throw new InvalidArgumentException(sprintf('Field "%s" must be a positive integer.', $field));
        }

        return $result;
    }

    private function dateOrNull(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->date((string) $value);
    }

    private function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException(sprintf('Date "%s" must match Y-m-d.', $value));
        }

        return $date;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Absence $absence): array
    {
        return [
            'employeeId' => $absence->getEmployeeId(),
            'typeId' => $absence->getTypeId(),
            'startDate' => $absence->getStartDate()->format('Y-m-d'),
            'endDate' => $absence->getEndDate()->format('Y-m-d'),
            'comment' => $absence->getComment(),
        ];
    }
}
