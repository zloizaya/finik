<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Entity;

use App\Module\Tax\Domain\Enum\TaxRegime;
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

    /** Юрлицо, к которому относится профиль (Этап N4: профиль — на юрлицо). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    private DateTimeImmutable $createdAt;

    public function __construct(
        TaxRegime $regime,
        ?int $rate = null,
        ?string $region = null,
        bool $isActive = true,
        ?int $legalEntityId = null,
    ) {
        $this->regime = $regime->value;
        $this->rate = $rate;
        $this->region = $region;
        $this->isActive = $isActive;
        $this->legalEntityId = $legalEntityId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getRegime(): TaxRegime { return TaxRegime::from($this->regime); }
    public function getRate(): ?int { return $this->rate; }
    public function getRegion(): ?string { return $this->region; }
    public function isActive(): bool { return $this->isActive; }
    public function getLegalEntityId(): ?int { return $this->legalEntityId; }
    public function changeLegalEntity(?int $legalEntityId): void { $this->legalEntityId = $legalEntityId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
}
