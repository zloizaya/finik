<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\CrmAutomation\Infrastructure\Repository;

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationWebhookDelivery;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationWebhookDeliveryRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleCrmAutomationWebhookDeliveryRepository extends AbstractCycleRepository implements CrmAutomationWebhookDeliveryRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmAutomationWebhookDelivery::class;
    }

    public function findById(int $id): ?CrmAutomationWebhookDelivery
    {
        /** @var CrmAutomationWebhookDelivery|null $delivery */
        $delivery = $this->repository()->select()->where('id', $id)->fetchOne();

        return $delivery;
    }

    public function findByLogId(int $logId): array
    {
        /** @var Select<CrmAutomationWebhookDelivery> $query */
        $query = $this->repository()
            ->select()
            ->where('logId', $logId)
            ->orderBy('id');

        /** @var list<CrmAutomationWebhookDelivery> $items */
        $items = iterator_to_array($query->fetchAll(), false);

        return $items;
    }

    public function save(CrmAutomationWebhookDelivery $delivery): void
    {
        $this->persist($delivery);
    }
}
