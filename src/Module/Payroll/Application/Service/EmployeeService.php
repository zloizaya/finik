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
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Enum\EmployeeStatus;
use App\Module\Payroll\Domain\Exception\EmployeeHasPaymentsException;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\EmployeeTerminatedException;
use App\Module\Payroll\Domain\Exception\EmployeeUserAlreadyMappedException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Service\EmployeeServiceInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;

use function array_key_exists;
use function is_string;
use function str_contains;

final class EmployeeService implements EmployeeServiceInterface
{
    private const ENTITY_TYPE = 'employee';

    public function __construct(
        private readonly EmployeeRepositoryInterface $employeeRepository,
        private readonly PayrollPaymentRepositoryInterface $paymentRepository,
        private readonly SettingsServiceInterface $settingsService,
        private readonly AuditServiceInterface $auditService,
        private readonly LegalEntityRepositoryInterface $legalEntityRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly ?DepartmentRepositoryInterface $departmentRepository = null,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?string $search = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        ?string $sort = null,
        string $order = 'asc',
    ): PaginatedResult {
        return $this->employeeRepository->findPage($params, $status, $search, $legalEntityFilter, $departmentId, $sort, $order);
    }

    public function findAll(?string $status = null, ?string $search = null, ?int $departmentId = null): array
    {
        return $this->employeeRepository->findAll($status, $search, $departmentId);
    }

    public function findById(int $id): ?Employee
    {
        return $this->employeeRepository->findById($id);
    }

    public function create(
        string $fullName,
        string $position,
        DateTimeImmutable $hireDate,
        int $salary,
        ?string $currency,
        ?int $paymentDay,
        ?int $legalEntityId = null,
        ?int $departmentId = null,
    ): Employee {
        if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }

        $this->assertDepartment($departmentId);

        $employee = new Employee(
            $fullName,
            $position,
            $hireDate,
            $salary,
            $currency ?? $this->settingsService->getDefaultCurrency(),
            $paymentDay ?? 10,
            legalEntityId: $legalEntityId,
        );
        $employee->changeDepartment($departmentId);

        $this->employeeRepository->save($employee);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $employee->getId(),
            AuditAction::Create,
            null,
            ['fullName' => $employee->getFullName(), 'position' => $employee->getPosition()],
        );

        return $employee;
    }

    public function update(int $id, array $fields): Employee
    {
        $employee = $this->findOrFail($id);

        if (array_key_exists('departmentId', $fields)) {
            $departmentId = $fields['departmentId'] === null ? null : (int) $fields['departmentId'];
            $this->assertDepartment($departmentId);
            $employee->changeDepartment($departmentId);
        }

        $employee->changeProfile(
            self::stringField($fields, 'fullName'),
            self::stringField($fields, 'position'),
            self::intField($fields, 'salary'),
            self::stringField($fields, 'currency'),
            self::intField($fields, 'paymentDay'),
        );

        if (array_key_exists('hireDate', $fields) && $fields['hireDate'] !== null) {
            $employee->changeHireDate(self::date($fields['hireDate']));
        }

        if (array_key_exists('status', $fields) && is_string($fields['status'])) {
            $status = EmployeeStatus::tryFrom($fields['status']);

            if ($status !== null && $status !== EmployeeStatus::TERMINATED) {
                $employee->changeStatus($status);
            }
        }

        if (array_key_exists('legalEntityId', $fields)) {
            $legalEntityId = $fields['legalEntityId'] === null || $fields['legalEntityId'] === ''
                ? null
                : (int) $fields['legalEntityId'];
            if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
                throw LegalEntityNotFoundException::forId($legalEntityId);
            }

            $employee->changeLegalEntity($legalEntityId);
        }

        $this->employeeRepository->save($employee);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $employee->getId(),
            AuditAction::Update,
            null,
            ['fields' => array_keys($fields)],
        );

        return $employee;
    }

    public function terminate(int $id, DateTimeImmutable $terminationDate): Employee
    {
        $employee = $this->findOrFail($id);
        $employee->terminate($terminationDate);

        $this->employeeRepository->save($employee);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $employee->getId(),
            AuditAction::Update,
            null,
            [
                'status' => ['from' => $employee->getStatus(), 'to' => EmployeeStatus::TERMINATED->value],
                'terminationDate' => $terminationDate->format('Y-m-d'),
            ],
        );

        return $employee;
    }

    public function assignUser(int $employeeId, ?int $userId): Employee
    {
        $employee = $this->findOrFail($employeeId);
        $previousUserId = $employee->getUserId();

        if ($userId !== null) {
            if ($this->userRepository->findById($userId) === null) {
                throw UserNotFoundException::forId($userId);
            }

            if ($employee->isTerminated()) {
                throw EmployeeTerminatedException::forEmployee($employee);
            }

            $conflict = $this->employeeRepository->findByUserId($userId);

            if ($conflict !== null && $conflict->getId() !== $employee->getId()) {
                throw EmployeeUserAlreadyMappedException::forEmployee($conflict);
            }
        }

        $employee->changeUser($userId);

        try {
            $this->employeeRepository->save($employee);
        } catch (ConstrainException $exception) {
            // Гонка двух параллельных назначений: частичный уникальный индекс
            // `employees_user_id_unique` отклонил запись после успешной проверки.
            if ($userId !== null && str_contains($exception->getMessage(), 'employees_user_id_unique')) {
                $conflict = $this->employeeRepository->findByUserId($userId);

                if ($conflict !== null) {
                    throw EmployeeUserAlreadyMappedException::forEmployee($conflict);
                }
            }

            throw $exception;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $employee->getId(),
            AuditAction::Update,
            null,
            ['userId' => ['from' => $previousUserId, 'to' => $userId]],
        );

        return $employee;
    }

    public function delete(int $id): void
    {
        $employee = $this->findOrFail($id);

        if ($this->paymentRepository->hasPayments($id)) {
            throw EmployeeHasPaymentsException::create();
        }

        $this->employeeRepository->delete($employee);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function findOrFail(int $id): Employee
    {
        $employee = $this->employeeRepository->findById($id);

        if ($employee === null) {
            throw EmployeeNotFoundException::forId($id);
        }

        return $employee;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private static function stringField(array $fields, string $key): ?string
    {
        return array_key_exists($key, $fields) && is_string($fields[$key]) ? $fields[$key] : null;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private static function intField(array $fields, string $key): ?int
    {
        return array_key_exists($key, $fields) ? (int) $fields[$key] : null;
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        return new DateTimeImmutable((string) $value, new \DateTimeZone('UTC'));
    }
    private function assertDepartment(?int $departmentId): void
    {
        if ($departmentId !== null && $this->departmentRepository?->findById($departmentId) === null) {
            throw DepartmentValidationException::invalidField('departmentId');
        }
    }

}
