<?php

declare(strict_types=1);

namespace App\Module\Fund\Infrastructure\Repository;

use App\Module\Fund\Domain\Entity\Fund;
use App\Module\Fund\Domain\Repository\FundRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

use function implode;
use function iterator_to_array;
use function mb_strtolower;
use function trim;

final class CycleFundRepository extends AbstractCycleRepository implements FundRepositoryInterface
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
        return Fund::class;
    }

    public function findById(int $id): ?Fund
    {
        /** @var Fund|null $fund */
        $fund = $this->repository()->select()->where('id', $id)->fetchOne();

        return $fund;
    }

    public function findAll(?bool $isActive = null, ?array $legalEntityFilter = null): array
    {
        if ($legalEntityFilter === []) {
            return [];
        }

        $select = $this->repository()->select();

        if ($isActive !== null) {
            $select->where('isActive', $isActive);
        }

        if ($legalEntityFilter !== null) {
            $select->where('legalEntityId', 'in', $legalEntityFilter);
        }

        /** @var list<Fund> $items */
        $items = iterator_to_array(
            $select->orderBy(['sortOrder' => 'ASC', 'id' => 'ASC'])->fetchAll(),
            false,
        );

        return $items;
    }

    public function findPage(
        PaginationParams $params,
        ?bool $isActive = null,
        ?array $legalEntityFilter = null,
    ): PaginatedResult {
        $select = $this->repository()->select();

        if ($isActive !== null) {
            $select->where('isActive', $isActive);
        }

        if ($legalEntityFilter === []) {
            $select->where('id', '<', 0);
        } elseif ($legalEntityFilter !== null) {
            $select->where('legalEntityId', 'in', $legalEntityFilter);
        }

        /** @var PaginatedResult<Fund> $result */
        $result = $this->paginate($select, ['sortOrder' => 'ASC', 'id' => 'ASC'], $params);

        return $result;
    }

    public function findByNameAndScope(string $name, ?int $legalEntityId): ?Fund
    {
        $select = $this->repository()->select();

        if ($legalEntityId === null) {
            $select->where('legalEntityId', null);
        } else {
            $select->where('legalEntityId', $legalEntityId);
        }

        /** @var list<Fund> $items */
        $items = iterator_to_array($select->fetchAll(), false);
        $needle = mb_strtolower(trim($name));

        foreach ($items as $fund) {
            if (mb_strtolower(trim($fund->getName())) === $needle) {
                return $fund;
            }
        }

        return null;
    }

    public function save(Fund $fund): void
    {
        $this->persist($fund);
    }

    public function aggregateBalancesByFund(
        ?DateTimeImmutable $asOf,
        ?array $legalEntityFilter = null,
    ): array {
        if ($legalEntityFilter === []) {
            return [];
        }

        $sql = 'SELECT fa.fund_id AS fund_id, COALESCE(SUM(fa.amount), 0)::bigint AS total '
            . 'FROM fund_allocations fa '
            . 'INNER JOIN funds f ON f.id = fa.fund_id '
            . 'WHERE 1 = 1';
        $params = [];

        if ($asOf !== null) {
            $sql .= ' AND fa.date <= :asOf';
            $params['asOf'] = $asOf->format('Y-m-d H:i:s');
        }

        if ($legalEntityFilter !== null) {
            $placeholders = [];

            foreach ($legalEntityFilter as $index => $legalEntityId) {
                $key = 'legalEntity' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $legalEntityId;
            }

            $sql .= ' AND f.legal_entity_id IN (' . implode(', ', $placeholders) . ')';
        }

        $sql .= ' GROUP BY fa.fund_id';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();
        $totals = [];

        foreach ($rows as $row) {
            $totals[(int) $row['fund_id']] = (int) $row['total'];
        }

        return $totals;
    }
}
