<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

use App\Module\Deal\Domain\Entity\DealCustomFieldValue;

interface DealCustomFieldValueRepositoryInterface
{
    public function findValue(int $fieldId, int $dealId): ?DealCustomFieldValue;

    /**
     * @return list<DealCustomFieldValue>
     */
    public function findByDeal(int $dealId): array;

    /**
     * Загрузка значений пачки сделок одним запросом (без N+1).
     *
     * @param list<int> $dealIds
     *
     * @return array<int, list<DealCustomFieldValue>> ключ — id сделки
     */
    public function findByDeals(array $dealIds): array;

    /**
     * Количество сделок со значением поля. Уникальный индекс
     * `(field_id, deal_id)` гарантирует одну строку на сделку.
     */
    public function countDistinctDeals(int $fieldId): int;

    public function save(DealCustomFieldValue $value): void;

    public function delete(DealCustomFieldValue $value): void;
}
