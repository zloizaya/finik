<?php

declare(strict_types=1);

namespace App\Tests\Unit\Rbac;

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityAccessServiceInterface;
use App\Module\Project\Domain\Service\ProjectAccessServiceInterface;
use App\Module\Rbac\Application\Service\RbacService;
use App\Module\Rbac\Domain\Repository\RoleObjectScopeRepositoryInterface;
use Codeception\Test\Unit;
use Yiisoft\Rbac\ItemsStorageInterface;
use Yiisoft\Rbac\ManagerInterface;
use Yiisoft\Rbac\Role;
use Yiisoft\Router\RouteCollectionInterface;

use function array_column;

final class RbacServiceRolesTest extends Unit
{
    public function testSystemRolesAreNotDuplicatedAsCustom(): void
    {
        $admin = (new Role('admin'))->withDescription('Full access to all resources.');
        $auditor = (new Role('auditor'))->withDescription('Read-only access.');

        $manager = $this->createMock(ManagerInterface::class);
        $manager->method('getRole')->willReturnCallback(
            static fn(string $name): Role|null => match ($name) {
                'admin' => $admin,
                'auditor' => $auditor,
                default => null,
            },
        );
        $manager->method('getPermissionsByRoleName')->willReturn([]);
        $manager->method('getUserIdsByRoleName')->willReturn([]);

        $itemsStorage = $this->createMock(ItemsStorageInterface::class);
        $itemsStorage->method('getRoles')->willReturn([
            'admin' => $admin,
            'auditor' => $auditor,
        ]);

        $scopeRepository = $this->createMock(RoleObjectScopeRepositoryInterface::class);
        $scopeRepository->method('findResourceIds')->willReturn([]);

        $service = new RbacService(
            $manager,
            $this->createMock(RouteCollectionInterface::class),
            $itemsStorage,
            $scopeRepository,
            $this->createMock(ProjectAccessServiceInterface::class),
            $this->createMock(LegalEntityAccessServiceInterface::class),
            $this->createMock(AuditServiceInterface::class),
        );

        $roles = $service->getRoles();

        self::assertSame(['admin', 'auditor'], array_column($roles, 'name'));
    }
}
