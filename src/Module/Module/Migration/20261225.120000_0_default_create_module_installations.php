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

namespace App\Module\Module\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Module: реестр установленных пакетов модулей.
 */
class OrmDefaultCreateModuleInstallations extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(
            <<<'SQL'
            CREATE TABLE public.module_installations (
                module_key varchar(64) NOT NULL,
                package_name varchar(191) NOT NULL,
                version varchar(64) NULL,
                ref varchar(128) NULL,
                enabled boolean DEFAULT true NOT NULL,
                manifest_hash varchar(64) NULL,
                installed_at timestamp(0) without time zone DEFAULT now() NOT NULL,
                last_deployed_at timestamp(0) without time zone NULL,
                updated_at timestamp(0) without time zone DEFAULT now() NOT NULL,
                CONSTRAINT module_installations_pkey PRIMARY KEY (module_key)
            )
            SQL,
        );
    }

    public function down(): void
    {
        $this->database()->execute('DROP TABLE public.module_installations');
    }
}
