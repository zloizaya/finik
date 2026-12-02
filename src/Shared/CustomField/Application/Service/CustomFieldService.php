<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Entity\CustomFieldValueInterface;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Enum\CustomFieldReferenceTarget;
use App\Shared\CustomField\Domain\Enum\CustomFieldType;
use App\Shared\CustomField\Domain\Exception\CustomFieldConflictException;
use App\Shared\CustomField\Domain\Exception\CustomFieldNotFoundException;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use App\Shared\CustomField\Domain\Repository\CustomFieldDefinitionRepositoryInterface;
use App\Shared\CustomField\Domain\Service\CustomFieldReferenceValidatorInterface;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Exception;

use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function filter_var;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_scalar;
use function is_string;
use function mb_strlen;
use function preg_match;
use function sprintf;
use function trim;

/**
 * Пользовательские поля: определения, значения и их валидация.
 *
 * Один сервис обслуживает все типы сущностей; тип передаётся явно и
 * определяет таблицу значений и область уникальности code/name.
 */
final class CustomFieldService implements CustomFieldServiceInterface
{
    private const CODE_PATTERN = '/^[a-z][a-z0-9_]*$/';

    public function __construct(
        private readonly CustomFieldDefinitionRepositoryInterface $fields,
        private readonly CustomFieldValueRepositoryRegistry $values,
        private readonly CustomFieldReferenceValidatorInterface $references,
        private readonly AuditServiceInterface $auditService,
        private readonly DatabaseInterface $database,
    ) {
    }

    public function definitions(CustomFieldEntityType $entityType, bool $includeArchived = false): array
    {
        return $this->fields->findAll($entityType, $includeArchived);
    }

    public function findById(CustomFieldEntityType $entityType, int $id): CustomFieldDefinition
    {
        $field = $this->fields->findById($id);
        if ($field === null || $field->getEntityType() !== $entityType) {
            throw CustomFieldNotFoundException::forId($entityType, $id);
        }

        return $field;
    }

    public function create(CustomFieldEntityType $entityType, array $data, ?int $actorId = null): CustomFieldDefinition
    {
        $code = $this->normalizeCode($data['code'] ?? null);
        $name = $this->normalizeName($data['name'] ?? null);
        $type = $this->normalizeType($data['type'] ?? null);
        $options = $this->normalizeOptions($type, $data['options'] ?? null);
        $defaultValue = $this->normalizeDefaultValue($type, $options, $data['defaultValue'] ?? null);

        if ($this->fields->existsByCode($entityType, $code)) {
            throw CustomFieldConflictException::duplicateCode($entityType, $code);
        }
        if ($this->fields->existsByName($entityType, $name)) {
            throw CustomFieldConflictException::duplicateName($entityType, $name);
        }

        $field = new CustomFieldDefinition(
            entityType: $entityType,
            code: $code,
            name: $name,
            type: $type,
            description: $this->nullableString($data['description'] ?? null),
            options: $options,
            defaultValue: $defaultValue,
            isRequired: $this->boolFlag($data['isRequired'] ?? null, false, 'isRequired'),
            isActive: $this->boolFlag($data['isActive'] ?? null, true, 'isActive'),
            showInCard: $this->boolFlag($data['showInCard'] ?? null, true, 'showInCard'),
            showInForm: $this->boolFlag($data['showInForm'] ?? null, true, 'showInForm'),
            sortOrder: array_key_exists('sortOrder', $data)
                ? $this->sortOrder($data['sortOrder'])
                : $this->fields->maxSortOrder($entityType) + 1,
            createdByUserId: $actorId,
        );

        $this->fields->save($field);
        $this->auditService->log(
            $entityType->definitionAuditType(),
            (string) $field->getId(),
            AuditAction::Create,
            $actorId,
        );

        return $field;
    }

    public function update(
        CustomFieldEntityType $entityType,
        int $id,
        array $data,
        ?int $actorId = null,
    ): CustomFieldDefinition {
        $field = $this->findById($entityType, $id);
        $before = $this->snapshot($field);

        if (array_key_exists('code', $data)) {
            $code = $this->normalizeCode($data['code']);
            if ($code !== $field->getCode()) {
                throw CustomFieldValidationException::forPath(
                    'code',
                    'Custom field code cannot be changed after creation.',
                );
            }
        }

        if (array_key_exists('name', $data)) {
            $name = $this->normalizeName($data['name']);
            if ($this->fields->existsByName($entityType, $name, $id)) {
                throw CustomFieldConflictException::duplicateName($entityType, $name);
            }
            $field->changeName($name);
        }

        $type = $field->getType();
        $typeChanged = false;
        if (array_key_exists('type', $data)) {
            $type = $this->normalizeType($data['type']);
            if ($type !== $field->getType()) {
                $usageCount = $this->values->for($entityType)->countDistinctEntities($id);
                if ($usageCount > 0) {
                    throw CustomFieldConflictException::typeChangeWithValues($entityType, $id, $usageCount);
                }
                $field->changeType($type);
                $typeChanged = true;
            }
        }

        $options = $field->getOptions();
        $optionsChanged = false;
        if (array_key_exists('options', $data)) {
            $options = $this->normalizeOptions($type, $data['options']);
            $field->changeOptions($options);
            $optionsChanged = true;
        } elseif ($typeChanged) {
            // У нового типа опции по умолчанию отсутствуют.
            $options = $this->normalizeOptions($type, null);
            $field->changeOptions($options);
            $optionsChanged = true;
        }

        if (array_key_exists('defaultValue', $data)) {
            $field->changeDefaultValue(
                $this->normalizeDefaultValue($type, $options, $data['defaultValue']),
            );
        } elseif ($typeChanged || $optionsChanged) {
            // Тип/опции изменились — старый default должен остаться валидным.
            $field->changeDefaultValue(
                $this->normalizeDefaultValue($type, $options, $field->getDefaultValue()),
            );
        }

        if (array_key_exists('description', $data)) {
            $field->changeDescription($this->nullableString($data['description']));
        }
        if (array_key_exists('isRequired', $data)) {
            $field->setRequired($this->boolFlag($data['isRequired'], false, 'isRequired'));
        }
        if (array_key_exists('isActive', $data)) {
            $field->setActive($this->boolFlag($data['isActive'], true, 'isActive'));
        }
        if (array_key_exists('showInCard', $data)) {
            $field->setShowInCard($this->boolFlag($data['showInCard'], true, 'showInCard'));
        }
        if (array_key_exists('showInForm', $data)) {
            $field->setShowInForm($this->boolFlag($data['showInForm'], true, 'showInForm'));
        }
        if (array_key_exists('sortOrder', $data)) {
            $field->changeSortOrder($this->sortOrder($data['sortOrder']));
        }

        $this->fields->save($field);
        $changes = $this->auditService->diff($before, $this->snapshot($field));
        if ($changes !== []) {
            $this->auditService->log(
                $entityType->definitionAuditType(),
                (string) $id,
                AuditAction::Update,
                $actorId,
                $changes,
            );
        }

        return $field;
    }

    public function delete(CustomFieldEntityType $entityType, int $id, ?int $actorId = null): array
    {
        $field = $this->findById($entityType, $id);
        $usageCount = $this->values->for($entityType)->countDistinctEntities($id);

        if ($usageCount > 0) {
            if (!$field->isArchived()) {
                $field->archive();
                $this->fields->save($field);
                $this->auditService->log(
                    $entityType->definitionAuditType(),
                    (string) $id,
                    AuditAction::Update,
                    $actorId,
                    ['archived' => ['old' => false, 'new' => true]],
                );
            }

            return ['archived' => true, 'usageCount' => $usageCount];
        }

        $this->fields->delete($field);
        $this->auditService->log(
            $entityType->definitionAuditType(),
            (string) $id,
            AuditAction::Delete,
            $actorId,
        );

        return ['archived' => false, 'usageCount' => 0];
    }

    public function reorder(CustomFieldEntityType $entityType, array $ids, ?int $actorId = null): array
    {
        $ids = $this->normalizeIds($ids, 'fieldIds');
        $fields = [];
        foreach ($this->fields->findByIds($entityType, $ids) as $field) {
            $fields[(int) $field->getId()] = $field;
        }

        $errors = [];
        foreach ($ids as $id) {
            if (!isset($fields[$id])) {
                $errors['fieldIds'] = "{$entityType->label()} {$id} not found.";
            }
        }
        if ($errors !== []) {
            throw CustomFieldValidationException::withErrors($errors);
        }

        $ordered = [];
        $this->database->transaction(function () use ($ids, $fields, &$ordered): void {
            foreach ($ids as $sortOrder => $id) {
                $field = $fields[$id];
                $field->changeSortOrder($sortOrder);
                $this->fields->save($field);
                $ordered[] = $field;
            }
        });

        $this->auditService->log(
            $entityType->definitionAuditType(),
            'reorder',
            AuditAction::Update,
            $actorId,
            ['fieldIds' => ['old' => [], 'new' => $ids]],
        );

        return $ordered;
    }

    public function usageCount(CustomFieldEntityType $entityType, int $fieldId): int
    {
        return $this->values->for($entityType)->countDistinctEntities($fieldId);
    }

    public function valuesForEntity(CustomFieldEntityType $entityType, int $entityId): array
    {
        return $this->valuesForEntities($entityType, [$entityId])[$entityId] ?? [];
    }

    public function valuesForEntities(CustomFieldEntityType $entityType, array $entityIds): array
    {
        $entityIds = array_values(array_unique($entityIds));

        $result = [];
        foreach ($entityIds as $entityId) {
            $result[$entityId] = [];
        }
        if ($entityIds === []) {
            return $result;
        }

        $valueRepository = $this->values->for($entityType);
        $rowsByEntity = $valueRepository->findByEntities($entityIds);
        $fieldIds = [];
        foreach ($rowsByEntity as $rows) {
            foreach ($rows as $row) {
                $fieldIds[$row->getFieldId()] = true;
            }
        }

        $fieldMap = [];
        foreach ($this->fields->findByIds($entityType, array_keys($fieldIds)) as $field) {
            $fieldMap[(int) $field->getId()] = $field;
        }

        foreach ($rowsByEntity as $entityId => $rows) {
            $rowsByField = [];
            foreach ($rows as $row) {
                $rowsByField[$row->getFieldId()] = $row;
            }

            // Стабильный порядок определений (sort_order, id), а не строк значений.
            foreach ($fieldMap as $fieldId => $field) {
                $row = $rowsByField[$fieldId] ?? null;
                if ($row === null || $row->isEmpty()) {
                    continue;
                }
                $result[$entityId][$field->getCode()] = $this->apiValue($field, $row);
            }
        }

        return $result;
    }

    public function validateForCreate(CustomFieldEntityType $entityType, array $customFields): array
    {
        $active = $this->activeFieldsByCode($entityType);
        $errors = [];
        $result = [];

        foreach ($customFields as $code => $value) {
            $field = $active[$code] ?? null;
            if ($field === null) {
                $errors[CustomFieldValidationException::fieldPath($code)]
                    = "{$entityType->label()} \"{$code}\" is unknown, inactive or archived.";
                continue;
            }

            try {
                $normalized = $this->normalizeValue(
                    $field->getType(),
                    $field->getOptions(),
                    $value,
                    CustomFieldValidationException::fieldPath($code),
                );
                if ($normalized === null && $field->isRequired()) {
                    $errors[CustomFieldValidationException::fieldPath($code)]
                        = 'This custom field is required.';
                    continue;
                }
                if ($normalized !== null) {
                    $result[$code] = $normalized;
                }
            } catch (CustomFieldValidationException $exception) {
                $errors += $exception->getErrors();
            }
        }

        foreach ($active as $code => $field) {
            if (array_key_exists($code, $customFields)) {
                continue;
            }

            $default = $field->getDefaultValue();
            if ($default !== null) {
                try {
                    $normalized = $this->normalizeValue(
                        $field->getType(),
                        $field->getOptions(),
                        $default,
                        CustomFieldValidationException::fieldPath($code),
                    );
                    if ($normalized !== null) {
                        $result[$code] = $normalized;
                    }
                } catch (CustomFieldValidationException $exception) {
                    $errors += $exception->getErrors();
                }
                continue;
            }

            if ($field->isRequired()) {
                $errors[CustomFieldValidationException::fieldPath($code)]
                    = 'This custom field is required.';
            }
        }

        if ($errors !== []) {
            throw CustomFieldValidationException::withErrors($errors);
        }

        return $result;
    }

    public function validateForUpdate(CustomFieldEntityType $entityType, array $customFields): array
    {
        $active = $this->activeFieldsByCode($entityType);
        $errors = [];
        $result = [];

        foreach ($customFields as $code => $value) {
            $field = $active[$code] ?? null;
            if ($field === null) {
                $errors[CustomFieldValidationException::fieldPath($code)]
                    = "{$entityType->label()} \"{$code}\" is unknown, inactive or archived.";
                continue;
            }

            try {
                $normalized = $this->normalizeValue(
                    $field->getType(),
                    $field->getOptions(),
                    $value,
                    CustomFieldValidationException::fieldPath($code),
                );
                if ($normalized === null && $field->isRequired()) {
                    $errors[CustomFieldValidationException::fieldPath($code)]
                        = 'This custom field is required.';
                    continue;
                }

                $result[$code] = $normalized;
            } catch (CustomFieldValidationException $exception) {
                $errors += $exception->getErrors();
            }
        }

        if ($errors !== []) {
            throw CustomFieldValidationException::withErrors($errors);
        }

        return $result;
    }

    public function saveValues(CustomFieldEntityType $entityType, int $entityId, array $values): void
    {
        if ($values === []) {
            return;
        }

        $valueRepository = $this->values->for($entityType);
        $byCode = $this->allFieldsByCode($entityType);
        foreach ($values as $code => $value) {
            $field = $byCode[$code] ?? throw CustomFieldNotFoundException::forCode($entityType, $code);
            $fieldId = (int) $field->getId();
            $existing = $valueRepository->findValue($fieldId, $entityId);

            if ($value === null) {
                if ($existing !== null) {
                    $valueRepository->delete($existing);
                }
                continue;
            }

            $entity = $existing ?? $valueRepository->createValue($fieldId, $entityId);
            $this->applyValue($entity, $field, $value);
            $valueRepository->save($entity);
        }
    }

    public function setValue(
        CustomFieldEntityType $entityType,
        int $entityId,
        string $code,
        mixed $value,
        ?int $actorId = null,
    ): void {
        $field = $this->fields->findByCode($entityType, $code);
        if ($field === null || $field->isArchived() || !$field->isActive()) {
            throw CustomFieldValidationException::forField(
                $code,
                "{$entityType->label()} \"{$code}\" is unknown, inactive or archived.",
            );
        }

        $normalized = $this->normalizeValue(
            $field->getType(),
            $field->getOptions(),
            $value,
            CustomFieldValidationException::fieldPath($code),
        );
        if ($normalized === null && $field->isRequired()) {
            throw CustomFieldValidationException::forField(
                $code,
                'This custom field is required.',
            );
        }

        $before = $this->valuesForEntity($entityType, $entityId);
        $this->database->transaction(function () use ($entityType, $entityId, $code, $normalized): void {
            $this->saveValues($entityType, $entityId, [$code => $normalized]);
        });

        $this->auditService->log(
            $entityType->value,
            (string) $entityId,
            AuditAction::Update,
            $actorId,
            [
                'custom.' . $code => [
                    'old' => $before[$code] ?? null,
                    'new' => $normalized,
                ],
            ],
        );
    }

    /**
     * @return array<string, CustomFieldDefinition>
     */
    private function activeFieldsByCode(CustomFieldEntityType $entityType): array
    {
        $result = [];
        foreach ($this->fields->findAll($entityType, false) as $field) {
            if ($field->isActive()) {
                $result[$field->getCode()] = $field;
            }
        }

        return $result;
    }

    /**
     * @return array<string, CustomFieldDefinition>
     */
    private function allFieldsByCode(CustomFieldEntityType $entityType): array
    {
        $result = [];
        foreach ($this->fields->findAll($entityType, true) as $field) {
            $result[$field->getCode()] = $field;
        }

        return $result;
    }

    private function normalizeCode(mixed $value): string
    {
        if (!is_string($value) || preg_match(self::CODE_PATTERN, trim($value)) !== 1) {
            throw CustomFieldValidationException::forPath(
                'code',
                'Code must start with a lowercase letter and contain only a-z, 0-9 and underscore.',
            );
        }

        $code = trim($value);
        if (mb_strlen($code) > 64) {
            throw CustomFieldValidationException::forPath('code', 'Code must not exceed 64 characters.');
        }

        return $code;
    }

    private function normalizeName(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw CustomFieldValidationException::forPath('name', 'Name must not be empty.');
        }

        $name = trim($value);
        if (mb_strlen($name) > 255) {
            throw CustomFieldValidationException::forPath('name', 'Name must not exceed 255 characters.');
        }

        return $name;
    }

    private function normalizeType(mixed $value): CustomFieldType
    {
        if ($value instanceof CustomFieldType) {
            return $value;
        }

        $type = is_string($value) ? CustomFieldType::tryFrom($value) : null;

        return $type ?? throw CustomFieldValidationException::forPath(
            'type',
            'Unknown custom field type.',
        );
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function normalizeOptions(CustomFieldType $type, mixed $raw): ?array
    {
        if ($type->isSelect()) {
            if (!is_array($raw) || $raw === []) {
                throw CustomFieldValidationException::forPath(
                    'options',
                    'Select fields require a non-empty options list.',
                );
            }

            $options = [];
            $seen = [];
            foreach ($raw as $item) {
                [$value, $label] = $this->normalizeOptionItem($item);
                if (isset($seen[$value])) {
                    throw CustomFieldValidationException::forPath(
                        'options',
                        "Duplicate option value \"{$value}\".",
                    );
                }
                $seen[$value] = true;
                $options[] = ['value' => $value, 'label' => $label];
            }

            return $options;
        }

        if ($type === CustomFieldType::Reference) {
            $target = is_array($raw) ? ($raw['target'] ?? null) : null;
            if (!is_string($target) || CustomFieldReferenceTarget::tryFrom($target) === null) {
                throw CustomFieldValidationException::forPath(
                    'options',
                    'Reference fields require options.target from the whitelist: '
                    . implode(', ', CustomFieldReferenceTarget::values()) . '.',
                );
            }

            return ['target' => $target];
        }

        if ($raw !== null && $raw !== []) {
            throw CustomFieldValidationException::forPath(
                'options',
                'Options are supported only for select, multiselect and reference fields.',
            );
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function normalizeOptionItem(mixed $item): array
    {
        if (is_string($item)) {
            $value = trim($item);
            $label = $value;
        } elseif (is_array($item) && isset($item['value']) && is_scalar($item['value']) && !is_bool($item['value'])) {
            $value = trim((string) $item['value']);
            $label = isset($item['label']) && is_scalar($item['label']) && !is_bool($item['label'])
                ? trim((string) $item['label'])
                : $value;
        } else {
            throw CustomFieldValidationException::forPath(
                'options',
                'Each option must be a string or an object with a scalar "value" and optional "label".',
            );
        }

        if ($value === '' || mb_strlen($value) > 128) {
            throw CustomFieldValidationException::forPath(
                'options',
                'Option value must not be empty or exceed 128 characters.',
            );
        }
        if ($label === '' || mb_strlen($label) > 255) {
            throw CustomFieldValidationException::forPath(
                'options',
                'Option label must not be empty or exceed 255 characters.',
            );
        }

        return [$value, $label];
    }

    private function normalizeDefaultValue(
        CustomFieldType $type,
        ?array $options,
        mixed $value,
    ): mixed {
        if ($this->isNullish($value)) {
            return null;
        }

        return $this->normalizeValue($type, $options, $value, 'defaultValue');
    }

    private function normalizeValue(
        CustomFieldType $type,
        ?array $options,
        mixed $value,
        string $path,
    ): mixed {
        if ($this->isNullish($value)) {
            return null;
        }

        return match ($type) {
            CustomFieldType::Text, CustomFieldType::Textarea => $this->normalizeText($value, $path),
            CustomFieldType::Integer => $this->normalizeInteger($value, $path),
            CustomFieldType::Money => $this->normalizeMoney($value, $path),
            CustomFieldType::Number => $this->normalizeNumber($value, $path),
            CustomFieldType::Boolean => $this->normalizeBoolean($value, $path),
            CustomFieldType::Date => $this->normalizeDate($value, $path),
            CustomFieldType::Datetime => $this->normalizeDatetime($value, $path),
            CustomFieldType::Select => $this->normalizeSelect($value, $options, $path),
            CustomFieldType::Multiselect => $this->normalizeMultiselect($value, $options, $path),
            CustomFieldType::Reference => $this->normalizeReference($value, $options, $path),
        };
    }

    private function normalizeText(mixed $value, string $path): string
    {
        if (!is_string($value)) {
            throw CustomFieldValidationException::forPath($path, 'Value must be a string.');
        }

        $value = trim($value);

        return $value === '' ? throw CustomFieldValidationException::forPath($path, 'Value must not be empty.') : $value;
    }

    private function normalizeInteger(mixed $value, string $path): int
    {
        $integer = $this->integerValue($value);

        return $integer ?? throw CustomFieldValidationException::forPath($path, 'Value must be an integer.');
    }

    private function normalizeMoney(mixed $value, string $path): int
    {
        $integer = $this->integerValue($value);
        if ($integer === null) {
            throw CustomFieldValidationException::forPath($path, 'Money value must be integer kopecks.');
        }
        if ($integer < 0) {
            throw CustomFieldValidationException::forPath($path, 'Money value must not be negative.');
        }

        return $integer;
    }

    private function normalizeNumber(mixed $value, string $path): string
    {
        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_float($value)) {
            if (!is_finite($value)) {
                throw CustomFieldValidationException::forPath($path, 'Value must be a finite number.');
            }
            $raw = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
            $raw = $raw === '' || $raw === '-' ? '0' : $raw;
        } elseif (is_string($value)) {
            $raw = trim($value);
        } else {
            throw CustomFieldValidationException::forPath($path, 'Value must be a number.');
        }

        if (preg_match('/^-?\d{1,14}(\.\d{1,6})?$/', $raw) !== 1) {
            throw CustomFieldValidationException::forPath(
                $path,
                'Value must have at most 14 integer digits and 6 fractional digits.',
            );
        }

        return $raw;
    }

    private function normalizeBoolean(mixed $value, string $path): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 1 || $value === '1' || $value === 'true') {
            return true;
        }
        if ($value === 0 || $value === '0' || $value === 'false') {
            return false;
        }

        throw CustomFieldValidationException::forPath($path, 'Value must be a boolean.');
    }

    private function normalizeDate(mixed $value, string $path): string
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->format('Y-m-d');
        }
        if (!is_string($value) || trim($value) === '') {
            throw CustomFieldValidationException::forPath($path, 'Date must be in Y-m-d format.');
        }

        $raw = trim($value);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if ($date === false || $date->format('Y-m-d') !== $raw) {
            throw CustomFieldValidationException::forPath($path, 'Date must be in Y-m-d format.');
        }

        return $raw;
    }

    private function normalizeDatetime(mixed $value, string $path): string
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->format(DATE_ATOM);
        }
        if (!is_string($value) || trim($value) === '') {
            throw CustomFieldValidationException::forPath($path, 'Value must be an ISO 8601 datetime.');
        }

        $raw = trim($value);
        if (
            preg_match(
                '/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?$/',
                $raw,
            ) !== 1
        ) {
            throw CustomFieldValidationException::forPath($path, 'Value must be an ISO 8601 datetime.');
        }

        try {
            return (new DateTimeImmutable($raw))->format(DATE_ATOM);
        } catch (Exception) {
            throw CustomFieldValidationException::forPath($path, 'Value must be an ISO 8601 datetime.');
        }
    }

    /**
     * @param array<array-key, mixed>|null $options
     */
    private function normalizeSelect(mixed $value, ?array $options, string $path): string
    {
        if (!is_scalar($value) || is_bool($value)) {
            throw CustomFieldValidationException::forPath($path, 'Value must be one of the select options.');
        }

        $value = trim((string) $value);
        if (!in_array($value, $this->optionValues($options), true)) {
            throw CustomFieldValidationException::forPath($path, "Value \"{$value}\" is not a valid option.");
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed>|null $options
     *
     * @return list<string>
     */
    private function normalizeMultiselect(mixed $value, ?array $options, string $path): array
    {
        if (!is_array($value)) {
            throw CustomFieldValidationException::forPath($path, 'Value must be an array of option values.');
        }

        $allowed = $this->optionValues($options);
        $result = [];
        foreach ($value as $item) {
            if (!is_scalar($item) || is_bool($item)) {
                throw CustomFieldValidationException::forPath($path, 'Each value must be a string option.');
            }
            $item = trim((string) $item);
            if (!in_array($item, $allowed, true)) {
                throw CustomFieldValidationException::forPath($path, "Value \"{$item}\" is not a valid option.");
            }
            if (!in_array($item, $result, true)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed>|null $options
     */
    private function normalizeReference(mixed $value, ?array $options, string $path): int
    {
        $id = $this->integerValue($value);
        if ($id === null || $id < 1) {
            throw CustomFieldValidationException::forPath($path, 'Reference value must be a positive id.');
        }

        $target = is_array($options) && isset($options['target']) && is_string($options['target'])
            ? CustomFieldReferenceTarget::tryFrom($options['target'])
            : null;
        if ($target === null) {
            throw CustomFieldValidationException::forPath($path, 'Reference target is not configured.');
        }

        if (!$this->references->exists($target, $id)) {
            throw CustomFieldValidationException::forPath(
                $path,
                "Reference target {$target->value} with id {$id} not found.",
            );
        }

        return $id;
    }

    /**
     * @param array<array-key, mixed>|null $options
     *
     * @return list<string>
     */
    private function optionValues(?array $options): array
    {
        if (!is_array($options)) {
            return [];
        }

        $values = [];
        foreach ($options as $option) {
            if (is_array($option) && isset($option['value'])) {
                $values[] = (string) $option['value'];
            }
        }

        return $values;
    }

    private function integerValue(mixed $value): ?int
    {
        if (is_bool($value) || is_float($value)) {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        return $parsed === false ? null : $parsed;
    }

    private function boolFlag(mixed $value, bool $default, string $path): bool
    {
        if ($value === null) {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 1 || $value === '1' || $value === 'true') {
            return true;
        }
        if ($value === 0 || $value === '0' || $value === 'false') {
            return false;
        }

        throw CustomFieldValidationException::forPath($path, 'Value must be a boolean.');
    }

    private function sortOrder(mixed $value): int
    {
        $sortOrder = $this->integerValue($value);
        if ($sortOrder === null || $sortOrder < 0) {
            throw CustomFieldValidationException::forPath('sortOrder', 'Sort order must be a non-negative integer.');
        }

        return $sortOrder;
    }

    /**
     * @param array<array-key, mixed> $ids
     *
     * @return list<int>
     */
    private function normalizeIds(array $ids, string $path): array
    {
        $result = [];
        foreach ($ids as $id) {
            $value = $this->integerValue($id);
            if ($value === null || $value < 1) {
                throw CustomFieldValidationException::forPath($path, 'Each id must be a positive integer.');
            }
            if (!in_array($value, $result, true)) {
                $result[] = $value;
            }
        }

        if ($result === []) {
            throw CustomFieldValidationException::forPath($path, 'At least one id is required.');
        }

        return $result;
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function isNullish(mixed $value): bool
    {
        return $value === null
            || (is_string($value) && trim($value) === '')
            || (is_array($value) && $value === []);
    }

    private function applyValue(
        CustomFieldValueInterface $entity,
        CustomFieldDefinition $field,
        mixed $value,
    ): void {
        match ($field->getType()) {
            CustomFieldType::Text,
            CustomFieldType::Textarea,
            CustomFieldType::Select => $entity->setText((string) $value),
            CustomFieldType::Integer,
            CustomFieldType::Money,
            CustomFieldType::Reference => $entity->setNumber((int) $value),
            CustomFieldType::Number => $entity->setDecimal((string) $value),
            CustomFieldType::Boolean => $entity->setBoolean((bool) $value),
            CustomFieldType::Date => $entity->setDate(new DateTimeImmutable((string) $value)),
            CustomFieldType::Datetime => $entity->setDatetime(new DateTimeImmutable((string) $value)),
            CustomFieldType::Multiselect => $entity->setJson((array) $value),
        };
    }

    private function apiValue(CustomFieldDefinition $field, CustomFieldValueInterface $row): mixed
    {
        return match ($field->getType()) {
            CustomFieldType::Text,
            CustomFieldType::Textarea,
            CustomFieldType::Select => $row->getValueText(),
            CustomFieldType::Integer,
            CustomFieldType::Money,
            CustomFieldType::Reference => $row->getValueNumber(),
            CustomFieldType::Number => $row->getValueDecimal() === null ? null : (float) $row->getValueDecimal(),
            CustomFieldType::Boolean => $row->getValueBoolean(),
            CustomFieldType::Date => $row->getValueDate()?->format('Y-m-d'),
            CustomFieldType::Datetime => $row->getValueDatetime()?->format(DATE_ATOM),
            CustomFieldType::Multiselect => $row->getValueJson() ?? [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(CustomFieldDefinition $field): array
    {
        return [
            'entityType' => $field->getEntityType()->value,
            'code' => $field->getCode(),
            'name' => $field->getName(),
            'type' => $field->getType()->value,
            'description' => $field->getDescription(),
            'options' => $field->getOptions(),
            'defaultValue' => $field->getDefaultValue(),
            'isRequired' => $field->isRequired(),
            'isActive' => $field->isActive(),
            'showInCard' => $field->isShowInCard(),
            'showInForm' => $field->isShowInForm(),
            'sortOrder' => $field->getSortOrder(),
            'archivedAt' => $field->getArchivedAt()?->format(DATE_ATOM),
        ];
    }
}
