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

namespace App\Module\Crm\Infrastructure\Amo;

use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Shared\Amo\Domain\Service\AmoReadApiFactoryInterface;
use App\Shared\Amo\Domain\Service\AmoReadApiInterface;

final readonly class AmoSdkReadApiFactory implements AmoReadApiFactoryInterface
{
    public function __construct(private AmoConnectionServiceInterface $connection) {}

    public function create(): AmoReadApiInterface
    {
        $state = $this->connection->getState();
        if (!$state->configured || $state->subdomain === null) {
            throw AmoConnectionException::notConfigured();
        }

        $token = $this->connection->getAccessToken();
        if ($token === null) {
            throw AmoConnectionException::invalidToken();
        }

        return $this->createFor($state->subdomain, $token);
    }

    public function createFor(string $subdomain, string $accessToken): AmoReadApiInterface
    {
        return new AmoSdkReadApi($subdomain, $accessToken);
    }
}
