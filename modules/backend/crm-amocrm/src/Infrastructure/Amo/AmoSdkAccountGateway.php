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

use AmoCRM\Client\AmoCRMApiClient;
use AmoCRM\Client\LongLivedAccessToken;
use AmoCRM\Exceptions\AmoCRMApiException;
use AmoCRM\Exceptions\AmoCRMoAuthApiException;
use AmoCRM\Models\AccountModel;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Service\AmoAccountGatewayInterface;
use App\Module\Crm\Domain\ValueObject\AmoAccountInfo;
use Throwable;

/**
 * Проверка долгоживущего токена через официальный SDK amoCRM.
 *
 * Запрос строго read-only: `account()->getCurrent()`. Никаких изменений в
 * amoCRM этот шлюз не выполняет.
 */
final readonly class AmoSdkAccountGateway implements AmoAccountGatewayInterface
{
    private const USER_AGENT = 'Finik amoCRM migration';

    public function getAccount(string $subdomain, string $accessToken): AmoAccountInfo
    {
        try {
            $client = new AmoCRMApiClient();
            $client
                ->setAccessToken(new LongLivedAccessToken($accessToken))
                ->setAccountBaseDomain(AmoDomain::base($subdomain))
                ->setUserAgent(self::USER_AGENT);

            $account = $client->account()->getCurrent();
            /** @psalm-suppress RedundantConditionGivenDocblockType SDK annotates getCurrent() as BaseApiCollection|null. */
            if (!$account instanceof AccountModel) {
                throw AmoConnectionException::unavailable();
            }

            return new AmoAccountInfo(
                accountId: $account->getId(),
                name: $account->getName(),
                subdomain: $account->getSubdomain() !== '' ? $account->getSubdomain() : $subdomain,
            );
        } catch (AmoCRMoAuthApiException $exception) {
            if ($exception->getErrorCode() === 401) {
                throw AmoConnectionException::invalidToken();
            }
            if ($exception->getErrorCode() === 0) {
                throw AmoConnectionException::unavailable();
            }

            throw AmoConnectionException::apiError($exception->getErrorCode(), $exception->getDescription());
        } catch (AmoCRMApiException $exception) {
            if ($exception->getErrorCode() === 401) {
                throw AmoConnectionException::invalidToken();
            }
            if ($exception->getErrorCode() === 0) {
                throw AmoConnectionException::unavailable();
            }

            throw AmoConnectionException::apiError($exception->getErrorCode(), $exception->getDescription());
        } catch (AmoConnectionException $exception) {
            throw $exception;
        } catch (Throwable) {
            // Текст ошибки SDK может содержать URL/заголовки — наружу не отдаём.
            throw AmoConnectionException::unavailable();
        }
    }
}
