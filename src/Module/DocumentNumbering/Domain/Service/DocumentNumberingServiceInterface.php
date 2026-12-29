<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Domain\Service;

use App\Module\DocumentNumbering\Domain\Exception\DocumentNumberingException;
use DateTimeImmutable;

interface DocumentNumberingServiceInterface
{
    /** @return list<array<string, mixed>> */
    public function allSettings(?DateTimeImmutable $date = null): array;

    /** @return array<string, mixed> */
    public function getSetting(string $documentType, ?DateTimeImmutable $date = null): array;

    /** @param array<string, mixed> $data
     * @return array<string, mixed> */
    public function save(string $documentType, array $data): array;

    /** @return array<string, mixed> */
    public function reset(string $documentType): array;

    public function isEnabled(string $documentType): bool;

    /** @throws DocumentNumberingException */
    public function generate(string $documentType, DateTimeImmutable $date): string;

    /**
     * Следующий номер по шаблону без изменения счётчика.
     * $offset позволяет получить последующие номера (для подбора свободного SKU).
     *
     * @throws DocumentNumberingException
     */
    public function preview(string $documentType, DateTimeImmutable $date, int $offset = 0): string;
}
