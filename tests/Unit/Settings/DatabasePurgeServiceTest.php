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

namespace App\Tests\Unit\Settings;

use App\Module\Settings\Application\Service\DatabasePurgeService;
use App\Module\Settings\Domain\Exception\DatabasePurgeException;
use App\Module\Settings\Domain\Service\DatabasePurgeServiceInterface;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;
use RuntimeException;

use function trim;

final class DatabasePurgeServiceTest extends Unit
{
    public function testInvalidConfirmationIsRejectedBeforeDatabaseAccess(): void
    {
        $database = $this->createMock(DatabaseInterface::class);
        $database->expects($this->never())->method('transaction');

        $service = new DatabasePurgeService($database);

        try {
            $service->purge('удалить');
            $this->fail('Expected invalid confirmation exception.');
        } catch (DatabasePurgeException $e) {
            $this->assertSame(422, $e->getCode());
        }
    }

    public function testConfirmationIsTrimmed(): void
    {
        $database = $this->createMock(DatabaseInterface::class);
        $database->expects($this->once())
            ->method('transaction')
            ->willThrowException(new RuntimeException('transaction started'));

        $service = new DatabasePurgeService($database);

        try {
            $service->purge('  ' . DatabasePurgeServiceInterface::CONFIRMATION_PHRASE . '  ');
            $this->fail('Expected sentinel exception from transaction.');
        } catch (RuntimeException $e) {
            $this->assertSame('transaction started', $e->getMessage());
        }
    }

    public function testConfirmationPhraseIsStable(): void
    {
        $this->assertSame('УДАЛИТЬ ВСЕ ДАННЫЕ', trim(DatabasePurgeServiceInterface::CONFIRMATION_PHRASE));
    }
}
