<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Service;

use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;

/**
 * Общий контракт определений и значений пользовательских полей.
 *
 * Методы `validate*` только валидируют и нормализуют значения, запись
 * выполняет `saveValues()` внутри транзакции вызывающего кода.
 * Для точечных изменений (CRM Automation) есть `setValue()`, который
 * открывает собственную транзакцию.
 */
interface CustomFieldServiceInterface
{
    /**
     * @return list<CustomFieldDefinition>
     */
    public function definitions(CustomFieldEntityType $entityType, bool $includeArchived = false): array;

    public function findById(CustomFieldEntityType $entityType, int $id): CustomFieldDefinition;

    /**
     * @param array<string, mixed> $data
     */
    public function create(
        CustomFieldEntityType $entityType,
        array $data,
        ?int $actorId = null,
    ): CustomFieldDefinition;

    /**
     * @param array<string, mixed> $data
     */
    public function update(
        CustomFieldEntityType $entityType,
        int $id,
        array $data,
        ?int $actorId = null,
    ): CustomFieldDefinition;

    /**
     * Удаляет свободное поле или архивирует используемое, сохраняя значения.
     *
     * @return array{archived: bool, usageCount: int}
     */
    public function delete(CustomFieldEntityType $entityType, int $id, ?int $actorId = null): array;

    /**
     * @param list<int> $ids
     *
     * @return list<CustomFieldDefinition>
     */
    public function reorder(
        CustomFieldEntityType $entityType,
        array $ids,
        ?int $actorId = null,
    ): array;

    public function usageCount(CustomFieldEntityType $entityType, int $fieldId): int;

    /**
     * Значения сущности: code => значение.
     *
     * @return array<string, mixed>
     */
    public function valuesForEntity(CustomFieldEntityType $entityType, int $entityId): array;

    /**
     * Значения пачки сущностей одним проходом (без N+1).
     *
     * @param list<int> $entityIds
     *
     * @return array<int, array<string, mixed>>
     */
    public function valuesForEntities(CustomFieldEntityType $entityType, array $entityIds): array;

    /**
     * Проверяет значения при создании: активные обязательные поля и
     * значения по умолчанию. Возвращает нормализованные значения.
     *
     * @param array<string, mixed> $customFields
     *
     * @return array<string, mixed>
     */
    public function validateForCreate(CustomFieldEntityType $entityType, array $customFields): array;

    /**
     * Проверяет только переданные значения (patch-семантика).
     *
     * @param array<string, mixed> $customFields
     *
     * @return array<string, mixed>
     */
    public function validateForUpdate(CustomFieldEntityType $entityType, array $customFields): array;

    /**
     * Записывает нормализованные значения. `null` очищает значение.
     * Транзакцией управляет вызывающий код.
     *
     * @param array<string, mixed> $values
     */
    public function saveValues(CustomFieldEntityType $entityType, int $entityId, array $values): void;

    /**
     * Точечная установка значения по коду (для CRM Automation).
     */
    public function setValue(
        CustomFieldEntityType $entityType,
        int $entityId,
        string $code,
        mixed $value,
        ?int $actorId = null,
    ): void;
}
