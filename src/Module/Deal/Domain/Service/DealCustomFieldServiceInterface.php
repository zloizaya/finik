<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\DealCustomField;

/**
 * Контракт пользовательских полей сделки.
 *
 * Методы `validate*` только валидируют и нормализуют значения, запись
 * выполняет `saveValuesForDeal()` внутри транзакции вызывающего кода.
 * Для точечных изменений (CRM Automation) есть `setValue()`, который
 * открывает собственную транзакцию.
 */
interface DealCustomFieldServiceInterface
{
    /**
     * @return list<DealCustomField>
     */
    public function definitions(bool $includeArchived = false): array;

    public function findById(int $id): DealCustomField;

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data, ?int $actorId = null): DealCustomField;

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data, ?int $actorId = null): DealCustomField;

    /**
     * Удаляет свободное поле или архивирует используемое, сохраняя значения.
     *
     * @return array{archived: bool, usageCount: int}
     */
    public function delete(int $id, ?int $actorId = null): array;

    /**
     * @param list<int> $ids
     *
     * @return list<DealCustomField>
     */
    public function reorder(array $ids, ?int $actorId = null): array;

    /**
     * Значения сделки: code => значение.
     *
     * @return array<string, mixed>
     */
    public function valuesForDeal(int $dealId): array;

    /**
     * Значения пачки сделок одним проходом (без N+1).
     *
     * @param list<int> $dealIds
     *
     * @return array<int, array<string, mixed>>
     */
    public function valuesForDeals(array $dealIds): array;

    /**
     * Проверяет значения при создании: активные обязательные поля и
     * значения по умолчанию. Возвращает нормализованные значения.
     *
     * @param array<string, mixed> $customFields
     *
     * @return array<string, mixed>
     */
    public function validateForCreate(array $customFields): array;

    /**
     * Проверяет только переданные значения (patch-семантика).
     *
     * @param array<string, mixed> $customFields
     *
     * @return array<string, mixed>
     */
    public function validateForUpdate(array $customFields): array;

    /**
     * Записывает нормализованные значения. `null` очищает значение.
     * Транзакцией управляет вызывающий код.
     *
     * @param array<string, mixed> $values
     */
    public function saveValuesForDeal(int $dealId, array $values): void;

    /**
     * Точечная установка значения по коду (для CRM Automation).
     */
    public function setValue(int $dealId, string $code, mixed $value, ?int $actorId = null): void;
}
