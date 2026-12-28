<?php

declare(strict_types=1);

namespace App\Module\Tax\Infrastructure\Repository;

use App\Module\Tax\Domain\Entity\TaxCalendarRule;
use App\Shared\Domain\Tax\TaxRegime;
use App\Module\Tax\Domain\Repository\TaxCalendarRuleRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleTaxCalendarRuleRepository extends AbstractCycleRepository implements TaxCalendarRuleRepositoryInterface
{
    protected function entityClass(): string
    {
        return TaxCalendarRule::class;
    }

    public function findById(int $id): ?TaxCalendarRule
    {
        /** @var TaxCalendarRule|null $item */
        $item = $this->repository()->select()->where('id', $id)->fetchOne();

        return $item;
    }

    public function findByRegime(TaxRegime $regime): array
    {
        /** @var list<TaxCalendarRule> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('regime', $regime->value)->where('isActive', true)->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $items;
    }

    public function findAll(): array
    {
        /** @var list<TaxCalendarRule> $items */
        $items = iterator_to_array($this->repository()->select()->orderBy('regime', 'ASC')->orderBy('id', 'ASC')->fetchAll(), false);

        return $items;
    }

    public function existsByProfileId(int $profileId): bool
    {
        return $this->repository()->select()
            ->where('profile_id', $profileId)
            ->limit(1)
            ->fetchOne() instanceof TaxCalendarRule;
    }

    public function save(TaxCalendarRule $rule): void
    {
        $this->persist($rule);
    }
}
