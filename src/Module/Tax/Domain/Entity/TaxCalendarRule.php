<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Entity;

use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxPeriodicity;
use App\Shared\Domain\Tax\TaxRegime;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'tax_calendar_rules')]
class TaxCalendarRule
{
    #[Column(type: 'primary')]
    private ?int $id = null;
    #[Column(type: 'string(20)')]
    private string $regime;
    #[Column(type: 'string(20)')]
    private string $kind;
    #[Column(type: 'string(16)')]
    private string $periodicity;
    #[Column(type: 'integer')]
    private int $dueMonthOffset;
    #[Column(type: 'integer')]
    private int $dueDay;
    #[Column(type: 'boolean')]
    private bool $isActive;
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $note;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $profileId = null;

    public function __construct(
        TaxRegime $regime,
        TaxObligationKind $kind,
        TaxPeriodicity $periodicity,
        int $dueMonthOffset = 1,
        int $dueDay = 28,
        bool $isActive = true,
        ?string $note = null,
        ?int $profileId = null,
    ) {
        $this->regime = $regime->value;
        $this->kind = $kind->value;
        $this->periodicity = $periodicity->value;
        $this->dueMonthOffset = $dueMonthOffset;
        $this->dueDay = $dueDay;
        $this->isActive = $isActive;
        $this->note = $note;
        $this->profileId = $profileId;
    }

    public function getId(): ?int { return $this->id; }
    public function getRegime(): TaxRegime { return TaxRegime::from($this->regime); }
    public function getKind(): TaxObligationKind { return TaxObligationKind::from($this->kind); }
    public function getPeriodicity(): TaxPeriodicity { return TaxPeriodicity::from($this->periodicity); }
    public function getDueMonthOffset(): int { return $this->dueMonthOffset; }
    public function getDueDay(): int { return $this->dueDay; }
    public function isActive(): bool { return $this->isActive; }
    public function getNote(): ?string { return $this->note; }
    public function getProfileId(): ?int { return $this->profileId; }
    public function assignProfile(?int $profileId): void { $this->profileId = $profileId; }
    public function change(int $dueMonthOffset, int $dueDay, bool $isActive): void
    {
        $this->dueMonthOffset = $dueMonthOffset;
        $this->dueDay = max(1, min(31, $dueDay));
        $this->isActive = $isActive;
    }
}
