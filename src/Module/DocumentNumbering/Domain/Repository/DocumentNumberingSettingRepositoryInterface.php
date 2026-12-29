<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Domain\Repository;

use App\Module\DocumentNumbering\Domain\Entity\DocumentNumberingSetting;

interface DocumentNumberingSettingRepositoryInterface
{
    /** @return list<DocumentNumberingSetting> */
    public function findAll(): array;

    public function findByType(string $documentType): ?DocumentNumberingSetting;

    public function save(DocumentNumberingSetting $setting): void;

    public function delete(DocumentNumberingSetting $setting): void;
}
