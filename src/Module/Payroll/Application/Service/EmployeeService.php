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
use App\Module\Payroll\Domain\Service\PayrollContractProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryChangeRecalculatorInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;
use App\Shared\Event\BusinessEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function is_string;
use function str_contains;
use function trim;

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
        private readonly ?EventDispatcherInterface $events = null,
        private readonly ?PayrollContractProviderInterface $contractProvider = null,
        private readonly ?PayrollSalaryChangeRecalculatorInterface $salaryRecalculator = null,
    ) {}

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
        array $profile = [],
        ?string $ndflPayer = null,
        ?string $payoutFrequency = null,
        ?int $paymentDay2 = null,
        ?int $paymentWeekday = null,
    ): Employee {
        if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }

        $this->assertDepartment($departmentId);

        $frequency = $payoutFrequency ?? (string) $this->settingsService->get('payroll.default_payout_frequency');
        if (!in_array($frequency, ['monthly', 'twice_monthly', 'weekly'], true)) {
            $frequency = 'monthly';
        }
        $resolvedPaymentDay = $paymentDay ?? (int) $this->settingsService->get('payroll.default_payment_day');
        if ($resolvedPaymentDay < 1 || $resolvedPaymentDay > 31) {
            $resolvedPaymentDay = 10;
        }
        if ($frequency === 'twice_monthly' && $paymentDay2 === null) {
            $paymentDay2 = (int) $this->settingsService->get('payroll.default_payment_day_2');
        }
        if ($paymentDay2 !== null && ($paymentDay2 < 1 || $paymentDay2 > 31)) {
            $paymentDay2 = 25;
        }
        if ($frequency === 'weekly' && $paymentWeekday === null) {
            $paymentWeekday = (int) $this->settingsService->get('payroll.default_payment_weekday');
        }
        if ($paymentWeekday !== null && ($paymentWeekday < 1 || $paymentWeekday > 7)) {
            $paymentWeekday = 5;
        }
        $resolvedNdflPayer = $ndflPayer ?? (string) $this->settingsService->get('payroll.default_ndfl_payer');
        if (!in_array($resolvedNdflPayer, ['company', 'employee'], true)) {
            $resolvedNdflPayer = 'company';
        }

        $employee = new Employee(
            $fullName,
            $position,
            $hireDate,
            $salary,
            $currency ?? $this->settingsService->getDefaultCurrency(),
            $resolvedPaymentDay,
            legalEntityId: $legalEntityId,
            ndflPayer: $resolvedNdflPayer,
            payoutFrequency: $frequency,
            paymentDay2: $paymentDay2,
            paymentWeekday: $paymentWeekday,
        );
        $employee->changeDepartment($departmentId);
        $this->applyProfile($employee, $profile);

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
        $oldPosition = $employee->getPosition();
        $oldSalary = $employee->getSalary();
        $oldStatus = $employee->getStatus();
        $oldNdflPayer = $employee->getNdflPayer();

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

        $this->applyProfile($employee, $fields);

        if (
            array_key_exists('ndflPayer', $fields)
            || array_key_exists('payoutFrequency', $fields)
            || array_key_exists('paymentDay', $fields)
            || array_key_exists('paymentDay2', $fields)
            || array_key_exists('paymentWeekday', $fields)
        ) {
            $employee->setPayrollSettings(
                self::stringField($fields, 'ndflPayer') ?? $employee->getNdflPayer(),
                self::stringField($fields, 'payoutFrequency') ?? $employee->getPayoutFrequency(),
                $employee->getPaymentDay(),
                array_key_exists('paymentDay2', $fields)
                    ? self::nullableInt($fields['paymentDay2'])
                    : $employee->getPaymentDay2(),
                array_key_exists('paymentWeekday', $fields)
                    ? self::nullableInt($fields['paymentWeekday'])
                    : $employee->getPaymentWeekday(),
            );
        }

        $this->employeeRepository->save($employee);
        $newSalary = $employee->getSalary();
        $newNdflPayer = $employee->getNdflPayer();
        if ($oldSalary !== $newSalary) {
            $this->contractProvider?->syncActiveMainSalary((int) $employee->getId(), $newSalary);
            $this->salaryRecalculator?->recalculateCalculatedForEmployee((int) $employee->getId());
        } elseif ($oldNdflPayer !== $newNdflPayer) {
            $this->salaryRecalculator?->recalculateCalculatedForEmployee((int) $employee->getId(), 'ndfl_payer_changed');
        }
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $employee->getId(),
            AuditAction::Update,
            null,
            ['fields' => array_keys($fields)],
        );

        $newPosition = $employee->getPosition();
        $newStatus = $employee->getStatus();
        if ($this->events !== null && ($oldPosition !== $newPosition || $oldSalary !== $newSalary || $oldStatus !== $newStatus)) {
            $this->events->dispatch(new BusinessEvent('employee.updated', [
                'employeeId' => $employee->getId(),
                'oldPosition' => $oldPosition,
                'newPosition' => $newPosition,
                'oldSalary' => $oldSalary,
                'newSalary' => $newSalary,
                'oldStatus' => $oldStatus,
                'newStatus' => $newStatus,
            ], 'employee-history:' . (string) $employee->getId() . ':updated'));
        }

        return $employee;
    }

    public function terminate(int $id, DateTimeImmutable $terminationDate): Employee
    {
        $employee = $this->findOrFail($id);
        $oldStatus = $employee->getStatus();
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

        if ($this->events !== null) {
            $this->events->dispatch(new BusinessEvent('employee.terminated', [
                'employeeId' => $employee->getId(),
                'oldStatus' => $oldStatus,
                'newStatus' => EmployeeStatus::TERMINATED->value,
                'terminationDate' => $terminationDate->format('Y-m-d'),
            ], 'employee-history:' . (string) $employee->getId() . ':terminated'));
        }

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
     * Личные данные и условия работы. Отсутствующий ключ оставляет поле как есть,
     * `null`/пустая строка очищают необязательное значение.
     *
     * @param array<string, mixed> $fields
     */
    private function applyProfile(Employee $employee, array $fields): void
    {
        if (array_key_exists('phone', $fields)) {
            $employee->changePhone(self::nullableString($fields['phone']));
        }

        if (array_key_exists('email', $fields)) {
            $employee->changeEmail(self::nullableString($fields['email']));
        }

        if (array_key_exists('birthDate', $fields)) {
            $employee->changeBirthDate(self::nullableDate($fields['birthDate']));
        }

        if (array_key_exists('managerId', $fields)) {
            $managerId = self::nullableInt($fields['managerId']);
            $this->assertManager($managerId, $employee->getId());
            $employee->changeManagerId($managerId);
        }

        if (array_key_exists('employmentType', $fields)) {
            $employee->changeEmploymentType(self::nullableString($fields['employmentType']));
        }

        if (array_key_exists('schedule', $fields)) {
            $employee->changeSchedule(self::nullableString($fields['schedule']));
        }

        if (array_key_exists('probationEndDate', $fields)) {
            $employee->changeProbationEndDate(self::nullableDate($fields['probationEndDate']));
        }

        if (array_key_exists('address', $fields)) {
            $employee->changeAddress(self::nullableString($fields['address']));
        }
    }

    private function assertManager(?int $managerId, ?int $employeeId): void
    {
        if ($managerId === null) {
            return;
        }

        if ($employeeId !== null && $managerId === $employeeId) {
            throw new InvalidArgumentException('Employee cannot be their own manager.');
        }

        if ($this->employeeRepository->findById($managerId) === null) {
            throw new InvalidArgumentException('Manager not found.');
        }
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private static function nullableDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::date($value);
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
