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

namespace App\Module\Bot\Domain\ValueObject;

/**
 * Разобранное сообщение бота (результат {@see \App\Module\Bot\Application\Service\CommandParser}).
 *
 * Для команд (`/start`, `/balance`, …) заполняются только `kind` и `arguments`.
 * Для свободного текста — `amount`, `transactionType`, `description` и явные
 * параметры `/категория`, `/кошелёк`, `/проект`, `/дата`.
 */
final readonly class ParsedCommand
{
    public const KIND_COMMAND = 'command';
    public const KIND_TRANSACTION = 'transaction';

    /**
     * @param string $kind {@see self::KIND_COMMAND} либо {@see self::KIND_TRANSACTION}
     * @param string $command команда без слеша (`start`, `link`, `balance`, …)
     * @param list<string> $arguments аргументы команды
     * @param int|null $amount сумма в копейках
     * @param string|null $transactionType тип операции (`income`/`expense`)
     * @param string|null $description описание операции
     * @param string|null $categoryName категория по имени (`/категория Транспорт`)
     * @param string|null $walletName кошелёк по имени (`/кошелёк Сбер`)
     * @param string|null $projectName проект по имени (`/проект Ремонт`)
     * @param string|null $date дата операции `Y-m-d` (`/дата 2026-10-01`)
     */
    public function __construct(
        public string $kind,
        public string $command = '',
        public array $arguments = [],
        public ?int $amount = null,
        public ?string $transactionType = null,
        public ?string $description = null,
        public ?string $categoryName = null,
        public ?string $walletName = null,
        public ?string $projectName = null,
        public ?string $date = null,
    ) {
    }

    /**
     * @param list<string> $arguments
     */
    public static function command(string $command, array $arguments = []): self
    {
        return new self(self::KIND_COMMAND, $command, $arguments);
    }

    public function isCommand(): bool
    {
        return $this->kind === self::KIND_COMMAND;
    }

    public function isTransaction(): bool
    {
        return $this->kind === self::KIND_TRANSACTION;
    }
}