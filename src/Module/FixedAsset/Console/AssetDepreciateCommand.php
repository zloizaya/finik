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

namespace App\Module\FixedAsset\Console;

use App\Module\FixedAsset\Domain\Service\FixedAssetServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Начисление амортизации по всем активным ОС. Идемпотентно: месяцы, по которым
 * уже есть проводки, повторно не начисляются. Запускать по cron ежемесячно.
 */
#[AsCommand(
    name: 'asset:depreciate',
    description: 'Accrue depreciation for all active fixed assets (idempotent)',
)]
final class AssetDepreciateCommand extends Command
{
    public function __construct(
        private readonly FixedAssetServiceInterface $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'as-of',
            null,
            InputOption::VALUE_REQUIRED,
            'Accrue up to this date (Y-m-d, default: today)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $asOf = new DateTimeImmutable();
        $asOfOption = $input->getOption('as-of');

        if ($asOfOption !== null && $asOfOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $asOfOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --as-of date. Expected Y-m-d.</error>');
                return Command::FAILURE;
            }
            $asOf = $parsed;
        }

        $result = $this->service->depreciateAll($asOf);

        $output->writeln(sprintf(
            'Depreciation up to %s: assets=%d entries=%d amount=%d',
            $asOf->format('Y-m-d'),
            $result->getAssetsProcessed(),
            $result->getEntriesCreated(),
            $result->getAmount(),
        ));

        return Command::SUCCESS;
    }
}
