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

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Domain\Service\BankCredentials;
use Codeception\Test\Unit;

final class BankCredentialsTest extends Unit
{
    public function testFromArrayKeepsOnlyStringValues(): void
    {
        $credentials = BankCredentials::fromArray([
            'client_id' => 'abc',
            'number' => 123,
            'flag' => true,
            'missing' => null,
        ]);

        $this->assertSame('abc', $credentials->get('client_id'));
        $this->assertNull($credentials->get('number'));
        $this->assertNull($credentials->get('flag'));
        $this->assertNull($credentials->get('missing'));
    }

    public function testGetReturnsValueOrNull(): void
    {
        $credentials = BankCredentials::fromArray(['client_id' => 'abc']);

        $this->assertSame('abc', $credentials->get('client_id'));
        $this->assertNull($credentials->get('missing'));
    }
}