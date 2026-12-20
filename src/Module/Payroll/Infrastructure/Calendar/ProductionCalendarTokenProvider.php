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

namespace App\Module\Payroll\Infrastructure\Calendar;

use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;

use function getenv;
use function trim;

/**
 * Токен production-calendar.ru: переменная окружения `PRODUCTION_CALENDAR_TOKEN`
 * имеет приоритет, затем настройка `payroll.calendar.production_calendar_token`
 * в таблице settings (может задаваться администратором без редеплоя).
 */
final readonly class ProductionCalendarTokenProvider
{
    public const ENV_KEY = 'PRODUCTION_CALENDAR_TOKEN';
    public const SETTING_KEY = 'payroll.calendar.production_calendar_token';

    public function __construct(
        private SettingRepositoryInterface $settings,
    ) {
    }

    public function getToken(): ?string
    {
        $env = getenv(self::ENV_KEY);
        if ($env !== false && trim($env) !== '') {
            return trim($env);
        }

        $setting = $this->settings->findByKey(self::SETTING_KEY);
        if ($setting !== null) {
            $value = trim($setting->getValue());
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}
