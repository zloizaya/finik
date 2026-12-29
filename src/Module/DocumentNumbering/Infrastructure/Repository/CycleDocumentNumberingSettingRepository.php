<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Infrastructure\Repository;

use App\Module\DocumentNumbering\Domain\Entity\DocumentNumberingSetting;
use App\Module\DocumentNumbering\Domain\Repository\DocumentNumberingSettingRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleDocumentNumberingSettingRepository extends AbstractCycleRepository implements DocumentNumberingSettingRepositoryInterface
{
    protected function entityClass(): string
    {
        return DocumentNumberingSetting::class;
    }

    public function findAll(): array
    {
        /** @var list<DocumentNumberingSetting> $items */
        $items = iterator_to_array(
            $this->repository()->select()->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $items;
    }

    public function findByType(string $documentType): ?DocumentNumberingSetting
    {
        $setting = $this->repository()->select()->where('document_type', $documentType)->fetchOne();

        return $setting instanceof DocumentNumberingSetting ? $setting : null;
    }

    public function save(DocumentNumberingSetting $setting): void
    {
        $this->persist($setting);
    }

    public function delete(DocumentNumberingSetting $setting): void
    {
        $this->deleteEntity($setting);
    }
}
