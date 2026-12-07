<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function preg_match;
use function sprintf;
use function trim;

/**
 * Тип отсутствия (справочник).
 *
 * `code` — стабильный машинный код (`vacation`, `sick_leave`, …), уникален.
 * Удалять используемый тип нельзя, поэтому UI предлагает архивирование
 * через `isActive = false`.
 */
#[Entity(table: 'absence_types')]
class AbsenceType
{
    public const DEFAULT_COLOR = '#9E9E9E';

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(128)')]
    private string $name;

    #[Column(type: 'string(32)')]
    private string $code;

    #[Column(type: 'string(16)')]
    private string $color = self::DEFAULT_COLOR;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        string $code,
        string $color = self::DEFAULT_COLOR,
        int $sortOrder = 0,
        bool $isActive = true,
    ) {
        $this->name = self::normalizeName($name);
        $this->code = self::normalizeCode($code);
        $this->color = self::normalizeColor($color);
        $this->sortOrder = $sortOrder;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeName(string $name): void
    {
        $this->name = self::normalizeName($name);
        $this->touch();
    }

    public function changeCode(string $code): void
    {
        $this->code = self::normalizeCode($code);
        $this->touch();
    }

    public function changeColor(string $color): void
    {
        $this->color = self::normalizeColor($color);
        $this->touch();
    }

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    public function setActive(bool $isActive): void
    {
        $this->isActive = $isActive;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Absence type name must not be empty.');
        }

        return $name;
    }

    private static function normalizeCode(string $code): string
    {
        $code = trim($code);
        if (preg_match('/^[a-z][a-z0-9_]{0,31}$/', $code) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Absence type code must match ^[a-z][a-z0-9_]{0,31}$, "%s" given.',
                $code,
            ));
        }

        return $code;
    }

    private static function normalizeColor(string $color): string
    {
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Absence type color must match #RRGGBB, "%s" given.',
                $color,
            ));
        }

        return $color;
    }
}
