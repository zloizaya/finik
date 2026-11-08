<?php

declare(strict_types=1);

namespace App\Tests\Unit\Rbac;

use App\Module\Rbac\Application\Service\RbacService;
use Codeception\Test\Unit;
use ReflectionClass;

final class RbacRouteAccessTest extends Unit
{
    public function testCalendarRulesAreAdminOnly(): void
    {
        $roles = (new ReflectionClass(RbacService::class))->getConstant('DEFAULT_ROLES');
        $this->assertIsArray($roles);
        $this->assertSame([], $roles['admin']['route_prefixes']);
        $this->assertNotContains('calendar-rule', $roles['accountant']['route_prefixes']);
        $this->assertNotContains('calendar-rule/index', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('calendar-rule/update', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('calendar-rule', $roles['manager']['route_prefixes']);
    }

    public function testAccountantKeepsTaxCalendarAccess(): void
    {
        $roles = (new ReflectionClass(RbacService::class))->getConstant('DEFAULT_ROLES');
        $this->assertContains('tax', $roles['accountant']['route_prefixes']);
    }
}
