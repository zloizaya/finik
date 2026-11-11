<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Entity;

use App\Module\Accounting\Domain\Enum\AccountType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Счёт плана счетов управленческого учёта.
 */
#[Entity(table: 'chart_of_accounts')]
class Account
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(16)')]
    private string $code;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(16)')]
    private string $accountType;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $parentId = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $code,
        string $name,
        AccountType $accountType,
        ?int $parentId = null,
        bool $isActive = true,
    ) {
        if (trim($code) === '') {
            throw new InvalidArgumentException('Account code must not be empty.');
        }
        if (trim($name) === '') {
            throw new InvalidArgumentException('Account name must not be empty.');
        }

        $this->code = trim($code);
        $this->name = trim($name);
        $this->accountType = $accountType->value;
        $this->parentId = $parentId;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getAccountType(): AccountType
    {
        return AccountType::from($this->accountType);
    }

    public function getParentId(): ?int
    {
        return $this->parentId;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeCode(string $code): void
    {
        if (trim($code) === '') {
            throw new InvalidArgumentException('Account code must not be empty.');
        }

        $this->code = trim($code);
        $this->touch();
    }

    public function changeName(string $name): void
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Account name must not be empty.');
        }

        $this->name = trim($name);
        $this->touch();
    }

    public function changeAccountType(AccountType $accountType): void
    {
        $this->accountType = $accountType->value;
        $this->touch();
    }

    public function changeParent(?int $parentId): void
    {
        if ($parentId !== null && $parentId < 1) {
            throw new InvalidArgumentException('Account parent id must be positive.');
        }

        $this->parentId = $parentId;
        $this->touch();
    }

    public function setActive(bool $isActive): void
    {
        $this->isActive = $isActive;
        $this->touch();
    }

    public function activate(): void
    {
        $this->setActive(true);
    }

    public function deactivate(): void
    {
        $this->setActive(false);
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
