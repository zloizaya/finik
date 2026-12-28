<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Infrastructure\Repository;

use App\Module\Wazzup\Domain\Entity\WazzupMessageMap;
use App\Module\Wazzup\Domain\Repository\WazzupMessageMapRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleWazzupMessageMapRepository extends AbstractCycleRepository implements WazzupMessageMapRepositoryInterface
{
    protected function entityClass(): string
    {
        return WazzupMessageMap::class;
    }

    public function findByCrmMessageId(string $crmMessageId): ?WazzupMessageMap
    {
        $map = $this->repository()->select()->where('crm_message_id', $crmMessageId)->fetchOne();

        return $map instanceof WazzupMessageMap ? $map : null;
    }

    public function findByWazzupMessageId(string $wazzupMessageId): ?WazzupMessageMap
    {
        $map = $this->repository()->select()->where('wazzup_message_id', $wazzupMessageId)->fetchOne();

        return $map instanceof WazzupMessageMap ? $map : null;
    }

    public function save(WazzupMessageMap $map): void
    {
        $this->persist($map);
    }
}
