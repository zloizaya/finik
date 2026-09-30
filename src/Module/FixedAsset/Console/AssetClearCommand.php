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

use App\Module\FixedAsset\Domain\Repository\DepreciationEntryRepositoryInterface;
use App\Module\FixedAsset\Domain\Repository\FixedAssetRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Техническая команда: жёстко удаляет все карточки ОС вместе с проводками
 * амортизации. Soft delete из API при наличии проводок невозможен, поэтому
 * подчистка общей тестовой БД делается здесь (как `counterparty:clear`).
 */
#[AsCommand(
    name: 'asset:clear',
    description: 'Delete all fixed assets with their depreciation entries (test helper)',
)]
final class AssetClearCommand extends Command
{
    public function __construct(
        private readonly FixedAssetRepositoryInterface $assetRepository,
        private readonly DepreciationEntryRepositoryInterface $entryRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->entryRepository->deleteAll();
        $this->assetRepository->deleteAll();
        $output->writeln('Fixed assets cleared.');

        return Command::SUCCESS;
    }
}
