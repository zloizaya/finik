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

namespace App\Module\Notification\Application\Service;

use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Notification\Domain\Service\NotificationScanServiceInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function ceil;

/**
 * Порождает периодические бизнес-события. Самих уведомлений не создаёт —
 * их создаёт NotificationEventListener по совпавшим правилам, поэтому
 * повторный скан без изменений в данных уведомлений не создаёт (троттлинг).
 */
final class NotificationScanService implements NotificationScanServiceInterface
{
    public function __construct(
        private readonly ContractRepositoryInterface $contracts,
        private readonly WalletRepositoryInterface $wallets,
        private readonly WalletServiceInterface $walletService,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function scanExpiringContracts(DateTimeImmutable $asOf, int $daysAhead = 30): int
    {
        $count = 0;

        foreach ($this->contracts->findExpiring($daysAhead) as $contract) {
            $validTo = $contract->getValidTo();
            if ($validTo === null) {
                continue;
            }

            $this->eventDispatcher->dispatch(new BusinessEvent(
                'contract.expiring',
                [
                    'contractId' => $contract->getId(),
                    'contractNumber' => $contract->getNumber(),
                    'subject' => $contract->getSubject(),
                    'status' => $contract->getStatus(),
                    'counterpartyId' => $contract->getCounterpartyId(),
                    'validTo' => $validTo->format('Y-m-d'),
                    'daysLeft' => $this->daysUntil($validTo, $asOf),
                    'amount' => $contract->getAmount(),
                    'currency' => $contract->getCurrency(),
                ],
                // Ключ включает дату окончания: при продлении договора
                // уведомление должно прийти снова.
                'contract:' . (string) $contract->getId() . ':' . $validTo->format('Y-m-d'),
            ));
            $count++;
        }

        return $count;
    }

    public function scanLowBalances(DateTimeImmutable $asOf): int
    {
        $count = 0;

        foreach ($this->wallets->findAll() as $wallet) {
            if (!$wallet->isActive()) {
                continue;
            }

            $walletId = $wallet->getId();
            if ($walletId === null) {
                continue;
            }

            $this->eventDispatcher->dispatch(new BusinessEvent(
                'balance.low',
                [
                    'walletId' => $walletId,
                    'walletName' => $wallet->getName(),
                    'currency' => $wallet->getCurrency(),
                    'balance' => $this->walletService->getBalance($walletId),
                ],
                // Сутки на кошелёк: ежедневный скан не должен спамить,
                // а правило с `throttleHours` может сузить окно сильнее.
                'wallet:' . (string) $walletId . ':' . $asOf->format('Y-m-d'),
            ));
            $count++;
        }

        return $count;
    }

    /**
     * Полных календарных дней до даты (без учёта времени суток).
     */
    private function daysUntil(DateTimeImmutable $date, DateTimeImmutable $asOf): int
    {
        $day = 86400;
        $target = $date->setTime(0, 0)->getTimestamp();
        $from = $asOf->setTime(0, 0)->getTimestamp();

        return (int) ceil(($target - $from) / $day);
    }
}
