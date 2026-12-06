<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\Deal;

/**
 * Область видимости сделок для текущего пользователя.
 *
 * Настройка `crm.managers_see_only_own_deals` ограничивает роль manager
 * сделками, где он ответственный. Admin и остальные роли видят все сделки.
 */
interface DealAccessServiceInterface
{
    /**
     * ID ответственного, которым нужно ограничить выборку, или null —
     * ограничения нет (admin, другие роли, настройка выключена).
     */
    public function restrictedResponsibleId(): ?int;

    /**
     * Может ли текущий пользователь открыть/изменить сделку.
     */
    public function canAccess(Deal $deal): bool;
}
