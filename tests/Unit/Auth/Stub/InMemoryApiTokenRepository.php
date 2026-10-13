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

namespace App\Tests\Unit\Auth\Stub;

use App\Module\Auth\Domain\Entity\ApiToken;
use App\Module\Auth\Domain\Repository\ApiTokenRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function in_array;

/**
 * In-memory репозиторий API-токенов для unit-тестов AuthService: id
 * проставляется через reflection (как это делает Cycle при persist).
 */
final class InMemoryApiTokenRepository implements ApiTokenRepositoryInterface
{
    /** @var list<ApiToken> */
    public array $tokens = [];

    private int $nextId = 1;

    public function findByTokenHash(string $tokenHash): ?ApiToken
    {
        foreach ($this->tokens as $token) {
            if ($token->getTokenHash() === $tokenHash) {
                return $token;
            }
        }

        return null;
    }

    public function save(ApiToken $token): void
    {
        if ($token->getId() === null) {
            (new ReflectionProperty(ApiToken::class, 'id'))->setValue($token, $this->nextId);
            $this->nextId++;
        }

        if (!in_array($token, $this->tokens, true)) {
            $this->tokens[] = $token;
        }
    }

    public function delete(ApiToken $token): void
    {
        $this->tokens = array_values(array_filter(
            $this->tokens,
            static fn(ApiToken $item): bool => $item !== $token,
        ));
    }

    public function deleteAllForUser(int $userId): void
    {
        $this->tokens = array_values(array_filter(
            $this->tokens,
            static fn(ApiToken $item): bool => $item->getUserId() !== $userId,
        ));
    }
}
