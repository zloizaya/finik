<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'document_numbering_counters')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class DocumentNumberingCounter
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $documentType;

    #[Column(type: 'string(32)')]
    private string $periodKey;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $lastNumber = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(string $documentType, string $periodKey, int $lastNumber = 0)
    {
        $this->documentType = $documentType;
        $this->periodKey = $periodKey;
        $this->lastNumber = $lastNumber;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getDocumentType(): string
    {
        return $this->documentType;
    }

    public function getPeriodKey(): string
    {
        return $this->periodKey;
    }

    public function getLastNumber(): int
    {
        return $this->lastNumber;
    }

    public function setLastNumber(int $lastNumber): void
    {
        $this->lastNumber = $lastNumber;
    }
}
