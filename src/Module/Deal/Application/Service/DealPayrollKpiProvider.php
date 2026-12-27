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

namespace App\Module\Deal\Application\Service;

use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollDealKpiProviderInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollDealKpiDeal;
use App\Module\Payroll\Domain\ValueObject\PayrollDealKpiResult;
use App\Shared\Module\ModuleStateInterface;
use DateTimeImmutable;

use function strtoupper;
use function trim;

final readonly class DealPayrollKpiProvider implements PayrollDealKpiProviderInterface
{
    public function __construct(
        private DealRepositoryInterface $deals,
        private CurrencyServiceInterface $currencyService,
        private ModuleStateInterface $moduleState,
    ) {
    }

    public function wonDealsForEmployee(
        int $userId,
        string $targetCurrency,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): ?PayrollDealKpiResult {
        if (!$this->moduleState->isEnabled('deal')) {
            return null;
        }

        $targetCurrency = strtoupper(trim($targetCurrency));
        $deals = $this->deals->findWonForResponsibleInPeriod(
            $userId,
            $periodStart->setTime(0, 0, 0),
            $periodEnd->setTime(23, 59, 59),
        );

        $items = [];
        $warnings = [];

        foreach ($deals as $deal) {
            $closedAt = $deal->getClosedAt();
            if ($closedAt === null) {
                continue;
            }

            $fromCurrency = strtoupper(trim($deal->getCurrency()));
            $converted = null;
            if ($fromCurrency === $targetCurrency) {
                $converted = $deal->getAmount();
            } else {
                try {
                    $converted = $this->currencyService->convert(
                        $deal->getAmount(),
                        $fromCurrency,
                        $targetCurrency,
                        $closedAt,
                    );
                } catch (CurrencyRateNotAvailableException) {
                    $warnings[] = 'deal_kpi_missing_currency_rate:' . ($deal->getId() ?? 0) . ':' . $fromCurrency;
                }
            }

            $items[] = new PayrollDealKpiDeal(
                $deal->getId() ?? 0,
                $deal->getTitle(),
                $deal->getAmount(),
                $fromCurrency,
                $converted,
                $closedAt,
            );
        }

        return new PayrollDealKpiResult($items, $warnings);
    }
}
