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

namespace App\Tests\Unit\CrmAutomation;

use Codeception\Test\Unit;

use function dirname;
use function file_get_contents;

/**
 * Структура миграции: все таблицы, ключи и обратимость.
 */
final class MigrationSchemaTest extends Unit
{
    /**
     * @var list<string>
     */
    private const TABLES = [
        'crm_automation_rule',
        'crm_automation_action_type',
        'crm_automation_log',
        'crm_automation_run_once',
        'crm_automation_draft',
        'crm_automation_webhook_delivery',
    ];

    public function testMigrationCreatesAllTablesAndDropsThemOnRollback(): void
    {
        $migration = file_get_contents(
            dirname(__DIR__, 3) . '/src/Module/CrmAutomation/Migration/20261201.120000_0_default_create_crm_automation.php',
        );
        self::assertNotFalse($migration);

        foreach (self::TABLES as $table) {
            self::assertStringContainsString('CREATE TABLE public.' . $table, $migration, $table);
            self::assertStringContainsString('DROP TABLE IF EXISTS public.' . $table, $migration, $table);
        }
    }

    public function testRequiredConstraintsAndIndexesExist(): void
    {
        $migration = file_get_contents(
            dirname(__DIR__, 3) . '/src/Module/CrmAutomation/Migration/20261201.120000_0_default_create_crm_automation.php',
        );
        self::assertNotFalse($migration);

        // Имя правила уникально без учёта регистра только среди неудалённых.
        self::assertStringContainsString(
            'CREATE UNIQUE INDEX crm_automation_rule_unique_name ON public.crm_automation_rule USING btree (lower((name)::text)) WHERE (deleted_at IS NULL)',
            $migration,
        );
        // runOnce защищён уникальным индексом.
        self::assertStringContainsString(
            'CREATE UNIQUE INDEX crm_automation_run_once_unique_rule_entity ON public.crm_automation_run_once USING btree (rule_id, entity, entity_id)',
            $migration,
        );
        // Обязательная ссылка на правило — каскад; необязательные — SET NULL.
        self::assertStringContainsString(
            'REFERENCES public.crm_automation_rule(id) ON UPDATE CASCADE ON DELETE CASCADE',
            $migration,
        );
        self::assertStringContainsString(
            'REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL',
            $migration,
        );
        self::assertStringContainsString(
            'REFERENCES public.jobs(id) ON UPDATE CASCADE ON DELETE SET NULL',
            $migration,
        );
    }
}
