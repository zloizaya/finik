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

namespace App\Module\Bizon365\Infrastructure\Repository;

use App\Module\Bizon365\Domain\Entity\Bizon365Settings;
use App\Module\Bizon365\Domain\Repository\Bizon365SettingsRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleBizon365SettingsRepository extends AbstractCycleRepository implements Bizon365SettingsRepositoryInterface
{
    protected function entityClass(): string
    {
        return Bizon365Settings::class;
    }

    public function find(): ?Bizon365Settings
    {
        $settings = $this->repository()
            ->select()
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $settings instanceof Bizon365Settings ? $settings : null;
    }

    public function save(Bizon365Settings $settings): void
    {
        $this->persist($settings);
    }
}
