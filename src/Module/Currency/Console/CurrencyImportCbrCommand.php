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

namespace App\Module\Currency\Console;

use App\Module\Currency\Domain\Exception\CurrencyImportFailedException;
use App\Module\Currency\Domain\Exception\CurrencyValidationException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Импорт курсов валют ЦБ РФ: `php ./yii currency:import-cbr [date]`.
 *
 * Без аргумента — курсы на сегодня. Идемпотентно: повторный импорт за ту же дату
 * обновляет существующие строки.
 */
#[AsCommand(
    name: 'currency:import-cbr',
    description: 'Import currency rates from the Central Bank of Russia (idempotent)',
)]
final class CurrencyImportCbrCommand extends Command
{
    public function __construct(
        private readonly CurrencyServiceInterface $currencyService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'date',
            InputArgument::OPTIONAL,
            'Rate date (Y-m-d, default: today)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rawDate = $input->getArgument('date');
        $date = new DateTimeImmutable('today', new DateTimeZone('UTC'));

        if (is_string($rawDate) && $rawDate !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate, new DateTimeZone('UTC'));
            if ($parsed === false) {
                $output->writeln('<error>Invalid date. Expected Y-m-d.</error>');
                return Command::FAILURE;
            }
            $date = $parsed;
        }

        try {
            $result = $this->currencyService->importCbrRates($date);
        } catch (CurrencyImportFailedException|CurrencyValidationException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            'CBR rates for %s (base %s): imported=%d skipped=%d',
            $result['date'],
            $result['baseCurrency'],
            $result['imported'],
            $result['skipped'],
        ));

        return Command::SUCCESS;
    }
}
