<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'employment_contract_amendments')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class EmploymentContractAmendment
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $contractId;

    #[Column(type: 'string(64)')]
    private string $number;

    #[Column(type: 'date')]
    private DateTimeImmutable $date;

    #[Column(type: 'jsonb', typecast: 'json')]
    private array $changes;

    #[Column(type: 'text', nullable: true)]
    private ?string $reason = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $orderId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    /** @param array<string, mixed> $changes */
    public function __construct(
        int $contractId,
        string $number,
        DateTimeImmutable $date,
        array $changes,
        ?string $reason = null,
        ?int $orderId = null,
    ) {
        $this->contractId = $contractId;
        $this->number = self::text($number, 'number', 64);
        $this->date = $date;
        if ($changes === []) {
            throw new InvalidArgumentException('changes must not be empty.');
        }
        $this->changes = $changes;
        $this->reason = self::optionalText($reason);
        $this->orderId = $orderId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getContractId(): int { return $this->contractId; }
    public function getNumber(): string { return $this->number; }
    public function getDate(): DateTimeImmutable { return $this->date; }
    public function getChanges(): array { return $this->changes; }
    public function getReason(): ?string { return $this->reason; }
    public function getOrderId(): ?int { return $this->orderId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }

    /** @param array<string, mixed> $fields */
    public function update(array $fields): void
    {
        if (array_key_exists('number', $fields)) {
            $this->number = self::text((string) $fields['number'], 'number', 64);
        }
        if (array_key_exists('date', $fields) && $fields['date'] instanceof DateTimeImmutable) {
            $this->date = $fields['date'];
        }
        if (array_key_exists('changes', $fields) && is_array($fields['changes'])) {
            if ($fields['changes'] === []) {
                throw new InvalidArgumentException('changes must not be empty.');
            }
            $this->changes = $fields['changes'];
        }
        if (array_key_exists('reason', $fields)) {
            $this->reason = self::optionalText($fields['reason'] === null ? null : (string) $fields['reason']);
        }
        if (array_key_exists('orderId', $fields)) {
            $this->orderId = $fields['orderId'] === null ? null : (int) $fields['orderId'];
        }
    }

    private static function text(string $value, string $field, int $max): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }
        return $value;
    }

    private static function optionalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
