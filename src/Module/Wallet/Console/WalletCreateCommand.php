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

namespace App\Module\Wallet\Console;

use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function sprintf;
use function strtoupper;
use function trim;

#[AsCommand(
    name: 'wallet:create',
    description: 'Create a wallet',
)]
final class WalletCreateCommand extends Command
{
    public function __construct(
        private readonly WalletServiceInterface $walletService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Wallet name')
            ->addOption('currency', null, InputOption::VALUE_REQUIRED, 'ISO 4217 currency code', 'RUB')
            ->addOption('legal-entity-id', null, InputOption::VALUE_REQUIRED, 'Linked legal entity ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $name = trim((string) $input->getArgument('name'));
            if ($name === '') {
                throw new InvalidArgumentException('Имя кошелька не может быть пустым.');
            }

            $currency = strtoupper(trim((string) $input->getOption('currency')));
            if ($currency === '') {
                throw new InvalidArgumentException('Валюта кошелька не может быть пустой.');
            }

            $legalEntityRaw = $input->getOption('legal-entity-id');
            $legalEntityId = null;
            if ($legalEntityRaw !== null && $legalEntityRaw !== '') {
                $legalEntityId = (int) $legalEntityRaw;
                if ($legalEntityId <= 0) {
                    throw new InvalidArgumentException('Идентификатор юрлица должен быть положительным числом.');
                }
            }

            $wallet = $this->walletService->create($name, $currency, true, $legalEntityId);
            $output->writeln(sprintf(
                'Wallet created: id=%d, name=%s, currency=%s',
                (int) $wallet->getId(),
                $wallet->getName(),
                $wallet->getCurrency(),
            ));

            return Command::SUCCESS;
        } catch (Throwable $e) {
            $output->writeln(sprintf('<error>%s</error>', $e->getMessage()));

            return Command::FAILURE;
        }
    }
}
