<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Attachment\Domain\Service\StorageInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\Employee\Domain\Entity\HrOrder;
use App\Module\Employee\Domain\Enum\HrOrderStatus;
use App\Module\Employee\Domain\Enum\HrOrderType;
use App\Module\Employee\Domain\Exception\HrOrderConflictException;
use App\Module\Employee\Domain\Exception\HrOrderNotFoundException;
use App\Module\Employee\Domain\Repository\HrOrderRepositoryInterface;
use App\Module\Employee\Domain\Service\EmployeeHistoryServiceInterface;
use App\Module\Employee\Domain\Service\HrOrderServiceInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function array_map;
use function array_values;
use function bin2hex;
use function date;
use function intdiv;
use function is_array;
use function is_int;
use function is_string;
use function mb_strlen;
use function number_format;
use function preg_match;
use function preg_replace;
use function random_bytes;
use function sprintf;
use function strlen;
use function str_pad;
use function trim;

use const STR_PAD_LEFT;

final readonly class HrOrderService implements HrOrderServiceInterface
{
    private const AUDIT_ENTITY = 'hr-order';

    public function __construct(
        private HrOrderRepositoryInterface $orderRepository,
        private EmployeeRepositoryInterface $employeeRepository,
        private EmployeeHistoryServiceInterface $historyService,
        private PdfGeneratorInterface $pdfGenerator,
        private StorageInterface $storage,
        private AttachmentRepositoryInterface $attachmentRepository,
        private AuditServiceInterface $auditService,
    ) {
    }

    public function findPage(PaginationParams $params, ?string $type = null, ?string $status = null, ?int $employeeId = null): PaginatedResult
    {
        $page = $this->orderRepository->findPage($params, $type, $status, $employeeId);
        $items = array_map(fn (HrOrder $order): array => $this->present($order), $page->getItems());

        return new PaginatedResult(
            $items,
            $page->getTotal(),
            $page->getPage(),
            $page->getPerPage(),
        );
    }

    public function findById(int $id): array
    {
        return $this->present($this->findEntity($id));
    }

    public function create(array $data, ?int $actorId = null): array
    {
        $type = $this->parseType($data['type'] ?? null);
        $number = $this->requiredString($data, 'number', 64);
        $date = $this->requiredDate($data, 'date');
        $employeeId = $this->requiredInt($data, 'employeeId', 1);
        $this->assertEmployee($employeeId);
        $payload = array_key_exists('payload', $data) ? $data['payload'] : [];
        if ($payload === null) {
            $payload = [];
        }
        if (!is_array($payload)) {
            throw new InvalidArgumentException('Поле payload должно быть объектом.');
        }

        $order = new HrOrder($type, $number, $date, $employeeId, $payload, HrOrderStatus::DRAFT, $actorId);
        $this->orderRepository->save($order);

        $this->historyService->record(
            $employeeId,
            'order_created',
            $date,
            null,
            ['orderId' => $order->getId(), 'type' => $type->value, 'number' => $number, 'status' => HrOrderStatus::DRAFT->value],
            $order->getId(),
            $actorId,
        );
        $this->auditService->log(self::AUDIT_ENTITY, (string) $order->getId(), AuditAction::Create, $actorId, $this->present($order));

        return $this->present($order);
    }

    public function update(int $id, array $data, ?int $actorId = null): array
    {
        $order = $this->findEntity($id);
        if ($order->getStatus() === HrOrderStatus::SIGNED) {
            throw HrOrderConflictException::signedNotEditable();
        }
        if ($order->getStatus() === HrOrderStatus::CANCELLED) {
            throw HrOrderConflictException::cancelled();
        }

        $changes = [];
        if (array_key_exists('type', $data)) {
            $changes['type'] = $this->parseType($data['type']);
        }
        if (array_key_exists('number', $data)) {
            $changes['number'] = $this->normalizeRequiredString($data['number'], 'number', 64);
        }
        if (array_key_exists('date', $data)) {
            $changes['date'] = $this->toRequiredDate($data['date'], 'date');
        }
        if (array_key_exists('employeeId', $data)) {
            $employeeId = $this->normalizeInt($data['employeeId'], 'employeeId', 1);
            $this->assertEmployee($employeeId);
            $changes['employeeId'] = $employeeId;
        }
        if (array_key_exists('payload', $data)) {
            if (!is_array($data['payload'])) {
                throw new InvalidArgumentException('Поле payload должно быть объектом.');
            }
            $changes['payload'] = $data['payload'];
        }
        if ($changes === []) {
            throw new InvalidArgumentException('No fields to update.');
        }

        $order->update($changes);
        $this->orderRepository->save($order);
        $this->auditService->log(self::AUDIT_ENTITY, (string) $order->getId(), AuditAction::Update, $actorId, $this->present($order));

        return $this->present($order);
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $order = $this->findEntity($id);
        if ($order->getStatus() === HrOrderStatus::SIGNED) {
            throw HrOrderConflictException::signedNotEditable();
        }
        $this->orderRepository->delete($order);
        $this->auditService->log(self::AUDIT_ENTITY, (string) $id, AuditAction::Delete, $actorId);
    }

    public function sign(int $id, ?int $actorId = null): array
    {
        $order = $this->findEntity($id);
        if ($order->getStatus() === HrOrderStatus::SIGNED) {
            return $this->present($order);
        }
        if ($order->getStatus() === HrOrderStatus::CANCELLED) {
            throw HrOrderConflictException::cancelled();
        }

        $order->sign();
        $this->orderRepository->save($order);
        $this->historyService->record(
            $order->getEmployeeId(),
            'order_signed',
            new DateTimeImmutable('today'),
            ['status' => HrOrderStatus::DRAFT->value],
            ['status' => HrOrderStatus::SIGNED->value, 'orderId' => $order->getId(), 'type' => $order->getType()->value, 'number' => $order->getNumber()],
            $order->getId(),
            $actorId,
        );
        $this->auditService->log(self::AUDIT_ENTITY, (string) $order->getId(), AuditAction::Update, $actorId, ['status' => HrOrderStatus::SIGNED->value]);

        return $this->present($order);
    }

    public function pdf(int $id, ?int $templateId = null, ?int $actorId = null): array
    {
        $order = $this->findEntity($id);
        if ($order->getStatus() === HrOrderStatus::CANCELLED) {
            throw HrOrderConflictException::cancelled();
        }

        $employee = $this->assertEmployee($order->getEmployeeId());
        $documentType = DocumentType::from('hr-order-' . $order->getType()->value);
        $values = $this->pdfValues($order, $employee, $documentType);
        $pdf = $this->pdfGenerator->hrOrder($documentType->value, $values, $templateId);

        $fileName = 'hr-order-' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $order->getNumber()) . '.pdf';
        $storagePath = 'employee/hr-orders/' . date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.pdf';
        $this->storage->write($storagePath, $pdf);

        $oldAttachmentId = $order->getPdfAttachmentId();
        if ($oldAttachmentId !== null) {
            $old = $this->attachmentRepository->findById($oldAttachmentId);
            if ($old !== null) {
                $this->storage->delete($old->getStoragePath());
                $this->attachmentRepository->delete($old);
            }
        }

        $attachment = new Attachment(
            entityType: Attachment::ENTITY_TYPE_EMPLOYEE,
            entityId: (string) $order->getEmployeeId(),
            fileName: $fileName,
            mimeType: 'application/pdf',
            size: strlen($pdf),
            storagePath: $storagePath,
            uploadedBy: (string) ($actorId ?? 0),
            meta: ['orderId' => $order->getId(), 'kind' => 'hr-order'],
        );
        $this->attachmentRepository->save($attachment);
        $order->setPdfAttachmentId($attachment->getId());
        $this->orderRepository->save($order);

        return ['pdf' => $pdf, 'fileName' => $fileName];
    }

    public function findForEmployee(int $employeeId): array
    {
        $this->assertEmployee($employeeId);

        return array_map(
            fn (HrOrder $order): array => $this->present($order),
            $this->orderRepository->findByEmployee($employeeId),
        );
    }

    private function findEntity(int $id): HrOrder
    {
        $order = $this->orderRepository->findById($id);
        if ($order === null) {
            throw HrOrderNotFoundException::forId($id);
        }

        return $order;
    }

    private function assertEmployee(int $employeeId): Employee
    {
        $employee = $this->employeeRepository->findById($employeeId);
        if ($employee === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }

        return $employee;
    }

    private function parseType(mixed $value): HrOrderType
    {
        if (!is_string($value) || HrOrderType::tryFrom($value) === null) {
            throw new InvalidArgumentException('Некорректный тип приказа.');
        }

        return HrOrderType::from($value);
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
        } elseif (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $int = (int) $value;
        } else {
            throw new InvalidArgumentException(sprintf('Поле %s должно быть целым числом.', $field));
        }
        if ($int < $min) {
            throw new InvalidArgumentException(sprintf('Поле %s должно быть не меньше %d.', $field, $min));
        }

        return $int;
    }

    private function requiredDate(array $data, string $field): DateTimeImmutable
    {
        if (!array_key_exists($field, $data)) {
            throw new InvalidArgumentException(sprintf('Поле %s обязательно.', $field));
        }

        return $this->toRequiredDate($data[$field], $field);
    }

    private function toRequiredDate(mixed $value, string $field): DateTimeImmutable
    {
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
    private function present(HrOrder $order): array
    {
        $employee = $this->employeeRepository->findById($order->getEmployeeId());

        return [
            'id' => $order->getId(),
            'employeeId' => $order->getEmployeeId(),
            'employeeName' => $employee?->getFullName(),
            'type' => $order->getType()->value,
            'typeLabel' => $order->getType()->label(),
            'number' => $order->getNumber(),
            'date' => $order->getDate()->format('Y-m-d'),
            'payload' => $order->getPayload(),
            'status' => $order->getStatus()->value,
            'statusLabel' => $order->getStatus()->label(),
            'pdfAttachmentId' => $order->getPdfAttachmentId(),
            'authorUserId' => $order->getAuthorUserId(),
            'createdAt' => $order->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $order->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    /** @return array<string, string> */
    private function pdfValues(HrOrder $order, Employee $employee, DocumentType $documentType): array
    {
        $payload = $order->getPayload();
        $reason = $this->payloadString($payload, 'reason');
        $newPosition = $this->payloadString($payload, 'newPosition');
        $newSalary = $this->payloadInt($payload, 'newSalary');
        $terminationDate = $this->payloadString($payload, 'terminationDate');

        return [
            'generated_at' => date('d.m.Y H:i'),
            'counterparty.name' => '',
            'document.number' => $order->getNumber(),
            'document.issued_at' => $order->getDate()->format('d.m.Y'),
            'document.title' => $documentType->label(),
            'document.status' => $order->getStatus()->value,
            'document.status_label' => $order->getStatus()->label(),
            'document.kind' => $order->getType()->value,
            'document.kind_label' => $order->getType()->label(),
            'employee.full_name' => $employee->getFullName(),
            'employee.position' => $employee->getPosition(),
            'employee.salary' => $this->formatMoney($employee->getSalary()),
            'employee.salary_raw' => $this->formatRawMoney($employee->getSalary()),
            'order.number' => $order->getNumber(),
            'order.date' => $order->getDate()->format('d.m.Y'),
            'order.type' => $order->getType()->value,
            'order.type_label' => $order->getType()->label(),
            'order.status' => $order->getStatus()->value,
            'order.status_label' => $order->getStatus()->label(),
            'order.reason' => $reason,
            'order.new_position' => $newPosition,
            'order.new_salary' => $newSalary === null ? '' : $this->formatMoney($newSalary),
            'order.new_salary_raw' => $newSalary === null ? '' : $this->formatRawMoney($newSalary),
            'order.termination_date' => $terminationDate,
        ];
    }

    /** @param array<string, mixed> $payload */
    private function payloadString(array $payload, string $key): string
    {
        $value = $payload[$key] ?? '';

        return is_string($value) || is_numeric($value) ? (string) $value : '';
    }

    /** @param array<string, mixed> $payload */
    private function payloadInt(array $payload, string $key): ?int
    {
        $value = $payload[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    private function formatRawMoney(int $kopecks): string
    {
        $sign = $kopecks < 0 ? '-' : '';
        $abs = $kopecks < 0 ? -$kopecks : $kopecks;
        $rubles = intdiv($abs, 100);
        $cents = $abs % 100;

        return $sign . number_format($rubles, 0, ',', ' ') . ',' . str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
    }

    private function formatMoney(int $kopecks): string
    {
        return $this->formatRawMoney($kopecks) . ' ₽';
    }
}
