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

namespace App\Module\MoyskladImport\Console;

use App\Module\MoyskladImport\Application\Dto\MoyskladImportOptions;
use App\Module\MoyskladImport\Application\Service\MoyskladImportServiceInterface;
use App\Module\MoyskladImport\Domain\Exception\MoyskladClientException;
use App\Module\MoyskladImport\Domain\Exception\MoyskladConfigurationException;
use DateTimeImmutable;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function ctype_digit;
use function is_int;
use function is_string;
use function sprintf;
use function trim;

#[AsCommand(
    name: 'import:moysklad',
    description: 'Импорт справочников и документов из МойСклад JSON API 1.2',
)]
final class MoyskladImportCommand extends Command
{
    public function __construct(
        private readonly MoyskladImportServiceInterface $importService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('entity', null, InputOption::VALUE_REQUIRED, 'Сущность: counterparties|organizations|stores|products|employees|contracts|projects|invoices|invoices-out|invoices-in|payments|payments-in|payments-out|demands|all', 'all')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'Начало периода, YYYY-MM-DD')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'Конец периода, YYYY-MM-DD')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Только логировать, не записывать в Finik')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Максимум записей')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Перезаписывать даже при совпадении hash');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $rawEntity = $input->getOption('entity');
            $entity = is_string($rawEntity) && trim($rawEntity) !== '' ? trim($rawEntity) : 'all';
            $from = $this->parseDate($input->getOption('from'), 'from');
            $to = $this->parseDate($input->getOption('to'), 'to');

            if ($from !== null && $to !== null && $from > $to) {
                throw new InvalidArgumentException('Дата начала периода больше даты окончания.');
            }

            $options = new MoyskladImportOptions(
                entity: $entity,
                from: $from?->format('Y-m-d'),
                to: $to?->format('Y-m-d'),
                dryRun: (bool) $input->getOption('dry-run'),
                limit: $this->parseLimit($input->getOption('limit')),
                force: (bool) $input->getOption('force'),
            );

            $summary = $this->importService->import($options);

            foreach ($summary->getWarnings() as $warning) {
                $output->writeln('<comment>' . $warning . '</comment>');
            }

            $output->writeln($summary->format());

            return $summary->getErrors() > 0 ? Command::FAILURE : Command::SUCCESS;
        } catch (InvalidArgumentException|MoyskladConfigurationException|MoyskladClientException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::INVALID;
        } catch (Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::INVALID;
        }
    }

    private function parseDate(mixed $value, string $option): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('Некорректная дата --%s: ожидается YYYY-MM-DD.', $option));
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if ($date === false || $date->format('Y-m-d') !== $trimmed) {
            throw new InvalidArgumentException(sprintf('Некорректная дата --%s: ожидается YYYY-MM-DD.', $option));
        }

        return $date;
    }

    private function parseLimit(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            $limit = $value;
        } elseif (is_string($value) && ctype_digit(trim($value))) {
            $limit = (int) trim($value);
        } else {
            throw new InvalidArgumentException('Лимит записей должен быть целым положительным числом.');
        }

        if ($limit < 1) {
            throw new InvalidArgumentException('Лимит записей должен быть больше нуля.');
        }

        return $limit;
    }
}
