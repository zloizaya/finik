<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\ValueObject\DealExportRow;

interface DealExportServiceInterface
{
    public const FORMAT_CSV = 'csv';
    public const FORMAT_XLSX = 'xlsx';

    /**
     * Плоские строки выгрузки в стабильном порядке (`id ASC`).
     *
     * @param array{
     *     pipelineId?: int,
     *     stageId?: int,
     *     typeId?: int,
     *     tagId?: int,
     *     responsibleId?: int,
     *     counterpartyId?: int,
     *     status?: DealStatus,
     *     search?: string
     * } $filters
     *
     * @return list<DealExportRow>
     */
    public function collect(array $filters = []): array;

    /**
     * CSV (`;`, UTF-8 BOM, защита от формул) либо XLSX (PhpSpreadsheet).
     *
     * @param array{
     *     pipelineId?: int,
     *     stageId?: int,
     *     typeId?: int,
     *     tagId?: int,
     *     responsibleId?: int,
     *     counterpartyId?: int,
     *     status?: DealStatus,
     *     search?: string
     * } $filters
     */
    public function export(string $format = self::FORMAT_CSV, array $filters = []): string;

    /**
     * Имя файла для `Content-Disposition`.
     */
    public function filename(string $format = self::FORMAT_CSV): string;

    /**
     * MIME-тип выгрузки.
     */
    public function mimeType(string $format = self::FORMAT_CSV): string;
}
