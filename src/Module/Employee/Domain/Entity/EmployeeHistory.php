<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'employee_history')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class EmployeeHistory
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $employeeId;

    #[Column(type: 'string(64)')]
    private string $eventType;

    #[Column(type: 'date')]
    private DateTimeImmutable $eventDate;

    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $fromValue = null;

    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $toValue = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $orderId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $authorUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    /** @param array<string, mixed>|null $fromValue @param array<string, mixed>|null $toValue */
    public function __construct(
        int $employeeId,
        string $eventType,
        DateTimeImmutable $eventDate,
        ?array $fromValue = null,
        ?array $toValue = null,
        ?int $orderId = null,
        ?int $authorUserId = null,
    ) {
        $this->employeeId = $employeeId;
        $eventType = trim($eventType);
        if ($eventType === '' || mb_strlen($eventType) > 64) {
            throw new InvalidArgumentException('eventType is invalid.');
        }
        $this->eventType = $eventType;
        $this->eventDate = $eventDate;
        $this->fromValue = $fromValue;
        $this->toValue = $toValue;
        $this->orderId = $orderId;
        $this->authorUserId = $authorUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getEventType(): string { return $this->eventType; }
    public function getEventDate(): DateTimeImmutable { return $this->eventDate; }
    public function getFromValue(): ?array { return $this->fromValue; }
    public function getToValue(): ?array { return $this->toValue; }
    public function getOrderId(): ?int { return $this->orderId; }
    public function getAuthorUserId(): ?int { return $this->authorUserId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
}
