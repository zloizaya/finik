<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'document_requirements')]
class DocumentRequirement
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(16)')]
    private string $kind;

    #[Column(type: 'string(32)')]
    private string $field;

    #[Column(type: 'string(255)')]
    private string $label;

    #[Column(type: 'boolean')]
    private bool $isRequired;

    #[Column(type: 'integer')]
    private int $sortOrder;

    public function __construct(string $kind, string $field, string $label, bool $isRequired = true, int $sortOrder = 0)
    {
        $this->kind = $kind;
        $this->field = $field;
        $this->label = $label;
        $this->isRequired = $isRequired;
        $this->sortOrder = $sortOrder;
    }

    public function getId(): ?int { return $this->id; }
    public function getKind(): string { return $this->kind; }
    public function getField(): string { return $this->field; }
    public function getLabel(): string { return $this->label; }
    public function isRequired(): bool { return $this->isRequired; }
    public function getSortOrder(): int { return $this->sortOrder; }
}
