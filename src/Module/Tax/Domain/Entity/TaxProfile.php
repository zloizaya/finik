<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Entity;

use App\Shared\Domain\Tax\TaxRegime;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

#[Entity(table: 'tax_profiles')]
#[Index(['regime', 'is_active'])]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class TaxProfile
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /**
     * Режим хранится строкой (`TaxRegime::value`), а не `#[Column(type: 'enum')]`:
     * во всех остальных сущностях проекта перечисления — обычные string-колонки
     * (см. `Invoice::$status`), а `enum`-тип Cycle не гидратирует из varchar.
     */
    #[Column(type: 'string', length: 20)]
    private string $regime;

    #[Column(type: 'integer', nullable: true)]
    private ?int $rate = null;

    #[Column(type: 'string', length: 20, nullable: true)]
    private ?string $region = null;

    #[Column(type: 'boolean', default: true)]
    private bool $isActive = true;

    /** Юрлицо, к которому относится профиль (профиль — на юрлицо). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $name = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $periodStart = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $periodEnd = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $archivedAt = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $note = null;

    private DateTimeImmutable $createdAt;

    public function __construct(
        TaxRegime $regime,
        ?int $rate = null,
        ?string $region = null,
        bool $isActive = true,
        ?int $legalEntityId = null,
        ?string $name = null,
        ?DateTimeImmutable $periodStart = null,
        ?DateTimeImmutable $periodEnd = null,
        ?DateTimeImmutable $archivedAt = null,
        ?string $note = null,
    ) {
        $this->regime = $regime->value;
        $this->rate = $rate;
        $this->region = $region;
        $this->isActive = $isActive;
        $this->legalEntityId = $legalEntityId;
        $this->name = $name;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->archivedAt = $archivedAt;
        $this->note = $note;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getRegime(): TaxRegime { return TaxRegime::from($this->regime); }
    public function getRate(): ?int { return $this->rate; }
    public function getRegion(): ?string { return $this->region; }
    public function isActive(): bool { return $this->isActive; }
    public function getLegalEntityId(): ?int { return $this->legalEntityId; }
    public function getName(): ?string { return $this->name; }
    public function getPeriodStart(): ?DateTimeImmutable { return $this->periodStart; }
    public function getPeriodEnd(): ?DateTimeImmutable { return $this->periodEnd; }
    public function getArchivedAt(): ?DateTimeImmutable { return $this->archivedAt; }
    public function isArchived(): bool { return $this->archivedAt !== null; }
    public function getNote(): ?string { return $this->note; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }

    public function changeLegalEntity(?int $legalEntityId): void { $this->legalEntityId = $legalEntityId; }
    public function changeName(?string $name): void { $this->name = $name; }
    public function changeRegime(TaxRegime $regime): void { $this->regime = $regime->value; }
    public function changeRate(?int $rate): void { $this->rate = $rate; }
    public function changeRegion(?string $region): void { $this->region = $region; }
    public function changeActive(bool $isActive): void { $this->isActive = $isActive; }
    public function changePeriod(?DateTimeImmutable $periodStart, ?DateTimeImmutable $periodEnd): void
    {
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
    }
    public function changeNote(?string $note): void { $this->note = $note; }
    public function archive(): void
    {
        $this->archivedAt = new DateTimeImmutable();
        $this->isActive = false;
    }
    public function restore(): void
    {
        $this->archivedAt = null;
    }
}
