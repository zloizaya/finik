<?php

declare(strict_types=1);

namespace App\Module\Tax\Application\Service;

use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use DateTimeImmutable;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\ValidatorInterface;

final readonly class TaxService implements TaxServiceInterface
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository,
        private TaxProfileRepositoryInterface $taxProfileRepository,
        private LegalEntityRepositoryInterface $legalEntityRepository,
        private ValidatorInterface $validator,
    ) {
    }

    public function calculate(string $from, string $to, int|array|null $legalEntityId = null): array
    {
        $this->validateDates($from, $to);
        $filter = $this->scopeFilter($legalEntityId);
        [$regime, $rate] = $this->resolveRegime($legalEntityId);

        $start = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
        $incomeSum = $this->transactionRepository->sumByTypeInPeriod('income', $start, $end, $filter);
        $expensesSum = $this->transactionRepository->sumByTypeInPeriod('expense', $start, $end, $filter);

        $taxBase = $incomeSum;
        if ($regime === 'usn_income_expense') {
            $taxBase = max($incomeSum - $expensesSum, 0);
        }
        $taxAmount = self::percentage($taxBase, $rate);
        $contributions = 0;
        $totalToPay = max($taxAmount - $contributions, 0);
        $dueDates = [$end->modify('first day of next month')->format('Y-m-01')];

        return [
            'regime' => $regime,
            'rate' => $rate,
            'taxBase' => $taxBase,
            'taxAmount' => $taxAmount,
            'contributions' => $contributions,
            'totalToPay' => $totalToPay,
            'dueDates' => $dueDates,
        ];
    }

    public function consolidated(string $from, string $to, int|array|null $legalEntityId = null): array
    {
        $this->validateDates($from, $to);
        $filter = $this->scopeFilter($legalEntityId);

        $entities = $this->legalEntityRepository->findAll();
        if ($filter !== null) {
            $entities = array_values(array_filter(
                $entities,
                static fn (LegalEntity $e): bool => in_array($e->getId(), $filter, true),
            ));
        }

        $start = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);

        $byEntity = [];
        $totalBase = 0;
        $totalAmount = 0;

        foreach ($entities as $entity) {
            $entityId = (int) $entity->getId();
            $one = [$entityId];
            $incomeSum = $this->transactionRepository->sumByTypeInPeriod('income', $start, $end, $one);
            $expensesSum = $this->transactionRepository->sumByTypeInPeriod('expense', $start, $end, $one);

            [$regime, $rate] = $this->resolveRegime($entityId);
            $taxBase = $incomeSum;
            if ($regime === 'usn_income_expense') {
                $taxBase = max($incomeSum - $expensesSum, 0);
            }
            $taxAmount = self::percentage($taxBase, $rate);
            $totalToPay = max($taxAmount, 0);

            $byEntity[] = [
                'legalEntityId' => $entityId,
                'name' => $entity->getName(),
                'regime' => $regime,
                'rate' => $rate,
                'taxBase' => $taxBase,
                'taxAmount' => $taxAmount,
                'contributions' => 0,
                'totalToPay' => $totalToPay,
            ];
            $totalBase += $taxBase;
            $totalAmount += $taxAmount;
        }

        return [
            'from' => $from,
            'to' => $to,
            'total' => [
                'taxBase' => $totalBase,
                'taxAmount' => $totalAmount,
                'contributions' => 0,
                'totalToPay' => max($totalAmount, 0),
            ],
            'byEntity' => $byEntity,
        ];
    }

    /**
     * Scope → список id для SQL (`null` = полный доступ, без фильтра).
     *
     * Явно указанное юрлицо обязано существовать — иначе опечатка в query
     * молча дала бы пустой расчёт вместо 404.
     *
     * @return list<int>|null
     *
     * @throws LegalEntityNotFoundException
     */
    private function scopeFilter(int|array|null $scope): ?array
    {
        if ($scope === null) {
            return null;
        }
        if (is_int($scope)) {
            if ($this->legalEntityRepository->findById($scope) === null) {
                throw LegalEntityNotFoundException::forId($scope);
            }
            return [$scope];
        }

        return array_values(array_map('intval', $scope));
    }

    /**
     * Цепочка fallback режима/ставки: профиль юрлица → реквизиты юрлица →
     * глобальный профиль → usn_income / 6 (для usn_income_expense — 15).
     *
     * @return array{string, int}
     */
    private function resolveRegime(int|array|null $scope): array
    {
        $profile = null;
        $entity = null;

        if (is_int($scope)) {
            $entity = $this->legalEntityRepository->findById($scope);
            $profile = $this->taxProfileRepository->findActiveForLegalEntity($scope);
        } elseif ($scope === null) {
            $profile = $this->taxProfileRepository->findActive();
        } else {
            // Список юрлиц restricted-пользователя: единого профиля нет,
            // берём глобальный (паритет с полным доступом при тех же данных).
            $profile = $this->taxProfileRepository->findActive();
        }

        $regime = $profile?->getRegime()->value ?? $entity?->getTaxRegimeValue() ?? 'usn_income';
        $rate = $profile?->getRate() ?? $entity?->getTaxRate();
        if ($rate === null) {
            $rate = $regime === 'usn_income_expense' ? 15 : 6;
        }

        return [$regime, $rate];
    }

    /**
     * Процент от целого числа копеек, округление half-up (как в НДС).
     *
     * Float-деление здесь недопустимо: суммы хранятся в копейках, а `(int)` от
     * float отбрасывает дробную часть вниз и теряет точность на больших базах.
     */
    private static function percentage(int $amount, int $percent): int
    {
        $sign = $amount < 0 ? -1 : 1;
        $abs = abs($amount);
        return $sign * intdiv($abs * $percent * 2 + 100, 200);
    }

    private function validateDates(string $from, string $to): void
    {
        $result = $this->validator->validate([
            'from' => $from,
            'to' => $to,
        ], [
            'from' => [new Date(format: 'php:Y-m-d')],
            'to' => [new Date(format: 'php:Y-m-d')],
        ]);
        if (!$result->isValid()) {
            throw new \RuntimeException('Invalid dates');
        }
        if ($from > $to) {
            throw new \RuntimeException('from > to');
        }
    }
}
