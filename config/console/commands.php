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

use App\Console;
use App\Module\SberCorrespondent\Console\SberCorrespondentClearCommand;
use App\Module\SberCorrespondent\Console\SberCorrespondentSyncCommand;
use App\Module\SberStatement\Console\SberStatementSyncCommand;

return [
    'hello' => Console\HelloCommand::class,
    'db:seed' => Console\SeedCommand::class,
    'admin:sync' => Console\AdminSyncCommand::class,
    'user:create' => Console\UserCreateCommand::class,
    'user:seed' => Console\UserSeedCommand::class,
    'sber:sync' => SberStatementSyncCommand::class,
    'sber:correspondents:sync' => SberCorrespondentSyncCommand::class,
    'sber:correspondents:clear' => SberCorrespondentClearCommand::class,
];
