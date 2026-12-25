<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function in_array;
use function trim;

#[Entity(table: 'employee_document_kinds')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class EmployeeDocumentKind
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $code;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'boolean', default: false)]
    private bool $requiresExpiry;

    #[Column(type: 'integer', default: 0)]
    private int $sortOrder;

    #[Column(type: 'boolean', default: true)]
    private bool $isActive;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $code,
        string $name,
        bool $requiresExpiry = false,
        int $sortOrder = 0,
        bool $isActive = true,
    ) {
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->requiresExpiry = $requiresExpiry;
        $this->sortOrder = $sortOrder;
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

    public function getRequiresExpiry(): bool
    {
        return $this->requiresExpiry;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getIsActive(): bool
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

    public function update(
        ?string $code = null,
        ?string $name = null,
        ?bool $requiresExpiry = null,
        ?int $sortOrder = null,
        ?bool $isActive = null,
    ): void {
        if ($code !== null) {
            $this->code = self::normalizeCode($code);
        }
        if ($name !== null) {
            $this->name = self::normalizeName($name);
        }
        if ($requiresExpiry !== null) {
            $this->requiresExpiry = $requiresExpiry;
        }
        if ($sortOrder !== null) {
            $this->assertSortOrder($sortOrder);
            $this->sortOrder = $sortOrder;
        }
        if ($isActive !== null) {
            $this->isActive = $isActive;
        }
        $this->updatedAt = new DateTimeImmutable();
    }

    public static function normalizeCode(string $code): string
    {
        $code = trim($code);
        if ($code === '' || !in_array($code, [$code], true)) {
            throw new InvalidArgumentException('code: must not be empty.');
        }

        return $code;
    }

    public static function normalizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('name: must not be empty.');
        }

        return $name;
    }

    public static function assertSortOrder(int $sortOrder): void
    {
        if ($sortOrder < 0) {
            throw new InvalidArgumentException('sort: must be greater than or equal to 0.');
        }
    }
}
