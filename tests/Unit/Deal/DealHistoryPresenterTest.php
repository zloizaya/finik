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

namespace App\Tests\Unit\Deal;

use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Api\Presenter\DealHistoryPresenter;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use Codeception\Test\Unit;

/**
 * История сделки: идентификатор пользователя из аудита приходит строкой,
 * а RBAC-сервис принимает string. Регрессия на TypeError при `?tab=history`.
 */
final class DealHistoryPresenterTest extends Unit
{
    public function testCastsUserIdToStringForRolesLookup(): void
    {
        $user = new User('manager@finik.local', 'hash');
        $user->changeProfile('Иван', 'Петров', null, null);

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->with(1)->willReturn($user);

        $rbac = $this->createMock(RbacServiceInterface::class);
        $rbac->expects($this->once())
            ->method('getRolesByUser')
            ->with('1')
            ->willReturn(['manager']);

        $presenter = new DealHistoryPresenter(
            $users,
            $rbac,
            $this->createMock(DealPipelineRepositoryInterface::class),
            $this->createMock(DealStageRepositoryInterface::class),
            $this->createMock(DealTypeRepositoryInterface::class),
            $this->createMock(DealTagRepositoryInterface::class),
            $this->createMock(CounterpartyRepositoryInterface::class),
            $this->createMock(ContactRepositoryInterface::class),
            $this->createMock(ProjectRepositoryInterface::class),
            $this->createMock(ContractRepositoryInterface::class),
        );

        $log = new AuditLog('deal', '2', 'update', '1', [
            'responsibleId' => ['old' => null, 'new' => 1],
        ]);

        $result = $presenter->presentMany([$log]);

        $this->assertCount(1, $result);
        $this->assertSame('Петров Иван', $result[0]['userName']);
        $this->assertSame(['manager'], $result[0]['userRoles']);
        $this->assertSame(
            ['responsibleId' => ['old' => null, 'new' => 'Петров Иван']],
            $result[0]['labels'],
        );
    }
}
