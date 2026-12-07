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

namespace App\Tests\Unit\Crm;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Crm\Application\Service\CrmUserMappingService;
use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Module\Crm\Domain\Entity\CrmUserMapping;
use App\Module\Crm\Domain\Exception\CrmUserMappingException;
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Tests\Support\Crm\FakeAmoConnection;
use App\Tests\Support\Crm\FakeAmoRawEntityRepository;
use App\Tests\Support\Crm\FakeCrmUserMappingRepository;
use App\Tests\Unit\Auth\Stub\InMemoryUserRepository;
use Codeception\Test\Unit;

use function array_map;

final class CrmUserMappingServiceTest extends Unit
{
    private FakeAmoRawEntityRepository $rawEntities;

    private FakeCrmUserMappingRepository $mappings;

    private InMemoryUserRepository $users;

    private CrmUserMappingFakeStorage $storage;

    private CrmUserMappingRbacStub $rbac;

    protected function _before(): void
    {
        $this->rawEntities = new FakeAmoRawEntityRepository();
        $this->mappings = new FakeCrmUserMappingRepository();
        $this->users = new InMemoryUserRepository();
        $this->storage = new CrmUserMappingFakeStorage();
        $this->rbac = new CrmUserMappingRbacStub(['1' => ['admin'], '2' => ['manager']]);

        $admin = new User('admin@finik.local', 'hash');
        $admin->changeProfile('Сергей', 'Демин', null, null);
        $this->users->save($admin);

        $manager = new User('manager@finik.local', 'hash');
        $manager->changeProfile('Иван', 'Петров', 'Сергеевич', null);
        $this->users->save($manager);

        $this->addRawUser(101, 'Мария Иванова', 'maria@example.com');
        $this->addRawUser(102, 'Алексей Смирнов', 'alexey@example.com');
    }

    public function testListMergesRawUsersMappingsAndFinikUsers(): void
    {
        $mapping = new CrmUserMapping('42', 101, 'Мария Иванова', 'maria@example.com', 2);
        $this->mappings->save($mapping);

        $result = $this->service()->listMappings();

        $this->assertCount(2, $result['items']);
        $this->assertSame([101, 102], array_map(
            static fn(array $item): int => $item['amoUserId'],
            $result['items'],
        ));
        $this->assertSame(2, $result['items'][0]['finikUserId']);
        $this->assertSame('Петров Иван Сергеевич', $result['items'][0]['finikUserName']);
        $this->assertSame('manager@finik.local', $result['items'][0]['finikUserEmail']);
        $this->assertNull($result['items'][1]['finikUserId']);
        $this->assertCount(2, $result['users']);
        $this->assertSame('Демин Сергей', $result['users'][0]['name']);
        $this->assertSame(['admin'], $result['users'][0]['roles']);
    }

    public function testListWithoutConnectionReturnsUsersAndEmptyItems(): void
    {
        $result = $this->service(new FakeAmoConnection(null))->listMappings();

        $this->assertSame([], $result['items']);
        $this->assertCount(2, $result['users']);
    }

    public function testSaveMappingCreatesRowWithAmoIdentity(): void
    {
        $result = $this->service()->saveMapping(101, 2);

        $this->assertSame(101, $result['amoUserId']);
        $this->assertSame('Мария Иванова', $result['amoName']);
        $this->assertSame('maria@example.com', $result['amoEmail']);
        $this->assertSame(2, $result['finikUserId']);
        $this->assertSame('Петров Иван Сергеевич', $result['finikUserName']);
        $this->assertNotNull($result['updatedAt']);
        $this->assertCount(1, $this->mappings->items);
        $this->assertSame(2, $this->mappings->items[0]->getFinikUserId());
    }

    public function testSaveMappingUpdatesIdentityAndClearsUser(): void
    {
        $this->service()->saveMapping(101, 2);
        $this->storage->payloads['users/101']['name'] = 'Мария Петрова';

        $result = $this->service()->saveMapping(101, null);

        $this->assertNull($result['finikUserId']);
        $this->assertSame('Мария Петрова', $result['amoName']);
        $this->assertCount(1, $this->mappings->items);
        $this->assertNull($this->mappings->items[0]->getFinikUserId());
    }

    public function testSaveMappingRejectsUnknownAmoUser(): void
    {
        try {
            $this->service()->saveMapping(999, null);
            $this->fail('Expected exception.');
        } catch (CrmUserMappingException $exception) {
            $this->assertSame(404, $exception->getHttpStatus());
        }
    }

    public function testSaveMappingRejectsUnknownFinikUser(): void
    {
        try {
            $this->service()->saveMapping(101, 999);
            $this->fail('Expected exception.');
        } catch (CrmUserMappingException $exception) {
            $this->assertSame(422, $exception->getHttpStatus());
        }
    }

    public function testDeleteMappingReturnsFalseWhenAbsent(): void
    {
        $this->assertFalse($this->service()->deleteMapping(101));
        $this->service()->saveMapping(101, 2);
        $this->assertTrue($this->service()->deleteMapping(101));
        $this->assertSame([], $this->mappings->items);
    }

    private function service(?FakeAmoConnection $connection = null): CrmUserMappingService
    {
        return new CrmUserMappingService(
            $connection ?? new FakeAmoConnection(),
            $this->rawEntities,
            $this->storage,
            $this->mappings,
            $this->users,
            $this->rbac,
        );
    }

    private function addRawUser(int $amoUserId, string $name, string $email): void
    {
        $payload = ['id' => $amoUserId, 'name' => $name, 'email' => $email];
        $path = $this->storage->write('42', 'users', (string) $amoUserId, $payload);
        $this->rawEntities->save(new AmoRawEntity('42', 'users', (string) $amoUserId, $path, 'hash'));
    }
}

final class CrmUserMappingFakeStorage implements AmoRawStorageInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $payloads = [];

    public function write(string $accountId, string $entityType, string $amoId, array $payload): string
    {
        $path = $entityType . '/' . $amoId;
        $this->payloads[$path] = $payload;

        return $path;
    }

    public function read(string $relativePath): array
    {
        return $this->payloads[$relativePath];
    }

    public function exists(string $relativePath): bool
    {
        return isset($this->payloads[$relativePath]);
    }
}

final class CrmUserMappingRbacStub implements RbacServiceInterface
{
    /** @param array<string, list<string>> $roles */
    public function __construct(private readonly array $roles)
    {
    }

    public function sync(): int
    {
        return 0;
    }

    public function getRoles(): array
    {
        return [];
    }

    public function getRole(string $name): array|null
    {
        return null;
    }

    public function getPermissionNames(): array
    {
        return [];
    }

    public function getPermissionsByUser(string $userId): array
    {
        return [];
    }

    public function createRole(
        string $name,
        string $description,
        array $permissions,
        array $walletIds = [],
        array $budgetIds = [],
    ): array {
        throw new \LogicException('not used');
    }

    public function updateRole(
        string $name,
        string|null $description,
        array|null $permissions,
        array|null $walletIds = null,
        array|null $budgetIds = null,
    ): array {
        throw new \LogicException('not used');
    }

    public function deleteRole(string $name): void
    {
    }

    public function assignRole(string $roleName, string $userId): void
    {
    }

    public function revokeRole(string $roleName, string $userId): void
    {
    }

    public function getRolesByUser(string $userId): array
    {
        return $this->roles[$userId] ?? [];
    }

    public function userHasPermission(string $userId, string $permissionName): bool
    {
        return false;
    }

    public function userHasAnyRole(string $userId, array $roles): bool
    {
        return false;
    }

    public function getAllowedResourceIds(string $userId, string $resourceType): array|null
    {
        return null;
    }
}
