<?php

declare(strict_types=1);

namespace App\Module\Accounting\Application\Service;

use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Module\Accounting\Domain\Repository\TrialBalanceRepositoryInterface;
use App\Module\Accounting\Domain\Service\TrialBalanceServiceInterface;
use DateTimeImmutable;

use function preg_match;
use function strtoupper;
use function trim;

/**
 * Оборотно-сальдовая ведомость по проведённым проводкам.
 *
 * Один агрегатный запрос через Cycle DBAL: начальное сальдо (до `from`),
 * обороты за период и конечное сальдо по каждому счёту и валюте. Суммы —
 * в минорных единицах; дебет и кредит в отчёте сходятся, если сходятся
 * проводки (инвариант PostingService).
 */
final class TrialBalanceService implements TrialBalanceServiceInterface
{
    public function __construct(
        private readonly TrialBalanceRepositoryInterface $repository,
    ) {}

    public function getTrialBalance(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $currency = null,
    ): array {
        if ($from > $to) {
            throw AccountingValidationException::invalid('Trial balance period start must not be after its end.');
        }

        $normalizedCurrency = null;
        if ($currency !== null && trim($currency) !== '') {
            $normalizedCurrency = strtoupper(trim($currency));
            if (preg_match('/^[A-Z]{3}$/', $normalizedCurrency) !== 1) {
                throw AccountingValidationException::invalid(
                    'Trial balance currency must be a 3-letter ISO code.',
                );
            }
        }

        return $this->repository->findByPeriod($from, $to, $normalizedCurrency);
    }
}
