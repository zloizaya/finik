<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'document_numbering_settings')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class DocumentNumberingSetting
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $documentType;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $enabled = false;

    #[Column(type: 'string(128)')]
    private string $template;

    #[Column(type: 'string(32)', defaultValue: '')]
    private string $prefix = '';

    #[Column(type: 'integer', defaultValue: 4)]
    private int $padding = 4;

    #[Column(type: 'integer', defaultValue: 1)]
    private int $startNumber = 1;

    #[Column(type: 'string(16)', defaultValue: 'yearly')]
    private string $resetPeriod = 'yearly';

    #[Column(type: 'string(4)', defaultValue: '-')]
    private string $separator = '-';

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $updatedBy = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $documentType,
        bool $enabled,
        string $template,
        string $prefix,
        int $padding,
        int $startNumber,
        string $resetPeriod,
        string $separator,
        ?string $updatedBy = null,
    ) {
        $this->documentType = $documentType;
        $this->enabled = $enabled;
        $this->template = $template;
        $this->prefix = $prefix;
        $this->padding = $padding;
        $this->startNumber = $startNumber;
        $this->resetPeriod = $resetPeriod;
        $this->separator = $separator;
        $this->updatedBy = $updatedBy;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDocumentType(): string
    {
        return $this->documentType;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getTemplate(): string
    {
        return $this->template;
    }

    public function getPrefix(): string
    {
        return $this->prefix;
    }

    public function getPadding(): int
    {
        return $this->padding;
    }

    public function getStartNumber(): int
    {
        return $this->startNumber;
    }

    public function getResetPeriod(): string
    {
        return $this->resetPeriod;
    }

    public function getSeparator(): string
    {
        return $this->separator;
    }

    public function getUpdatedBy(): ?string
    {
        return $this->updatedBy;
    }

    public function update(
        bool $enabled,
        string $template,
        string $prefix,
        int $padding,
        int $startNumber,
        string $resetPeriod,
        string $separator,
        ?string $updatedBy,
    ): void {
        $this->enabled = $enabled;
        $this->template = $template;
        $this->prefix = $prefix;
        $this->padding = $padding;
        $this->startNumber = $startNumber;
        $this->resetPeriod = $resetPeriod;
        $this->separator = $separator;
        $this->updatedBy = $updatedBy;
    }
}
