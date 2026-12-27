<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Employee\Domain\Entity\EmploymentContract;
use App\Module\Employee\Domain\Entity\EmploymentContractAmendment;
use App\Module\Employee\Domain\Enum\EmploymentContractStatus;
use App\Module\Employee\Domain\Enum\EmploymentContractType;
use App\Module\Employee\Domain\Enum\HrOrderStatus;
use App\Module\Employee\Domain\Enum\HrOrderType;
use App\Module\Employee\Domain\Exception\EmploymentContractAmendmentNotFoundException;
use App\Module\Employee\Domain\Exception\EmploymentContractConflictException;
use App\Module\Employee\Domain\Exception\EmploymentContractNotFoundException;
use App\Module\Employee\Domain\Exception\HrOrderConflictException;
use App\Module\Employee\Domain\Exception\HrOrderNotFoundException;
use App\Module\Employee\Domain\Repository\EmployeeHistoryRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmploymentContractAmendmentRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface;
use App\Module\Employee\Domain\Repository\HrOrderRepositoryInterface;
use App\Module\Employee\Domain\Service\EmployeeHistoryServiceInterface;
use App\Module\Employee\Domain\Service\EmploymentContractServiceInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Service\PayrollSalaryChangeRecalculatorInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function array_map;
use function is_array;
use function is_int;
use function is_string;
use function sprintf;
use function str_contains;
use function trim;

final readonly class EmploymentContractService implements EmploymentContractServiceInterface
{
    private const AUDIT_ENTITY = 'employment-contract';

    public function __construct(
        private EmploymentContractRepositoryInterface $contractRepository,
        private EmploymentContractAmendmentRepositoryInterface $amendmentRepository,
        private EmployeeRepositoryInterface $employeeRepository,
        private HrOrderRepositoryInterface $orderRepository,
        private EmployeeHistoryServiceInterface $historyService,
        private AuditServiceInterface $auditService,
        private ?PayrollSalaryChangeRecalculatorInterface $salaryRecalculator = null,
    ) {
    }

    public function findContracts(int $employeeId): array
    {
        $this->assertEmployee($employeeId);

        return array_map(
            fn (EmploymentContract $contract): array => $this->present($contract),
            $this->contractRepository->findForEmployee($employeeId),
        );
    }

    public function findContract(int $employeeId, int $contractId): array
    {
        $this->assertEmployee($employeeId);

        return $this->present($this->findContractEntity($employeeId, $contractId));
    }

    public function createContract(int $employeeId, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);

        $status = $this->parseContractStatus($data['status'] ?? EmploymentContractStatus::DRAFT->value, true);
        $type = $this->parseContractType($data['type'] ?? null);
        $number = $this->requiredString($data, 'number', 64);
        $startDate = $this->requiredDate($data, 'startDate');
        $endDate = $this->optionalDate($data, 'endDate');
        $signedAt = $this->optionalDate($data, 'signedAt');
        $position = $this->requiredString($data, 'position', 255);
        $salary = $this->requiredInt($data, 'salaryKopecks', 0);
        $probation = array_key_exists('probationMonths', $data) ? $this->normalizeInt($data['probationMonths'], 'probationMonths', 0) : 0;
        $orderId = $this->optionalOrderId($data);

        $this->validateContractDates($startDate, $endDate);

        if ($status === EmploymentContractStatus::ACTIVE && $type === EmploymentContractType::MAIN && $this->contractRepository->findActiveMain($employeeId) !== null) {
            throw EmploymentContractConflictException::activeMainExists($employeeId);
        }

        $contract = new EmploymentContract(
            $employeeId,
            $number,
            $type,
            $startDate,
            $position,
            $salary,
            $signedAt,
            $endDate,
            $probation,
            $status,
            $orderId,
        );

        try {
            $this->contractRepository->save($contract);
        } catch (ConstrainException $exception) {
            if (str_contains($exception->getMessage(), 'employment_contracts_active_main_unique')) {
                throw EmploymentContractConflictException::activeMainExists($employeeId);
            }
            throw $exception;
        }

        $this->historyService->record(
            $employeeId,
            'contract_created',
            $contract->getStartDate(),
            null,
            $this->historySnapshot($contract),
            $contract->getOrderId(),
            $actorId,
        );
        $this->auditService->log(self::AUDIT_ENTITY, (string) $contract->getId(), AuditAction::Create, $actorId, $this->present($contract));
        if ($contract->getStatus() === EmploymentContractStatus::ACTIVE) {
            $this->salaryRecalculator?->recalculateCalculatedForEmployee($employeeId);
        }

        return $this->present($contract);
    }

    public function updateContract(int $employeeId, int $contractId, array $data, ?int $actorId = null): array
    {
        $contract = $this->findContractEntity($employeeId, $contractId);
        if ($contract->getStatus() === EmploymentContractStatus::TERMINATED) {
            throw EmploymentContractConflictException::terminated();
        }

        $changes = [];
        $map = [
            'number' => fn (mixed $v): string => $this->normalizeRequiredString($v, 'number', 64),
            'type' => fn (mixed $v): EmploymentContractType => $this->parseContractType($v),
            'signedAt' => fn (mixed $v): ?DateTimeImmutable => $this->toOptionalDate($v, 'signedAt'),
            'startDate' => fn (mixed $v): DateTimeImmutable => $this->toRequiredDate($v, 'startDate'),
            'endDate' => fn (mixed $v): ?DateTimeImmutable => $this->toOptionalDate($v, 'endDate'),
            'position' => fn (mixed $v): string => $this->normalizeRequiredString($v, 'position', 255),
            'salaryKopecks' => fn (mixed $v): int => $this->normalizeInt($v, 'salaryKopecks', 0),
            'probationMonths' => fn (mixed $v): int => $this->normalizeInt($v, 'probationMonths', 0),
            'orderId' => fn (mixed $v): ?int => $v === null || $v === '' ? null : $this->normalizeInt($v, 'orderId', 1),
        ];
        foreach ($map as $key => $normalizer) {
            if (array_key_exists($key, $data)) {
                $changes[$key] = $normalizer($data[$key]);
            }
        }
        if ($changes === []) {
            throw new InvalidArgumentException('No fields to update.');
        }

        $newStart = $changes['startDate'] ?? $contract->getStartDate();
        $newEnd = array_key_exists('endDate', $changes) ? $changes['endDate'] : $contract->getEndDate();
        $this->validateContractDates($newStart, $newEnd);

        $newType = $changes['type'] ?? $contract->getType();
        if ($contract->getStatus() === EmploymentContractStatus::ACTIVE && $newType === EmploymentContractType::MAIN) {
            $other = $this->contractRepository->findActiveMain($employeeId, $contractId);
            if ($other !== null) {
                throw EmploymentContractConflictException::activeMainExists($employeeId);
            }
        }

        $oldStatus = $contract->getStatus();
        $oldSalary = $contract->getSalaryKopecks();
        $oldType = $contract->getType();
        $contract->update($changes);
        try {
            $this->contractRepository->save($contract);
        } catch (ConstrainException $exception) {
            if (str_contains($exception->getMessage(), 'employment_contracts_active_main_unique')) {
                throw EmploymentContractConflictException::activeMainExists($employeeId);
            }
            throw $exception;
        }
        $this->auditService->log(self::AUDIT_ENTITY, (string) $contract->getId(), AuditAction::Update, $actorId, $this->present($contract));
        if (($oldStatus === EmploymentContractStatus::ACTIVE || $contract->getStatus() === EmploymentContractStatus::ACTIVE) && ($oldSalary !== $contract->getSalaryKopecks() || $oldStatus !== $contract->getStatus() || $oldType !== $contract->getType())) {
            $this->salaryRecalculator?->recalculateCalculatedForEmployee($employeeId);
        }

        return $this->present($contract);
    }

    public function deleteContract(int $employeeId, int $contractId, ?int $actorId = null): void
    {
        $contract = $this->findContractEntity($employeeId, $contractId);
        if ($contract->getStatus() === EmploymentContractStatus::TERMINATED) {
            throw EmploymentContractConflictException::terminated();
        }
        $wasActive = $contract->getStatus() === EmploymentContractStatus::ACTIVE;
        $this->contractRepository->delete($contract);
        $this->auditService->log(self::AUDIT_ENTITY, (string) $contractId, AuditAction::Delete, $actorId);
        if ($wasActive) {
            $this->salaryRecalculator?->recalculateCalculatedForEmployee($employeeId);
        }
    }

    public function activateContract(int $employeeId, int $contractId, ?int $actorId = null): array
    {
        $contract = $this->findContractEntity($employeeId, $contractId);
        if ($contract->getStatus() === EmploymentContractStatus::ACTIVE) {
            return $this->present($contract);
        }
        if ($contract->getStatus() === EmploymentContractStatus::TERMINATED) {
            throw EmploymentContractConflictException::terminated();
        }
        if ($contract->getType() === EmploymentContractType::MAIN) {
            $active = $this->contractRepository->findActiveMain($employeeId, $contractId);
            if ($active !== null) {
                throw EmploymentContractConflictException::activeMainExists($employeeId);
            }
        }
        $before = $this->present($contract);
        $contract->activate();
        try {
            $this->contractRepository->save($contract);
        } catch (ConstrainException $exception) {
            if (str_contains($exception->getMessage(), 'employment_contracts_active_main_unique')) {
                throw EmploymentContractConflictException::activeMainExists($employeeId);
            }
            throw $exception;
        }
        $this->historyService->record(
            $employeeId,
            'contract_activated',
            new DateTimeImmutable('today'),
            ['status' => EmploymentContractStatus::DRAFT->value],
            ['status' => EmploymentContractStatus::ACTIVE->value],
            $contract->getOrderId(),
            $actorId,
        );
        $this->auditService->log(self::AUDIT_ENTITY, (string) $contract->getId(), AuditAction::Update, $actorId, ['before' => $before, 'after' => $this->present($contract)]);
        $this->salaryRecalculator?->recalculateCalculatedForEmployee($employeeId);

        return $this->present($contract);
    }

    public function terminateContract(int $employeeId, int $contractId, array $data, ?int $actorId = null): array
    {
        $contract = $this->findContractEntity($employeeId, $contractId);
        if ($contract->getStatus() === EmploymentContractStatus::TERMINATED) {
            throw EmploymentContractConflictException::terminated();
        }
        if ($contract->getStatus() !== EmploymentContractStatus::ACTIVE) {
            throw EmploymentContractConflictException::terminated();
        }

        $terminationDate = $this->requiredDate($data, 'terminationDate');
        $reason = $this->requiredString($data, 'terminationReason', 1000);
        $orderId = $this->requiredInt($data, 'orderId', 1);

        $order = $this->orderRepository->findById($orderId);
        if ($order === null || $order->getEmployeeId() !== $employeeId || $order->getType() !== HrOrderType::TERMINATION || $order->getStatus() === HrOrderStatus::CANCELLED) {
            throw HrOrderConflictException::invalidTerminationOrder();
        }

        $contract->terminate($terminationDate, $reason, $orderId);
        $this->contractRepository->save($contract);

        $this->historyService->record(
            $employeeId,
            'contract_terminated',
            $terminationDate,
            ['status' => EmploymentContractStatus::ACTIVE->value],
            ['status' => EmploymentContractStatus::TERMINATED->value, 'terminationDate' => $terminationDate->format('Y-m-d'), 'terminationReason' => $reason],
            $orderId,
            $actorId,
        );
        $this->auditService->log(self::AUDIT_ENTITY, (string) $contract->getId(), AuditAction::Update, $actorId, $this->present($contract));
        $this->salaryRecalculator?->recalculateCalculatedForEmployee($employeeId);

        return $this->present($contract);
    }

    public function findAmendments(int $employeeId, int $contractId): array
    {
        $this->findContractEntity($employeeId, $contractId);

        return array_map(
            fn (EmploymentContractAmendment $amendment): array => $this->presentAmendment($amendment),
            $this->amendmentRepository->findForContract($contractId),
        );
    }

    public function createAmendment(int $employeeId, int $contractId, array $data, ?int $actorId = null): array
    {
        $contract = $this->findContractEntity($employeeId, $contractId);
        if ($contract->getStatus() === EmploymentContractStatus::TERMINATED) {
            throw EmploymentContractConflictException::terminated();
        }

        $amendment = new EmploymentContractAmendment(
            $contractId,
            $this->requiredString($data, 'number', 64),
            $this->requiredDate($data, 'date'),
            $this->parseChanges($data['changes'] ?? null),
            $this->optionalString($data, 'reason', 1000),
            $this->optionalOrderId($data),
        );
        $this->amendmentRepository->save($amendment);

        $this->historyService->record(
            $employeeId,
            'contract_amended',
            $amendment->getDate(),
            null,
            ['amendmentId' => $amendment->getId(), 'number' => $amendment->getNumber(), 'changes' => $amendment->getChanges()],
            $amendment->getOrderId(),
            $actorId,
        );
        $this->auditService->log('employment-contract-amendment', (string) $amendment->getId(), AuditAction::Create, $actorId, $this->presentAmendment($amendment));

        return $this->presentAmendment($amendment);
    }

    public function updateAmendment(int $employeeId, int $contractId, int $amendmentId, array $data, ?int $actorId = null): array
    {
        $contract = $this->findContractEntity($employeeId, $contractId);
        if ($contract->getStatus() === EmploymentContractStatus::TERMINATED) {
            throw EmploymentContractConflictException::terminated();
        }
        $amendment = $this->findAmendmentEntity($contractId, $amendmentId);

        $changes = [];
        if (array_key_exists('number', $data)) {
            $changes['number'] = $this->normalizeRequiredString($data['number'], 'number', 64);
        }
        if (array_key_exists('date', $data)) {
            $changes['date'] = $this->toRequiredDate($data['date'], 'date');
        }
        if (array_key_exists('changes', $data)) {
            $changes['changes'] = $this->parseChanges($data['changes']);
        }
        if (array_key_exists('reason', $data)) {
            $changes['reason'] = $this->normalizeOptionalString($data['reason'], 'reason', 1000);
        }
        if (array_key_exists('orderId', $data)) {
            $changes['orderId'] = $data['orderId'] === null || $data['orderId'] === '' ? null : $this->normalizeInt($data['orderId'], 'orderId', 1);
        }
        if ($changes === []) {
            throw new InvalidArgumentException('No fields to update.');
        }
        $amendment->update($changes);
        $this->amendmentRepository->save($amendment);
        $this->auditService->log('employment-contract-amendment', (string) $amendment->getId(), AuditAction::Update, $actorId, $this->presentAmendment($amendment));

        return $this->presentAmendment($amendment);
    }

    public function deleteAmendment(int $employeeId, int $contractId, int $amendmentId, ?int $actorId = null): void
    {
        $contract = $this->findContractEntity($employeeId, $contractId);
        if ($contract->getStatus() === EmploymentContractStatus::TERMINATED) {
            throw EmploymentContractConflictException::terminated();
        }
        $amendment = $this->findAmendmentEntity($contractId, $amendmentId);
        $this->amendmentRepository->delete($amendment);
        $this->auditService->log('employment-contract-amendment', (string) $amendmentId, AuditAction::Delete, $actorId);
    }

    private function assertEmployee(int $employeeId): Employee
    {
        $employee = $this->employeeRepository->findById($employeeId);
        if ($employee === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }

        return $employee;
    }

    private function findContractEntity(int $employeeId, int $contractId): EmploymentContract
    {
        $this->assertEmployee($employeeId);
        $contract = $this->contractRepository->findForEmployeeAndId($employeeId, $contractId);
        if ($contract === null) {
            throw EmploymentContractNotFoundException::forId($contractId);
        }

        return $contract;
    }

    private function findAmendmentEntity(int $contractId, int $amendmentId): EmploymentContractAmendment
    {
        $amendment = $this->amendmentRepository->findForContractAndId($contractId, $amendmentId);
        if ($amendment === null) {
            throw EmploymentContractAmendmentNotFoundException::forId($amendmentId);
        }

        return $amendment;
    }

    private function parseContractType(mixed $value): EmploymentContractType
    {
        if (!is_string($value) || EmploymentContractType::tryFrom($value) === null) {
            throw new InvalidArgumentException('Некорректный тип договора.');
        }

        return EmploymentContractType::from($value);
    }

    private function parseContractStatus(mixed $value, bool $allowActive): EmploymentContractStatus
    {
        if (!is_string($value) || EmploymentContractStatus::tryFrom($value) === null) {
            throw new InvalidArgumentException('Некорректный статус договора.');
        }
        $status = EmploymentContractStatus::from($value);
        if (!$allowActive && $status === EmploymentContractStatus::ACTIVE) {
            throw new InvalidArgumentException('Активируйте договор отдельным действием.');
        }

        return $status;
    }

    /** @return array<string, mixed> */
    private function parseChanges(mixed $value): array
    {
        if (!is_array($value) || $value === []) {
            throw new InvalidArgumentException('Поле changes должно быть непустым объектом.');
        }

        return $value;
    }

    private function validateContractDates(DateTimeImmutable $startDate, ?DateTimeImmutable $endDate): void
    {
        if ($endDate !== null && $endDate < $startDate) {
            throw new InvalidArgumentException('Дата окончания договора не может быть раньше даты начала.');
        }
    }

    private function requiredString(array $data, string $field, int $max): string
    {
        if (!array_key_exists($field, $data)) {
            throw new InvalidArgumentException(sprintf('Поле %s обязательно.', $field));
        }

        return $this->normalizeRequiredString($data[$field], $field, $max);
    }

    private function normalizeRequiredString(mixed $value, string $field, int $max): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('Поле %s должно быть строкой.', $field));
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException(sprintf('Некорректное значение поля %s.', $field));
        }

        return $value;
    }

    private function optionalString(array $data, string $field, int $max): ?string
    {
        if (!array_key_exists($field, $data)) {
            return null;
        }

        return $this->normalizeOptionalString($data[$field], $field, $max);
    }

    private function normalizeOptionalString(mixed $value, string $field, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('Поле %s должно быть строкой.', $field));
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException(sprintf('Поле %s слишком длинное.', $field));
        }

        return $value;
    }

    private function requiredInt(array $data, string $field, int $min): int
    {
        if (!array_key_exists($field, $data)) {
            throw new InvalidArgumentException(sprintf('Поле %s обязательно.', $field));
        }

        return $this->normalizeInt($data[$field], $field, $min);
    }

    private function normalizeInt(mixed $value, string $field, int $min): int
    {
        if (is_int($value)) {
            $int = $value;
        } elseif (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            $int = (int) $value;
        } elseif (is_float($value) && floor($value) === $value) {
            $int = (int) $value;
        } else {
            throw new InvalidArgumentException(sprintf('Поле %s должно быть целым числом.', $field));
        }
        if ($int < $min) {
            throw new InvalidArgumentException(sprintf('Поле %s должно быть не меньше %d.', $field, $min));
        }

        return $int;
    }

    private function optionalOrderId(array $data): ?int
    {
        if (!array_key_exists('orderId', $data) || $data['orderId'] === null || $data['orderId'] === '') {
            return null;
        }
        $orderId = $this->normalizeInt($data['orderId'], 'orderId', 1);
        if ($this->orderRepository->findById($orderId) === null) {
            throw HrOrderNotFoundException::forId($orderId);
        }

        return $orderId;
    }

    private function requiredDate(array $data, string $field): DateTimeImmutable
    {
        if (!array_key_exists($field, $data)) {
            throw new InvalidArgumentException(sprintf('Поле %s обязательно.', $field));
        }

        return $this->toRequiredDate($data[$field], $field);
    }

    private function optionalDate(array $data, string $field): ?DateTimeImmutable
    {
        if (!array_key_exists($field, $data)) {
            return null;
        }

        return $this->toOptionalDate($data[$field], $field);
    }

    private function toRequiredDate(mixed $value, string $field): DateTimeImmutable
    {
        $date = $this->toOptionalDate($value, $field);
        if ($date === null) {
            throw new InvalidArgumentException(sprintf('Поле %s обязательно.', $field));
        }

        return $date;
    }

    private function toOptionalDate(mixed $value, string $field): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('Поле %s должно быть датой.', $field));
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException(sprintf('Поле %s должно быть датой YYYY-MM-DD.', $field));
        }

        return $date;
    }

    /** @return array<string, mixed> */
    private function present(EmploymentContract $contract): array
    {
        return [
            'id' => $contract->getId(),
            'employeeId' => $contract->getEmployeeId(),
            'number' => $contract->getNumber(),
            'type' => $contract->getType()->value,
            'typeLabel' => $contract->getType()->label(),
            'signedAt' => $contract->getSignedAt()?->format('Y-m-d'),
            'startDate' => $contract->getStartDate()->format('Y-m-d'),
            'endDate' => $contract->getEndDate()?->format('Y-m-d'),
            'position' => $contract->getPosition(),
            'salaryKopecks' => $contract->getSalaryKopecks(),
            'probationMonths' => $contract->getProbationMonths(),
            'status' => $contract->getStatus()->value,
            'statusLabel' => $contract->getStatus()->label(),
            'terminationDate' => $contract->getTerminationDate()?->format('Y-m-d'),
            'terminationReason' => $contract->getTerminationReason(),
            'orderId' => $contract->getOrderId(),
            'createdAt' => $contract->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $contract->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    private function presentAmendment(EmploymentContractAmendment $amendment): array
    {
        return [
            'id' => $amendment->getId(),
            'contractId' => $amendment->getContractId(),
            'number' => $amendment->getNumber(),
            'date' => $amendment->getDate()->format('Y-m-d'),
            'changes' => $amendment->getChanges(),
            'reason' => $amendment->getReason(),
            'orderId' => $amendment->getOrderId(),
            'createdAt' => $amendment->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    private function historySnapshot(EmploymentContract $contract): array
    {
        return [
            'contractId' => $contract->getId(),
            'number' => $contract->getNumber(),
            'type' => $contract->getType()->value,
            'status' => $contract->getStatus()->value,
            'position' => $contract->getPosition(),
            'salaryKopecks' => $contract->getSalaryKopecks(),
        ];
    }
}
