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

namespace App\Tests\Support\Helper;

use Codeception\Module;
use Codeception\TestInterface;

use function json_decode;

final class Auth extends Module
{
    private const EMAIL = 'admin@finik.local';
    private const PASSWORD = 'secret123';
    private const TOKEN_URL = '/auth/tokens';

    /** @var string|null */
    private ?string $token = null;

    public function _before(TestInterface $test): void
    {
        $rest = $this->getModule('REST');
        $rest->haveHttpHeader('Content-Type', 'application/json');
        $rest->sendPost(self::TOKEN_URL, [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

        $response = json_decode($rest->grabResponse(), true);
        $this->token = $response['data']['token'] ?? null;

        if ($this->token === null) {
            throw new \RuntimeException('Unable to obtain auth token for API tests.');
        }

        $rest->amBearerAuthenticated($this->token);
    }
}