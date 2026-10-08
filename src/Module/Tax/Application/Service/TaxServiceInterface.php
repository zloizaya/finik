<?php

declare(strict_types=1);

namespace App\Module\Tax\Application\Service;

interface TaxServiceInterface
{
    /**
     * Расчёт налога за период.
     *
     * @param int|array|null $legalEntityId явное юрлицо (int), список доступных
     *   юрлиц restricted-пользователя (array) или null (полный доступ)
     *
     * @throws \App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException
     *   если явно указано несуществующее юрлицо
     *
     * @return array<string, mixed>
     */
    public function calculate(string $from, string $to, int|array|null $legalEntityId = null): array;

    /**
     * Консолидированный расчёт по всем юрлицам в границах scope.
     *
     * @param int|array|null $legalEntityId см. {@see calculate()}
     *
     * @throws \App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException
     *
     * @return array<string, mixed> from/to/total/byEntity[]
     */
    public function consolidated(string $from, string $to, int|array|null $legalEntityId = null): array;
}
