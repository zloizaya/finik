<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Entity;

use App\Module\Tax\Domain\Enum\TaxRegime;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

#[Entity(table: 'tax_profiles')]
#[Index(['regime', 'is_active'])]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class TaxProfile
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'enum', enum: TaxRegime::class)]
    private TaxRegime $regime;

    #[Column(type: 'integer', nullable: true)]
    private ?int $rate = null;

    #[Column(type: 'string', length: 20, nullable: true)]
    private ?string $region = null;

    #[Column(type: 'boolean', default: true)]
    private bool $isActive = true;

    private DateTimeImmutable $createdAt;

    public function __construct(TaxRegime $regime, ?int $rate = null, ?string $region = null, bool $isActive = true)
    {
        $this->regime = $regime;
        $this->rate = $rate;
        $this->region = $region;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getRegime(): TaxRegime { return $this->regime; }
    public function getRate(): ?int { return $this->rate; }
    public function getRegion(): ?string { return $this->region; }
    public function isActive(): bool { return $this->isActive; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
}
