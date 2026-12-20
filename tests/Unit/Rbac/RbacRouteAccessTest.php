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

    public function testPayrollPolicyAndCalendarPermissions(): void
    {
        $roles = (new ReflectionClass(RbacService::class))->getConstant('DEFAULT_ROLES');
        $this->assertIsArray($roles);
        $this->assertContains('payroll', $roles['accountant']['route_prefixes']);
        $this->assertContains('payroll-policy/index', $roles['accountant']['routes'] ?? []);
        $this->assertContains('payroll-policy/current', $roles['accountant']['routes'] ?? []);
        $this->assertContains('payroll-calendar/view', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('payroll-policy/create', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('payroll-policy/update', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('payroll-calendar/update', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('payroll-calendar/bulk', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('payroll-calendar/reset', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('payroll-calendar/sync', $roles['accountant']['routes'] ?? []);
        $this->assertNotContains('payroll-calendar/source-preview', $roles['accountant']['routes'] ?? []);

        $this->assertNotContains('payroll', $roles['manager']['route_prefixes']);
        $managerRoutes = $roles['manager']['routes'] ?? [];
        $this->assertContains('payroll-calendar/view', $managerRoutes);
        $this->assertContains('payroll-calendar/update', $managerRoutes);
        $this->assertContains('payroll-calendar/bulk', $managerRoutes);
        $this->assertContains('payroll-calendar/reset', $managerRoutes);
        $this->assertContains('payroll-calendar/sync', $managerRoutes);
        $this->assertNotContains('payroll-calendar/source-preview', $managerRoutes);
        $this->assertNotContains('payroll/index', $managerRoutes);
        $this->assertNotContains('payroll-policy/index', $managerRoutes);
        $this->assertNotContains('payroll/profile/view', $managerRoutes);
        $payrollCalendarRoutes = array_values(array_filter(
            $managerRoutes,
            static fn(string $route): bool => str_starts_with($route, 'payroll-calendar/'),
        ));
        sort($payrollCalendarRoutes);
        $this->assertSame([
            'payroll-calendar/bulk',
            'payroll-calendar/reset',
            'payroll-calendar/sync',
            'payroll-calendar/update',
            'payroll-calendar/view',
        ], $payrollCalendarRoutes);
        $managerPayrollRoutes = array_values(array_filter(
            $managerRoutes,
            static fn(string $route): bool => str_starts_with($route, 'payroll'),
        ));
        sort($managerPayrollRoutes);
        $this->assertSame($payrollCalendarRoutes, $managerPayrollRoutes);
    }
}
