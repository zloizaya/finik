<?php

declare(strict_types=1);

namespace App\Module\Currency\Infrastructure\Repository;

use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Repository\CurrencyRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;

use function iterator_to_array;
use function strtoupper;

final class CycleCurrencyRepository extends AbstractCycleRepository implements CurrencyRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return Currency::class;
    }

    public function findByCode(string $code): ?Currency
    {
        /** @var Currency|null $currency */
        $currency = $this->repository()
            ->select()
            ->where('code', strtoupper($code))
            ->fetchOne();

        return $currency;
    }

    public function findAll(bool $onlyActive = false): array
    {
        /** @var Select<Currency> $select */
        $select = $this->repository()->select();
        if ($onlyActive) {
            $select = $select->where('isActive', true);
        }

        /** @var list<Currency> $currencies */
        $currencies = iterator_to_array(
            $select->orderBy('sortOrder', 'ASC')->orderBy('code', 'ASC')->fetchAll(),
            false,
        );

        return $currencies;
    }

    public function existsByCode(string $code): bool
    {
        return $this->repository()
            ->select()
            ->where('code', strtoupper($code))
            ->count() > 0;
    }

    /**
     * Количество использований кода в справочниках и документах.
     *
     * Запрос идёт через Cycle DBAL (а не ORM): это агрегат по нескольким
     * независимым таблицам, гидрировать их сущности незачем. Имена
     * параметров — только `:named`, согласно конвенции проекта.
     */
    public function countUsage(string $code): int
    {
        $sql = <<<'SQL'
            SELECT (
                (SELECT COUNT(*) FROM currency_rates
                    WHERE currency = :code OR base_currency = :code)
                + (SELECT COUNT(*) FROM deals WHERE currency = :code)
                + (SELECT COUNT(*) FROM invoices WHERE currency = :code)
                + (SELECT COUNT(*) FROM transactions t
                    JOIN wallet w ON w.id = t.wallet_id
                    WHERE w.currency = :code OR t.to_currency = :code)
                + (SELECT COUNT(*) FROM contracts WHERE currency = :code)
                + (SELECT COUNT(*) FROM settings
                    WHERE key IN ('currency.default', 'crm.default_currency')
                      AND UPPER(BTRIM(value)) = :code)
            )::int AS total
            SQL;

        /** @var array<string, int|string> $row */
        $row = $this->database->query($sql, ['code' => strtoupper($code)])->fetch();

        return (int) $row['total'];
    }

    public function isInUse(string $code): bool
    {
        return $this->countUsage($code) > 0;
    }

    public function save(Currency $currency): void
    {
        $this->persist($currency);
    }

    public function delete(Currency $currency): void
    {
        $this->deleteEntity($currency);
    }
}
