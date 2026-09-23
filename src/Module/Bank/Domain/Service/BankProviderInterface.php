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

namespace App\Module\Bank\Domain\Service;

use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use DateTimeImmutable;

/**
 * Контракт банковского провайдера (Сбер, тестовый Stub и будущие интеграции).
 *
 * Методы выписки возвращают ленивые iterable-коллекции: пагинация скрыта
 * внутри провайдера (генератор перелистывает страницы по мере потребления).
 */
interface BankProviderInterface
{
    public function getCode(): string;

    public function getDisplayName(): string;

    /**
     * Описание полей подключения для UI формы.
     *
     * @return list<BankSettingField>
     */
    public function getSettingFields(): array;

    /**
     * Получение access-токена (для Sber — refresh-поток или заранее выданный токен).
     *
     * @throws BankAuthenticationException
     */
    public function authenticate(BankCredentials $credentials): BankAccessToken;

    /**
     * Операции выписки за одну дату (все страницы пагинации).
     *
     * @return iterable<BankOperationDto>
     */
    public function fetchStatement(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountNumber,
        DateTimeImmutable $statementDate,
    ): iterable;

    /**
     * Инкрементальные изменения выписки с момента lastModifyDate (ISO 8601) или полная история.
     *
     * @return iterable<BankOperationDto>
     */
    public function fetchIncrement(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountNumber,
        ?string $lastModifyDate = null,
    ): iterable;

    /**
     * Справочник контрагентов.
     *
     * @return iterable<BankCorrespondentDto>
     */
    public function fetchCorrespondents(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
    ): iterable;
}