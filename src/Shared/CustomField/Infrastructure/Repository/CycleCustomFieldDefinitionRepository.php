<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Infrastructure\Repository;

use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Repository\CustomFieldDefinitionRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;
use function mb_strtolower;
use function trim;

final class CycleCustomFieldDefinitionRepository extends AbstractCycleRepository implements CustomFieldDefinitionRepositoryInterface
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
        return CustomFieldDefinition::class;
    }

    public function findById(int $id): ?CustomFieldDefinition
    {
        $field = $this->repository()->findByPK($id);

        return $field instanceof CustomFieldDefinition ? $field : null;
    }

    public function findByCode(CustomFieldEntityType $entityType, string $code): ?CustomFieldDefinition
    {
        /** @var CustomFieldDefinition|null $field */
        $field = $this->repository()
            ->select()
            ->where('entity_type', $entityType->value)
            ->andWhere('code', trim($code))
            ->fetchOne();

        return $field;
    }

    public function findAll(CustomFieldEntityType $entityType, bool $includeArchived = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('entity_type', $entityType->value);
        if (!$includeArchived) {
            $select->andWhere('archived_at', null);
        }

        /** @var list<CustomFieldDefinition> $fields */
        $fields = iterator_to_array(
            $select
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $fields;
    }

    public function findByIds(CustomFieldEntityType $entityType, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<CustomFieldDefinition> $fields */
        $fields = iterator_to_array(
            $this->repository()
                ->select()
                ->where('entity_type', $entityType->value)
                ->andWhere('id', 'IN', $ids)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $fields;
    }

    public function existsByCode(CustomFieldEntityType $entityType, string $code, ?int $exceptId = null): bool
    {
        $select = $this->repository()
            ->select()
            ->where('entity_type', $entityType->value)
            ->andWhere('code', trim($code));

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function existsByName(CustomFieldEntityType $entityType, string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));

        foreach ($this->findAll($entityType, true) as $field) {
            if ($exceptId !== null && $field->getId() === $exceptId) {
                continue;
            }
            if (mb_strtolower(trim($field->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(CustomFieldEntityType $entityType): int
    {
        $max = $this->database
            ->select()
            ->from('custom_field_definitions')
            ->where('entity_type', $entityType->value)
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function save(CustomFieldDefinition $field): void
    {
        $this->persist($field);
    }

    public function delete(CustomFieldDefinition $field): void
    {
        $this->deleteEntity($field);
    }
}
