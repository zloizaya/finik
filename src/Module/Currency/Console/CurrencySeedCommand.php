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
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_numeric;
use function sprintf;

/**
 * Импорт курсов ЦБ за диапазон дат: `php ./yii currency:seed [from] [to] [--step=7]`.
 *
 * Нужен там, где в базе уже есть операции в валюте, отличной от базовой: без
 * курса отчёты в базовой валюте не считаются (422 currency_rate_unavailable),
 * а собирать курсы по одной дате вручную неудобно. Шаг по умолчанию — неделя:
 * курс применяется ко всем операциям на дату не раньше даты импорта, поэтому
 * недельного шага достаточно для отчётов, а запросов к ЦБ в разы меньше.
 * Повторный запуск идемпотентен.
 */
#[AsCommand(
    name: 'currency:seed',
    description: 'Import CBR currency rates for a date range (idempotent)',
)]
final class CurrencySeedCommand extends Command
{
    /** Предохранитель от опечатки в диапазоне (шаг 1 день на 10 лет — это 3650 запросов к ЦБ). */
    private const MAX_DATES = 400;

    public function __construct(
        private readonly CurrencyServiceInterface $currencyService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('from', InputArgument::OPTIONAL, 'Start date (Y-m-d, default: 6 months before the end date)');
        $this->addArgument('to', InputArgument::OPTIONAL, 'End date (Y-m-d, default: today)');
        $this->addOption(
            'step',
            null,
            InputOption::VALUE_REQUIRED,
            'Days between imports (default: 7)',
            '7',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $timezone = new DateTimeZone('UTC');
        $defaultTo = new DateTimeImmutable('today', $timezone);

        $to = $this->parseDate($input->getArgument('to'), $defaultTo);
        if ($to === null) {
            $output->writeln('<error>Invalid to date. Expected Y-m-d.</error>');
            return Command::FAILURE;
        }

        $from = $this->parseDate($input->getArgument('from'), $to->sub(new DateInterval('P6M')));
        if ($from === null) {
            $output->writeln('<error>Invalid from date. Expected Y-m-d.</error>');
            return Command::FAILURE;
        }

        $rawStep = $input->getOption('step');
        $step = is_string($rawStep) && is_numeric($rawStep) ? (int) $rawStep : 0;
        if ($step < 1) {
            $output->writeln('<error>Option --step must be a positive integer.</error>');
            return Command::FAILURE;
        }

        if ($from > $to) {
            $output->writeln('<error>Start date must not be after end date.</error>');
            return Command::FAILURE;
        }

        $dates = 0;
        $imported = 0;
        $failed = 0;
        $errors = [];

        // Курс применяется ко всем операциям не раньше даты импорта, поэтому
        // последняя дата диапазона не влияет на покрытие — импортируем с шагом.
        for ($date = $from; $date <= $to; $date = $date->add(new DateInterval('P' . $step . 'D'))) {
            if ($dates >= self::MAX_DATES) {
                $output->writeln('<comment>Reached the limit of ' . self::MAX_DATES . ' dates — range truncated.</comment>');
                break;
            }
            $dates++;
            try {
                $result = $this->currencyService->importCbrRates($date);
                $imported += $result['imported'];
            } catch (CurrencyImportFailedException|CurrencyValidationException $exception) {
                // В выходные и праздники ЦБ не публикует курсы — это не ошибка диапазона.
                $failed++;
                $errors[] = $date->format('Y-m-d') . ': ' . $exception->getMessage();
            }
            $output->write('.');
        }

        $output->writeln('');
        foreach ($errors as $error) {
            $output->writeln('<comment>' . $error . '</comment>');
        }
        $output->writeln(sprintf(
            'CBR rates %s..%s (step %d): dates=%d imported=%d failed=%d',
            $from->format('Y-m-d'),
            $to->format('Y-m-d'),
            $step,
            $dates,
            $imported,
            $failed,
        ));

        return Command::SUCCESS;
    }

    /** Пустой аргумент — значение по умолчанию; некорректная дата — null (ошибка ввода). */
    private function parseDate(mixed $value, DateTimeImmutable $default): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return $default;
        }

        return DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC')) ?: null;
    }
}
