<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\ValueObject\DealImportResult;

interface DealImportServiceInterface
{
    /**
     * Максимальное число строк данных в одном файле.
     */
    public const MAX_ROWS = 1000;

    /**
     * Импорт CSV: обязательные колонки `title`, `pipeline`, `stage`.
     *
     * Неизвестные справочники — ошибка строки. `dryRun` выполняет разбор и
     * проверки, но не пишет сделки.
     */
    public function import(string $contents, bool $dryRun = false, ?int $actorId = null): DealImportResult;
}
