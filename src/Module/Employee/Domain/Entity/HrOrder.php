<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use App\Module\Employee\Domain\Enum\HrOrderStatus;
use App\Module\Employee\Domain\Enum\HrOrderType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'hr_orders')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class HrOrder
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(16)')]
    private string $type;

    #[Column(type: 'string(64)')]
    private string $number;

    #[Column(type: 'date')]
    private DateTimeImmutable $date;

    #[Column(type: 'integer')]
    private int $employeeId;

    #[Column(type: 'jsonb', typecast: 'json')]
    private array $payload;

    #[Column(type: 'string(16)')]
    private string $status = 'draft';

    #[Column(type: 'integer', nullable: true)]
    private ?int $pdfAttachmentId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $authorUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /** @param array<string, mixed> $payload */
    public function __construct(
        HrOrderType|string $type,
        string $number,
        DateTimeImmutable $date,
        int $employeeId,
        array $payload = [],
        HrOrderStatus|string $status = HrOrderStatus::DRAFT,
        ?int $authorUserId = null,
    ) {
        $this->type = $type instanceof HrOrderType ? $type->value : HrOrderType::from($type)->value;
        $this->number = self::text($number, 'number', 64);
        $this->date = $date;
        $this->employeeId = $employeeId;
        $this->payload = $payload;
        $this->status = $status instanceof HrOrderStatus ? $status->value : HrOrderStatus::from($status)->value;
        $this->authorUserId = $authorUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getType(): HrOrderType { return HrOrderType::from($this->type); }
    public function getNumber(): string { return $this->number; }
    public function getDate(): DateTimeImmutable { return $this->date; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getPayload(): array { return $this->payload; }
    public function getStatus(): HrOrderStatus { return HrOrderStatus::from($this->status); }
    public function getPdfAttachmentId(): ?int { return $this->pdfAttachmentId; }
    public function getAuthorUserId(): ?int { return $this->authorUserId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }

    /** @param array<string, mixed> $fields */
    public function update(array $fields): void
    {
        if ($this->status !== HrOrderStatus::DRAFT->value) {
            throw new InvalidArgumentException('Only draft order can be updated.');
        }
        if (array_key_exists('type', $fields)) {
            $this->type = $fields['type'] instanceof HrOrderType ? $fields['type']->value : HrOrderType::from((string) $fields['type'])->value;
        }
        if (array_key_exists('number', $fields)) {
            $this->number = self::text((string) $fields['number'], 'number', 64);
        }
        if (array_key_exists('date', $fields) && $fields['date'] instanceof DateTimeImmutable) {
            $this->date = $fields['date'];
        }
        if (array_key_exists('employeeId', $fields)) {
            $this->employeeId = (int) $fields['employeeId'];
        }
        if (array_key_exists('payload', $fields) && is_array($fields['payload'])) {
            $this->payload = $fields['payload'];
        }
        $this->updatedAt = new DateTimeImmutable();
    }

    public function sign(): void
    {
        if ($this->status === HrOrderStatus::CANCELLED->value) {
            throw new InvalidArgumentException('Cancelled order cannot be signed.');
        }
        $this->status = HrOrderStatus::SIGNED->value;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function setPdfAttachmentId(?int $attachmentId): void
    {
        $this->pdfAttachmentId = $attachmentId;
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function text(string $value, string $field, int $max): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }
        return $value;
    }
}
