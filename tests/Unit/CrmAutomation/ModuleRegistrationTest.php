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

use App\Module\Module\Application\Service\ModuleRegistry;
use Codeception\Test\Unit;

use function array_key_exists;
use function dirname;
use function file_get_contents;
use function preg_match_all;
use function sprintf;
use function str_starts_with;

/**
 * Регистрация модуля `crm-automation` и привязка всех его маршрутов.
 *
 * Ключевой инвариант: имена маршрутов начинаются с `crm-automation/`, поэтому
 * выключение модуля блокирует все endpoints и не задевает существующий `crm/*`.
 */
final class ModuleRegistrationTest extends Unit
{
    /** @var array<string, array<string, mixed>> */
    private array $definitions;

    protected function _before(): void
    {
        /** @var array<string, array<string, mixed>> $definitions */
        $definitions = require dirname(__DIR__, 3) . '/config/common/modules.php';
        $this->definitions = $definitions;
    }

    public function testModuleIsRegisteredWithRoutesAndSoftDependencies(): void
    {
        $this->assertArrayHasKey('crm-automation', $this->definitions);

        $module = $this->definitions['crm-automation'];
        $this->assertSame('crm-automation', $module['key']);
        $this->assertFalse($module['core']);
        $this->assertSame(['crm-automation'], $module['routePrefixes']);
        $this->assertSame(['CrmAutomation'], $module['backendModules']);
        $this->assertSame(['crm-automation'], $module['frontendFeatures']);

        foreach ([
            'crm',
            'invoice',
            'contract',
            'counterparty',
            'payment-schedule',
            'notification',
            'task',
            'document-template',
            'document',
            'attachment',
            'payment-request',
        ] as $dependency) {
            $this->assertContains($dependency, $module['softDeps']);
        }
    }

    public function testRouteNamesAreOwnedByNewModuleNotByCrm(): void
    {
        $registry = new ModuleRegistry($this->definitions);

        $routeNames = [
            'crm-automation/rule-index',
            'crm-automation/rule-create',
            'crm-automation/rule-view',
            'crm-automation/rule-update',
            'crm-automation/rule-delete',
            'crm-automation/rule-activate',
            'crm-automation/rule-deactivate',
            'crm-automation/rule-test',
            'crm-automation/rule-reorder',
            'crm-automation/rule-duplicate',
            'crm-automation/rule-run',
            'crm-automation/action-type-index',
            'crm-automation/sync',
            'crm-automation/meta',
            'crm-automation/log-index',
            'crm-automation/log-view',
            'crm-automation/draft-view',
            'crm-automation/draft-save',
            'crm-automation/draft-delete',
            'crm-automation/template-index',
        ];

        foreach ($routeNames as $routeName) {
            $this->assertSame(
                'crm-automation',
                $registry->keyForRoute($routeName),
                sprintf('Route "%s" must belong to crm-automation.', $routeName),
            );
        }

        $this->assertSame('crm', $registry->keyForRoute('crm/events'));
    }

    public function testEveryCrmAutomationUrlUsesModuleRouteName(): void
    {
        $routesFile = dirname(__DIR__, 3) . '/config/common/routes.php';
        $content = file_get_contents($routesFile);
        $this->assertNotFalse($content);

        $matched = preg_match_all(
            "/Route::(?:get|post|put|patch|delete)\\('([^']*crm\\/automation[^']*)'\\)(.*?)->name\\('([^']+)'\\)/s",
            $content,
            $matches,
            PREG_SET_ORDER,
        );
        $this->assertNotFalse($matched);
        $this->assertGreaterThanOrEqual(19, $matched);

        $registry = new ModuleRegistry($this->definitions);

        foreach ($matches as $match) {
            $url = $match[1];
            $routeName = $match[3];

            $this->assertTrue(
                str_starts_with($routeName, 'crm-automation/'),
                sprintf('URL "%s" must be named with crm-automation/ prefix, got "%s".', $url, $routeName),
            );
            $this->assertSame('crm-automation', $registry->keyForRoute($routeName));
        }
    }

    public function testModuleRegistrationIsNotAccidentallyRemoved(): void
    {
        $this->assertTrue(array_key_exists('crm-automation', $this->definitions));
    }
}
