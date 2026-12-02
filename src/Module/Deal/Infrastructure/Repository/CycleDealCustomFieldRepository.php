<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealCustomField;
use App\Module\Deal\Domain\Repository\DealCustomFieldRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;
use function mb_strtolower;
use function trim;

final class CycleDealCustomFieldRepository extends AbstractCycleRepository implements DealCustomFieldRepositoryInterface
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
        return DealCustomField::class;
    }

    public function findById(int $id): ?DealCustomField
    {
        $field = $this->repository()->findByPK($id);

        return $field instanceof DealCustomField ? $field : null;
    }

    public function findByCode(string $code): ?DealCustomField
    {
        /** @var DealCustomField|null $field */
        $field = $this->repository()
            ->select()
            ->where('code', trim($code))
            ->fetchOne();

        return $field;
    }

    public function findAll(bool $includeArchived = false): array
    {
        $select = $this->repository()->select();
        if (!$includeArchived) {
            $select->andWhere('archived_at', null);
        }

        /** @var list<DealCustomField> $fields */
        $fields = iterator_to_array(
            $select
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $fields;
    }

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<DealCustomField> $fields */
        $fields = iterator_to_array(
            $this->repository()
                ->select()
                ->where('id', 'IN', $ids)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $fields;
    }

    public function existsByCode(string $code, ?int $exceptId = null): bool
    {
        $select = $this->repository()
            ->select()
            ->where('code', trim($code));

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));

        foreach ($this->findAll(true) as $field) {
            if ($exceptId !== null && $field->getId() === $exceptId) {
                continue;
            }
            if (mb_strtolower(trim($field->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = $this->database
            ->select()
            ->from('deal_custom_fields')
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function save(DealCustomField $field): void
    {
        $this->persist($field);
    }

    public function delete(DealCustomField $field): void
    {
        $this->deleteEntity($field);
    }
}
