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

namespace App\Module\Report\Console;

use App\Module\Report\Domain\Service\CashFlowForecastServiceInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;
use DateTimeZone;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ежедневный скан прогноза кассовых разрывов (cron).
 *
 * Для каждого активного кошелька строится прогноз; при первом отрицательном
 * остатке эмитится `balance.forecast_risk`. Уведомления создаются по
 * совпавшим правилам и не дублируются, пока дата разрыва не сдвинулась
 * (dedupe-ключ `forecast:{walletId}:{firstNegativeDate}`).
 */
#[AsCommand(
    name: 'forecast:scan',
    description: 'Emit balance.forecast_risk events for wallets facing a cash gap',
)]
final class ForecastScanCommand extends Command
{
    private const DEFAULT_HORIZON = 30;

    public function __construct(
        private readonly CashFlowForecastServiceInterface $forecastService,
        private readonly WalletRepositoryInterface $wallets,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'from',
                null,
                InputOption::VALUE_REQUIRED,
                'Reference date (Y-m-d, default: today, not earlier than today)',
            )
            ->addOption(
                'horizon',
                null,
                InputOption::VALUE_REQUIRED,
                'Forecast horizon in days 1..90 (default: ' . self::DEFAULT_HORIZON . ')',
            )
            ->addOption(
                'wallet',
                null,
                InputOption::VALUE_REQUIRED,
                'Scan a single wallet by id (default: all active wallets)',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $from = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $fromOption = $input->getOption('from');
        if ($fromOption !== null && $fromOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $fromOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --from date. Expected Y-m-d.</error>');
                return Command::FAILURE;
            }
            $from = $parsed;
        }

        if ($from < new DateTimeImmutable('today', new DateTimeZone('UTC'))) {
            $output->writeln('<error>--from must not be earlier than today.</error>');
            return Command::FAILURE;
        }

        $horizon = self::DEFAULT_HORIZON;
        $horizonOption = $input->getOption('horizon');
        if ($horizonOption !== null && $horizonOption !== '') {
            if (!ctype_digit((string) $horizonOption)) {
                $output->writeln('<error>Invalid --horizon. Expected an integer 1..90.</error>');
                return Command::FAILURE;
            }
            $horizon = (int) $horizonOption;
            if ($horizon < 1 || $horizon > 90) {
                $output->writeln('<error>--horizon must be between 1 and 90 days.</error>');
                return Command::FAILURE;
            }
        }

        $walletFilter = null;
        $walletOption = $input->getOption('wallet');
        if ($walletOption !== null && $walletOption !== '') {
            if (!ctype_digit((string) $walletOption)) {
                $output->writeln('<error>Invalid --wallet. Expected a wallet id.</error>');
                return Command::FAILURE;
            }
            $walletFilter = (int) $walletOption;
        }

        $count = 0;

        foreach ($this->wallets->findAll() as $wallet) {
            if (!$wallet->isActive()) {
                continue;
            }

            $walletId = $wallet->getId();
            if ($walletId === null) {
                continue;
            }

            if ($walletFilter !== null && $walletId !== $walletFilter) {
                continue;
            }

            $result = $this->forecastService->forecast($from, null, $walletId, $horizon);

            if ($result->firstNegativeDate === null) {
                continue;
            }

            $this->eventDispatcher->dispatch(new BusinessEvent(
                'balance.forecast_risk',
                [
                    'walletId' => $walletId,
                    'walletName' => $wallet->getName(),
                    // minBalance — в базовой валюте прогноза, валюта в payload
                    // должна совпадать с тем, в чём сумма.
                    'currency' => $result->baseCurrency,
                    'firstNegativeDate' => $result->firstNegativeDate,
                    'minBalance' => $result->minBalance,
                ],
                'forecast:' . (string) $walletId . ':' . $result->firstNegativeDate,
            ));
            $count++;
        }

        $output->writeln("<info>Cash-flow forecast risks found: {$count}.</info>");

        return Command::SUCCESS;
    }
}
