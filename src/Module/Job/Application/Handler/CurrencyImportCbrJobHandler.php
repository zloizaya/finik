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

namespace App\Module\Job\Application\Handler;

use App\Module\Currency\Domain\Exception\CurrencyImportFailedException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Импорт курсов валют ЦБ РФ.
 *
 * Payload: `{date: 'Y-m-d'}` (необязательно — сегодня, UTC). Идемпотентно:
 * повторный импорт за ту же дату обновляет существующие строки.
 */
#[\App\Shared\Module\RequiresModule('currency')]
final readonly class CurrencyImportCbrJobHandler implements JobHandlerInterface
{
    public function __construct(
        private CurrencyServiceInterface $currencyService,
    ) {
    }

    public function getType(): JobType
    {
        return JobType::CurrencyImportCbr;
    }

    public function handle(array $payload): array
    {
        $rawDate = $payload['date'] ?? null;
        $date = new DateTimeImmutable('today', new DateTimeZone('UTC'));

        if (is_string($rawDate) && $rawDate !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate, new DateTimeZone('UTC'));

            if ($parsed === false) {
                throw new InvalidArgumentException('Payload key "date" must be a Y-m-d date.');
            }

            $date = $parsed;
        }

        try {
            $result = $this->currencyService->importCbrRates($date);
        } catch (CurrencyImportFailedException $exception) {
            throw new InvalidArgumentException(
                'CBR rates import failed: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }

        return $result;
    }
}
