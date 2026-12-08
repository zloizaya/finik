<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Absence\Domain\Entity\Absence;
use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;

use function array_filter;
use function implode;
use function trim;

/**
 * Отсутствие для API. Имя сотрудника резолвится через Payroll-справочник
 * (`GET /absences/employees`), тип — через справочник отсутствий; admin-only
 * `GET /users` не требуется.
 *
 * @implements PresenterInterface<Absence>
 */
final class AbsencePresenter implements PresenterInterface
{
    /** @var array<int, string>|null */
    private ?array $employeeNames = null;

    /** @var array<int, string>|null */
    private ?array $userNames = null;

    /** @var array<int, array{id: int|null, name: string, color: string}>|null */
    private ?array $types = null;

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly EmployeeRepositoryInterface $employees,
        private readonly AbsenceTypeRepositoryInterface $absenceTypes,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof Absence) {
            return [];
        }

        $type = $this->type($value->getTypeId());

        return [
            'id' => $value->getId(),
            'employeeId' => $value->getEmployeeId(),
            'employeeName' => $this->employeeName($value->getEmployeeId()),
            'typeId' => $value->getTypeId(),
            'typeName' => $type['name'] ?? null,
            'color' => $type['color'] ?? AbsenceType::DEFAULT_COLOR,
            'startDate' => $value->getStartDate()->format('Y-m-d'),
            'endDate' => $value->getEndDate()->format('Y-m-d'),
            'comment' => $value->getComment(),
            'createdByUserId' => $value->getCreatedByUserId(),
            'createdByName' => $this->userName($value->getCreatedByUserId()),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $value->getDeletedAt()?->format(DATE_ATOM),
        ];
    }

    private function employeeName(int $employeeId): ?string
    {
        $names = $this->employeeNames ?? $this->loadEmployeeNames();

        return $names[$employeeId] ?? null;
    }

    private function userName(?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $names = $this->userNames ?? $this->loadUserNames();

        return $names[$userId] ?? null;
    }

    /**
     * @return array{id: int|null, name: string, color: string}|null
     */
    private function type(int $typeId): ?array
    {
        $types = $this->types ?? $this->loadTypes();

        return $types[$typeId] ?? null;
    }

    /**
     * @return array<int, array{id: int|null, name: string, color: string}>
     */
    private function loadTypes(): array
    {
        $types = [];
        foreach ($this->absenceTypes->findAll() as $type) {
            $id = $type->getId();
            if ($id !== null) {
                $types[$id] = [
                    'id' => $id,
                    'name' => $type->getName(),
                    'color' => $type->getColor(),
                ];
            }
        }

        $this->types = $types;

        return $types;
    }

    /**
     * @return array<int, string>
     */
    private function loadEmployeeNames(): array
    {
        $names = [];
        foreach ($this->employees->findAll(null, null, null) as $employee) {
            $id = $employee->getId();
            if ($id !== null) {
                $names[$id] = $employee->getFullName();
            }
        }

        $this->employeeNames = $names;

        return $names;
    }

    /**
     * @return array<int, string>
     */
    private function loadUserNames(): array
    {
        $names = [];
        foreach ($this->users->findAll() as $user) {
            $id = $user->getId();
            if ($id !== null) {
                $names[$id] = self::formatName($user);
            }
        }

        $this->userNames = $names;

        return $names;
    }

    private static function formatName(User $user): string
    {
        $parts = array_filter(
            [$user->getLastName(), $user->getFirstName(), $user->getMiddleName()],
            static fn(?string $part): bool => $part !== null && trim($part) !== '',
        );
        $name = trim(implode(' ', $parts));

        return $name !== '' ? $name : $user->getEmail();
    }
}
