<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Service;

use DateTimeImmutable;

interface EmployeeScanServiceInterface
{
    /**
     * Эмитит бизнес-события уведомлений по кадровым событиям за горизонт дней.
     *
     * @return int число отправленных событий
     */
    public function scan(DateTimeImmutable $asOf, int $days = 30): int;
}
