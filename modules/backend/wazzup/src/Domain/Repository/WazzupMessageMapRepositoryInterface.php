<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Domain\Repository;

use App\Module\Wazzup\Domain\Entity\WazzupMessageMap;

interface WazzupMessageMapRepositoryInterface
{
    public function findByCrmMessageId(string $crmMessageId): ?WazzupMessageMap;

    public function findByWazzupMessageId(string $wazzupMessageId): ?WazzupMessageMap;

    public function save(WazzupMessageMap $map): void;
}
