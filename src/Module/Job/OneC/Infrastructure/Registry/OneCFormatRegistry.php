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

namespace App\Module\Job\OneC\Infrastructure\Registry;

use App\Module\Job\OneC\Domain\Service\OneCFormatRegistry as OneCFormatRegistryInterface;

final class OneCFormatRegistry implements OneCFormatRegistryInterface
{
    public const FORMAT_ENTERPRISE_DATA = 'enterprise-data';
    public const FORMAT_CLIENT_BANK = 'client-bank';
    public const FORMAT_COMMERCE_ML = 'commerce-ml';
    public const FORMAT_DEALS = 'deals';
    public const FORMAT_ACCOUNTING = 'accounting';

    private const FORMATS = [
        self::FORMAT_COMMERCE_ML,
        self::FORMAT_ENTERPRISE_DATA,
        self::FORMAT_CLIENT_BANK,
        self::FORMAT_DEALS,
        self::FORMAT_ACCOUNTING,
    ];

    public function has(string $format): bool
    {
        return in_array($format, self::FORMATS, true);
    }

    /**
     * @return list<string>
     */
    public function formats(): array
    {
        return self::FORMATS;
    }
}
