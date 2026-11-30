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

namespace App\Module\Inventory\Domain\Entity;

use App\Module\Inventory\Domain\Enum\PurchasePriority;
use App\Module\Inventory\Domain\Enum\PurchaseRequestStatus;
use App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestSelfApprovalException;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Заявка на закупку: описывает потребность и не привязана к складу, дате
 * поставки или поставщику — это решает закупщик при формировании партии.
 */
#[Entity(table: 'purchase_requests')]
#[Index(['number'], unique: true, name: 'u_purchase_requests_number')]
#[Index(['status'], name: 'purchase_requests_index_status')]
#[Index(['requested_by_user_id'], name: 'purchase_requests_index_requested_by_user_id')]
#[Index(['department_id'], name: 'purchase_requests_index_department_id')]
#[Index(['project_id'], name: 'purchase_requests_index_project_id')]
#[Index(['decided_by_user_id'], name: 'purchase_requests_index_decided_by_user_id')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PurchaseRequest
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $number;

    /** Статус строкой: Cycle не гидратирует enum из varchar. */
    #[Column(type: 'string', length: 20, defaultValue: 'new')]
    private string $status;

    #[Column(type: 'bigInteger')]
    private int $requestedByUserId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $departmentId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    #[Column(type: 'string', length: 16, defaultValue: 'normal')]
    private string $priority;

    #[Column(type: 'text', nullable: true)]
    private ?string $justification = null;

    /** Сумма позиций в копейках. */
    #[Column(type: 'bigInteger')]
    private int $totalAmount;

    #[Column(type: 'string', length: 3, defaultValue: 'RUB')]
    private string $currency = 'RUB';

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $decidedByUserId = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $number,
        int $requestedByUserId,
        int $totalAmount,
        string $currency = 'RUB',
        PurchasePriority $priority = PurchasePriority::NORMAL,
        ?int $departmentId = null,
        ?int $projectId = null,
        ?string $justification = null,
    ) {
        $this->number = self::assertNumber($number);
        $this->requestedByUserId = self::assertPositiveId($requestedByUserId, 'Requester');
        $this->totalAmount = self::assertAmount($totalAmount);
        $this->currency = self::assertCurrency($currency);
        $this->priority = $priority->value;
        $this->departmentId = $departmentId;
        $this->projectId = $projectId;
        $this->justification = self::normalizeNullable($justification);
        $this->status = PurchaseRequestStatus::NEW->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public static function assertNumber(string $number): string
    {
        $number = trim($number);

        if ($number === '') {
            throw new \InvalidArgumentException('Purchase request number must not be empty.');
        }

        return $number;
    }

    public static function assertAmount(int $amount): int
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('Purchase request total amount must not be negative.');
        }

        return $amount;
    }

    public static function assertCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));

        if (!in_array($currency, ['RUB', 'USD', 'EUR'], true)) {
            throw new \InvalidArgumentException('Unsupported currency: ' . $currency . '.');
        }

        return $currency;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getStatus(): PurchaseRequestStatus
    {
        return PurchaseRequestStatus::from($this->status);
    }

    public function getRequestedByUserId(): int
    {
        return $this->requestedByUserId;
    }

    public function getDepartmentId(): ?int
    {
        return $this->departmentId;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function getPriority(): PurchasePriority
    {
        return PurchasePriority::from($this->priority);
    }

    public function getJustification(): ?string
    {
        return $this->justification;
    }

    public function getTotalAmount(): int
    {
        return $this->totalAmount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getDecidedByUserId(): ?int
    {
        return $this->decidedByUserId;
    }

    public function getDecidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isProcurable(): bool
    {
        return in_array(
            $this->getStatus(),
            [PurchaseRequestStatus::APPROVED, PurchaseRequestStatus::IN_PROCUREMENT],
            true,
        );
    }

    public function approve(int $decidedByUserId, DateTimeImmutable $at): void
    {
        $this->assertNew(PurchaseRequestStatus::APPROVED);
        $this->assertNotSelfDecision($decidedByUserId);

        $this->status = PurchaseRequestStatus::APPROVED->value;
        $this->decidedByUserId = $decidedByUserId;
        $this->decidedAt = $at;
    }

    public function reject(int $decidedByUserId, DateTimeImmutable $at): void
    {
        $this->assertNew(PurchaseRequestStatus::REJECTED);
        $this->assertNotSelfDecision($decidedByUserId);

        $this->status = PurchaseRequestStatus::REJECTED->value;
        $this->decidedByUserId = $decidedByUserId;
        $this->decidedAt = $at;
    }

    public function cancel(): void
    {
        if (
            !in_array(
                $this->getStatus(),
                [
                    PurchaseRequestStatus::NEW,
                    PurchaseRequestStatus::APPROVED,
                    PurchaseRequestStatus::IN_PROCUREMENT,
                ],
                true,
            )
        ) {
            throw PurchaseRequestInvalidTransitionException::fromState(
                $this->getStatus()->value,
                PurchaseRequestStatus::CANCELLED->value,
            );
        }

        $this->status = PurchaseRequestStatus::CANCELLED->value;
    }

    public function markInProcurement(): void
    {
        if (!$this->isProcurable()) {
            throw PurchaseRequestInvalidTransitionException::fromState(
                $this->getStatus()->value,
                PurchaseRequestStatus::IN_PROCUREMENT->value,
            );
        }

        if ($this->getStatus() === PurchaseRequestStatus::APPROVED) {
            $this->status = PurchaseRequestStatus::IN_PROCUREMENT->value;
        }
    }

    public function markClosed(): void
    {
        if (!$this->isProcurable()) {
            throw PurchaseRequestInvalidTransitionException::fromState(
                $this->getStatus()->value,
                PurchaseRequestStatus::CLOSED->value,
            );
        }

        $this->status = PurchaseRequestStatus::CLOSED->value;
    }

    public function changeJustification(?string $justification): void
    {
        $this->justification = self::normalizeNullable($justification);
    }

    /**
     * Обновляет редактируемую шапку заявки. Доступность проверяет сервис:
     * заявка должна быть в статусе `new` без принятых решений.
     */
    public function updateHeader(
        PurchasePriority $priority,
        ?string $justification,
        ?int $departmentId,
        ?int $projectId,
        string $currency,
    ): void {
        $this->assertNew(PurchaseRequestStatus::NEW);

        $this->priority = $priority->value;
        $this->justification = self::normalizeNullable($justification);
        $this->departmentId = $departmentId;
        $this->projectId = $projectId;
        $this->currency = self::assertCurrency($currency);
    }

    public function updateTotalAmount(int $totalAmount): void
    {
        $this->totalAmount = self::assertAmount($totalAmount);
    }

    private function assertNew(PurchaseRequestStatus $target): void
    {
        if ($this->getStatus() !== PurchaseRequestStatus::NEW) {
            throw PurchaseRequestInvalidTransitionException::fromState(
                $this->getStatus()->value,
                $target->value,
            );
        }
    }

    private function assertNotSelfDecision(int $decidedByUserId): void
    {
        if ($decidedByUserId === $this->requestedByUserId) {
            throw PurchaseRequestSelfApprovalException::create();
        }
    }

    private static function assertPositiveId(int $id, string $field): int
    {
        if ($id < 1) {
            throw new \InvalidArgumentException($field . ' id must be positive.');
        }

        return $id;
    }

    private static function normalizeNullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
