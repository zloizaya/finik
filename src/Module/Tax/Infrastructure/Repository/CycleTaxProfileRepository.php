<?php

declare(strict_types=1);

namespace App\Module\Tax\Infrastructure\Repository;

use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use function iterator_to_array;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

final class CycleTaxProfileRepository extends AbstractCycleRepository implements TaxProfileRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return TaxProfile::class;
    }

    public function findById(int $id): ?TaxProfile
    {
        /** @var TaxProfile|null $e */
        $e = $this->repository()->findByPK($id);
        return $e;
    }

    /**
     * @return list<TaxProfile>
     */
    public function findAllActive(): array
    {
        /** @var list<TaxProfile> $items */
        $items = iterator_to_array(
            $this->repository()->select()
                ->where('is_active', true)
                ->where('archived_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findActive(): ?TaxProfile
    {
        return $this->findActiveForLegalEntity(null);
    }

    public function findActiveForLegalEntity(?int $legalEntityId): ?TaxProfile
    {
        // Профили разных юрлиц сосуществуют: активный на момент один на область
        // (глобальную или конкретного юрлица), прежний удаляется при создании.
        /** @var TaxProfile|null $e */
        $e = $this->repository()->select()
            ->where('is_active', true)
            ->where('archived_at', null)
            ->where('legal_entity_id', $legalEntityId)
            ->orderBy('id', 'DESC')
            ->fetchOne();
        return $e;
    }

    public function findActiveByScope(?int $legalEntityId): array
    {
        /** @var list<TaxProfile> $items */
        $items = iterator_to_array(
            $this->repository()->select()
                ->where('is_active', true)
                ->where('archived_at', null)
                ->where('legal_entity_id', $legalEntityId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findFiltered(
        PaginationParams $pagination,
        string $search,
        ?string $regime,
        ?string $status,
        ?int $legalEntityId,
        string $sort,
        string $order,
    ): PaginatedResult {
        /** @var Select<TaxProfile> $select */
        $select = $this->repository()->select();
        if ($search !== '') {
            $select->where('name', 'LIKE', '%' . $search . '%');
        }
        if ($regime !== null) {
            $select->where('regime', $regime);
        }
        if ($status === 'archived') {
            $select->where('archived_at', '!=', null);
        } elseif ($status === 'active') {
            $select->where('archived_at', null)->where('is_active', true);
        } elseif ($status === 'inactive') {
            $select->where('archived_at', null)->where('is_active', false);
        }
        if ($legalEntityId !== null) {
            $select->where('legal_entity_id', $legalEntityId);
        }
        $sortColumn = match ($sort) {
            'regime' => 'regime',
            'createdAt' => 'created_at',
            default => 'name',
        };
        $direction = strtoupper($order) === 'DESC' ? 'DESC' : 'ASC';

        return $this->paginate($select, [$sortColumn => $direction, 'id' => 'ASC'], $pagination);
    }

    public function save(TaxProfile $taxProfile): void
    {
        $this->persist($taxProfile);
    }

    public function delete(TaxProfile $taxProfile): void
    {
        $this->deleteEntity($taxProfile);
    }
}
