<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Entity\DealCustomField;
use App\Module\Deal\Domain\Entity\DealCustomFieldValue;
use App\Module\Deal\Domain\Enum\DealCustomFieldReferenceTarget;
use App\Module\Deal\Domain\Enum\DealCustomFieldType;
use App\Module\Deal\Domain\Exception\DealCustomFieldConflictException;
use App\Module\Deal\Domain\Exception\DealCustomFieldNotFoundException;
use App\Module\Deal\Domain\Exception\DealCustomFieldValidationException;
use App\Module\Deal\Domain\Repository\DealCustomFieldRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealCustomFieldValueRepositoryInterface;
use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Exception;

use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function count;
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
use function strtolower;
use function trim;

/**
 * Пользовательские поля сделок: определения, значения и их валидация.
 */
final class DealCustomFieldService implements DealCustomFieldServiceInterface
{
    private const ENTITY_TYPE = 'deal_custom_field';
    private const CODE_PATTERN = '/^[a-z][a-z0-9_]*$/';

    public function __construct(
        private readonly DealCustomFieldRepositoryInterface $fields,
        private readonly DealCustomFieldValueRepositoryInterface $values,
        private readonly UserRepositoryInterface $users,
        private readonly CounterpartyRepositoryInterface $counterparties,
        private readonly ProjectRepositoryInterface $projects,
        private readonly ContractRepositoryInterface $contracts,
        private readonly LegalEntityRepositoryInterface $legalEntities,
        private readonly AuditServiceInterface $auditService,
        private readonly DatabaseInterface $database,
    ) {
    }

    public function definitions(bool $includeArchived = false): array
    {
        return $this->fields->findAll($includeArchived);
    }

    public function findById(int $id): DealCustomField
    {
        return $this->fields->findById($id) ?? throw DealCustomFieldNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): DealCustomField
    {
        $code = $this->normalizeCode($data['code'] ?? null);
        $name = $this->normalizeName($data['name'] ?? null);
        $type = $this->normalizeType($data['type'] ?? null);
        $options = $this->normalizeOptions($type, $data['options'] ?? null);
        $defaultValue = $this->normalizeDefaultValue($type, $options, $data['defaultValue'] ?? null);

        if ($this->fields->existsByCode($code)) {
            throw DealCustomFieldConflictException::duplicateCode($code);
        }
        if ($this->fields->existsByName($name)) {
            throw DealCustomFieldConflictException::duplicateName($name);
        }

        $field = new DealCustomField(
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
                : $this->fields->maxSortOrder() + 1,
            createdByUserId: $actorId,
        );

        $this->fields->save($field);
        $this->auditService->log(self::ENTITY_TYPE, (string) $field->getId(), AuditAction::Create, $actorId);

        return $field;
    }

    public function update(int $id, array $data, ?int $actorId = null): DealCustomField
    {
        $field = $this->findById($id);
        $before = $this->snapshot($field);

        if (array_key_exists('code', $data)) {
            $code = $this->normalizeCode($data['code']);
            if ($code !== $field->getCode()) {
                throw DealCustomFieldValidationException::forPath(
                    'code',
                    'Deal custom field code cannot be changed after creation.',
                );
            }
        }

        if (array_key_exists('name', $data)) {
            $name = $this->normalizeName($data['name']);
            if ($this->fields->existsByName($name, $id)) {
                throw DealCustomFieldConflictException::duplicateName($name);
            }
            $field->changeName($name);
        }

        $type = $field->getType();
        $typeChanged = false;
        if (array_key_exists('type', $data)) {
            $type = $this->normalizeType($data['type']);
            if ($type !== $field->getType()) {
                $usageCount = $this->values->countDistinctDeals($id);
                if ($usageCount > 0) {
                    throw DealCustomFieldConflictException::typeChangeWithValues($id, $usageCount);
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
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        return $field;
    }

    public function delete(int $id, ?int $actorId = null): array
    {
        $field = $this->findById($id);
        $usageCount = $this->values->countDistinctDeals($id);

        if ($usageCount > 0) {
            if (!$field->isArchived()) {
                $field->archive();
                $this->fields->save($field);
                $this->auditService->log(
                    self::ENTITY_TYPE,
                    (string) $id,
                    AuditAction::Update,
                    $actorId,
                    ['archived' => ['old' => false, 'new' => true]],
                );
            }

            return ['archived' => true, 'usageCount' => $usageCount];
        }

        $this->fields->delete($field);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);

        return ['archived' => false, 'usageCount' => 0];
    }

    public function reorder(array $ids, ?int $actorId = null): array
    {
        $ids = $this->normalizeIds($ids, 'fieldIds');
        $fields = [];
        foreach ($this->fields->findByIds($ids) as $field) {
            $fields[(int) $field->getId()] = $field;
        }

        $errors = [];
        foreach ($ids as $id) {
            if (!isset($fields[$id])) {
                $errors['fieldIds'] = "Deal custom field {$id} not found.";
            }
        }
        if ($errors !== []) {
            throw DealCustomFieldValidationException::withErrors($errors);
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
            self::ENTITY_TYPE,
            'reorder',
            AuditAction::Update,
            $actorId,
            ['fieldIds' => ['old' => [], 'new' => $ids]],
        );

        return $ordered;
    }

    public function valuesForDeal(int $dealId): array
    {
        return $this->valuesForDeals([$dealId])[$dealId] ?? [];
    }

    public function valuesForDeals(array $dealIds): array
    {
        $dealIds = array_values(array_unique($dealIds));

        $result = [];
        foreach ($dealIds as $dealId) {
            $result[$dealId] = [];
        }
        if ($dealIds === []) {
            return $result;
        }

        $rowsByDeal = $this->values->findByDeals($dealIds);
        $fieldIds = [];
        foreach ($rowsByDeal as $rows) {
            foreach ($rows as $row) {
                $fieldIds[$row->getFieldId()] = true;
            }
        }

        $fieldMap = [];
        foreach ($this->fields->findByIds(array_keys($fieldIds)) as $field) {
            $fieldMap[(int) $field->getId()] = $field;
        }

        foreach ($rowsByDeal as $dealId => $rows) {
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
                $result[$dealId][$field->getCode()] = $this->apiValue($field, $row);
            }
        }

        return $result;
    }

    public function validateForCreate(array $customFields): array
    {
        $active = $this->activeFieldsByCode();
        $errors = [];
        $result = [];

        foreach ($customFields as $code => $value) {
            $field = $active[$code] ?? null;
            if ($field === null) {
                $errors[DealCustomFieldValidationException::fieldPath($code)]
                    = "Deal custom field \"{$code}\" is unknown, inactive or archived.";
                continue;
            }

            try {
                $normalized = $this->normalizeValue(
                    $field->getType(),
                    $field->getOptions(),
                    $value,
                    DealCustomFieldValidationException::fieldPath($code),
                );
                if ($normalized === null && $field->isRequired()) {
                    $errors[DealCustomFieldValidationException::fieldPath($code)]
                        = 'This custom field is required.';
                    continue;
                }
                if ($normalized !== null) {
                    $result[$code] = $normalized;
                }
            } catch (DealCustomFieldValidationException $exception) {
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
                        DealCustomFieldValidationException::fieldPath($code),
                    );
                    if ($normalized !== null) {
                        $result[$code] = $normalized;
                    }
                } catch (DealCustomFieldValidationException $exception) {
                    $errors += $exception->getErrors();
                }
                continue;
            }

            if ($field->isRequired()) {
                $errors[DealCustomFieldValidationException::fieldPath($code)]
                    = 'This custom field is required.';
            }
        }

        if ($errors !== []) {
            throw DealCustomFieldValidationException::withErrors($errors);
        }

        return $result;
    }

    public function validateForUpdate(array $customFields): array
    {
        $active = $this->activeFieldsByCode();
        $errors = [];
        $result = [];

        foreach ($customFields as $code => $value) {
            $field = $active[$code] ?? null;
            if ($field === null) {
                $errors[DealCustomFieldValidationException::fieldPath($code)]
                    = "Deal custom field \"{$code}\" is unknown, inactive or archived.";
                continue;
            }

            try {
                $normalized = $this->normalizeValue(
                    $field->getType(),
                    $field->getOptions(),
                    $value,
                    DealCustomFieldValidationException::fieldPath($code),
                );
                if ($normalized === null && $field->isRequired()) {
                    $errors[DealCustomFieldValidationException::fieldPath($code)]
                        = 'This custom field is required.';
                    continue;
                }

                $result[$code] = $normalized;
            } catch (DealCustomFieldValidationException $exception) {
                $errors += $exception->getErrors();
            }
        }

        if ($errors !== []) {
            throw DealCustomFieldValidationException::withErrors($errors);
        }

        return $result;
    }

    public function saveValuesForDeal(int $dealId, array $values): void
    {
        if ($values === []) {
            return;
        }

        $byCode = $this->allFieldsByCode();
        foreach ($values as $code => $value) {
            $field = $byCode[$code] ?? throw DealCustomFieldNotFoundException::forCode($code);
            $fieldId = (int) $field->getId();
            $existing = $this->values->findValue($fieldId, $dealId);

            if ($value === null) {
                if ($existing !== null) {
                    $this->values->delete($existing);
                }
                continue;
            }

            $entity = $existing ?? new DealCustomFieldValue($fieldId, $dealId);
            $this->applyValue($entity, $field, $value);
            $this->values->save($entity);
        }
    }

    public function setValue(int $dealId, string $code, mixed $value, ?int $actorId = null): void
    {
        $field = $this->fields->findByCode($code);
        if ($field === null || $field->isArchived() || !$field->isActive()) {
            throw DealCustomFieldValidationException::forField(
                $code,
                "Deal custom field \"{$code}\" is unknown, inactive or archived.",
            );
        }

        $normalized = $this->normalizeValue(
            $field->getType(),
            $field->getOptions(),
            $value,
            DealCustomFieldValidationException::fieldPath($code),
        );
        if ($normalized === null && $field->isRequired()) {
            throw DealCustomFieldValidationException::forField(
                $code,
                'This custom field is required.',
            );
        }

        $before = $this->valuesForDeal($dealId);
        $this->database->transaction(function () use ($dealId, $code, $normalized): void {
            $this->saveValuesForDeal($dealId, [$code => $normalized]);
        });

        $this->auditService->log(
            'deal',
            (string) $dealId,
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
     * @return array<string, DealCustomField>
     */
    private function activeFieldsByCode(): array
    {
        $result = [];
        foreach ($this->fields->findAll(false) as $field) {
            if ($field->isActive()) {
                $result[$field->getCode()] = $field;
            }
        }

        return $result;
    }

    /**
     * @return array<string, DealCustomField>
     */
    private function allFieldsByCode(): array
    {
        $result = [];
        foreach ($this->fields->findAll(true) as $field) {
            $result[$field->getCode()] = $field;
        }

        return $result;
    }

    private function normalizeCode(mixed $value): string
    {
        if (!is_string($value) || preg_match(self::CODE_PATTERN, trim($value)) !== 1) {
            throw DealCustomFieldValidationException::forPath(
                'code',
                'Code must start with a lowercase letter and contain only a-z, 0-9 and underscore.',
            );
        }

        $code = trim($value);
        if (mb_strlen($code) > 64) {
            throw DealCustomFieldValidationException::forPath('code', 'Code must not exceed 64 characters.');
        }

        return $code;
    }

    private function normalizeName(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw DealCustomFieldValidationException::forPath('name', 'Name must not be empty.');
        }

        $name = trim($value);
        if (mb_strlen($name) > 255) {
            throw DealCustomFieldValidationException::forPath('name', 'Name must not exceed 255 characters.');
        }

        return $name;
    }

    private function normalizeType(mixed $value): DealCustomFieldType
    {
        if ($value instanceof DealCustomFieldType) {
            return $value;
        }

        $type = is_string($value) ? DealCustomFieldType::tryFrom($value) : null;

        return $type ?? throw DealCustomFieldValidationException::forPath(
            'type',
            'Unknown custom field type.',
        );
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function normalizeOptions(DealCustomFieldType $type, mixed $raw): ?array
    {
        if ($type->isSelect()) {
            if (!is_array($raw) || $raw === []) {
                throw DealCustomFieldValidationException::forPath(
                    'options',
                    'Select fields require a non-empty options list.',
                );
            }

            $options = [];
            $seen = [];
            foreach ($raw as $item) {
                [$value, $label] = $this->normalizeOptionItem($item);
                if (isset($seen[$value])) {
                    throw DealCustomFieldValidationException::forPath(
                        'options',
                        "Duplicate option value \"{$value}\".",
                    );
                }
                $seen[$value] = true;
                $options[] = ['value' => $value, 'label' => $label];
            }

            return $options;
        }

        if ($type === DealCustomFieldType::Reference) {
            $target = is_array($raw) ? ($raw['target'] ?? null) : null;
            if (!is_string($target) || DealCustomFieldReferenceTarget::tryFrom($target) === null) {
                throw DealCustomFieldValidationException::forPath(
                    'options',
                    'Reference fields require options.target from the whitelist: '
                    . implode(', ', DealCustomFieldReferenceTarget::values()) . '.',
                );
            }

            return ['target' => $target];
        }

        if ($raw !== null && $raw !== []) {
            throw DealCustomFieldValidationException::forPath(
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
            throw DealCustomFieldValidationException::forPath(
                'options',
                'Each option must be a string or an object with a scalar "value" and optional "label".',
            );
        }

        if ($value === '' || mb_strlen($value) > 128) {
            throw DealCustomFieldValidationException::forPath(
                'options',
                'Option value must not be empty or exceed 128 characters.',
            );
        }
        if ($label === '' || mb_strlen($label) > 255) {
            throw DealCustomFieldValidationException::forPath(
                'options',
                'Option label must not be empty or exceed 255 characters.',
            );
        }

        return [$value, $label];
    }

    private function normalizeDefaultValue(
        DealCustomFieldType $type,
        ?array $options,
        mixed $value,
    ): mixed {
        if ($this->isNullish($value)) {
            return null;
        }

        return $this->normalizeValue($type, $options, $value, 'defaultValue');
    }

    private function normalizeValue(
        DealCustomFieldType $type,
        ?array $options,
        mixed $value,
        string $path,
    ): mixed {
        if ($this->isNullish($value)) {
            return null;
        }

        return match ($type) {
            DealCustomFieldType::Text, DealCustomFieldType::Textarea => $this->normalizeText($value, $path),
            DealCustomFieldType::Integer => $this->normalizeInteger($value, $path),
            DealCustomFieldType::Money => $this->normalizeMoney($value, $path),
            DealCustomFieldType::Number => $this->normalizeNumber($value, $path),
            DealCustomFieldType::Boolean => $this->normalizeBoolean($value, $path),
            DealCustomFieldType::Date => $this->normalizeDate($value, $path),
            DealCustomFieldType::Datetime => $this->normalizeDatetime($value, $path),
            DealCustomFieldType::Select => $this->normalizeSelect($value, $options, $path),
            DealCustomFieldType::Multiselect => $this->normalizeMultiselect($value, $options, $path),
            DealCustomFieldType::Reference => $this->normalizeReference($value, $options, $path),
        };
    }

    private function normalizeText(mixed $value, string $path): string
    {
        if (!is_string($value)) {
            throw DealCustomFieldValidationException::forPath($path, 'Value must be a string.');
        }

        $value = trim($value);

        return $value === '' ? throw DealCustomFieldValidationException::forPath($path, 'Value must not be empty.') : $value;
    }

    private function normalizeInteger(mixed $value, string $path): int
    {
        $integer = $this->integerValue($value);

        return $integer ?? throw DealCustomFieldValidationException::forPath($path, 'Value must be an integer.');
    }

    private function normalizeMoney(mixed $value, string $path): int
    {
        $integer = $this->integerValue($value);
        if ($integer === null) {
            throw DealCustomFieldValidationException::forPath($path, 'Money value must be integer kopecks.');
        }
        if ($integer < 0) {
            throw DealCustomFieldValidationException::forPath($path, 'Money value must not be negative.');
        }

        return $integer;
    }

    private function normalizeNumber(mixed $value, string $path): string
    {
        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_float($value)) {
            if (!is_finite($value)) {
                throw DealCustomFieldValidationException::forPath($path, 'Value must be a finite number.');
            }
            $raw = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
            $raw = $raw === '' || $raw === '-' ? '0' : $raw;
        } elseif (is_string($value)) {
            $raw = trim($value);
        } else {
            throw DealCustomFieldValidationException::forPath($path, 'Value must be a number.');
        }

        if (preg_match('/^-?\d{1,14}(\.\d{1,6})?$/', $raw) !== 1) {
            throw DealCustomFieldValidationException::forPath(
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

        throw DealCustomFieldValidationException::forPath($path, 'Value must be a boolean.');
    }

    private function normalizeDate(mixed $value, string $path): string
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->format('Y-m-d');
        }
        if (!is_string($value) || trim($value) === '') {
            throw DealCustomFieldValidationException::forPath($path, 'Date must be in Y-m-d format.');
        }

        $raw = trim($value);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if ($date === false || $date->format('Y-m-d') !== $raw) {
            throw DealCustomFieldValidationException::forPath($path, 'Date must be in Y-m-d format.');
        }

        return $raw;
    }

    private function normalizeDatetime(mixed $value, string $path): string
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->format(DATE_ATOM);
        }
        if (!is_string($value) || trim($value) === '') {
            throw DealCustomFieldValidationException::forPath($path, 'Value must be an ISO 8601 datetime.');
        }

        $raw = trim($value);
        if (
            preg_match(
                '/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?$/',
                $raw,
            ) !== 1
        ) {
            throw DealCustomFieldValidationException::forPath($path, 'Value must be an ISO 8601 datetime.');
        }

        try {
            return (new DateTimeImmutable($raw))->format(DATE_ATOM);
        } catch (Exception) {
            throw DealCustomFieldValidationException::forPath($path, 'Value must be an ISO 8601 datetime.');
        }
    }

    /**
     * @param array<array-key, mixed>|null $options
     */
    private function normalizeSelect(mixed $value, ?array $options, string $path): string
    {
        if (!is_scalar($value) || is_bool($value)) {
            throw DealCustomFieldValidationException::forPath($path, 'Value must be one of the select options.');
        }

        $value = trim((string) $value);
        if (!in_array($value, $this->optionValues($options), true)) {
            throw DealCustomFieldValidationException::forPath($path, "Value \"{$value}\" is not a valid option.");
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
            throw DealCustomFieldValidationException::forPath($path, 'Value must be an array of option values.');
        }

        $allowed = $this->optionValues($options);
        $result = [];
        foreach ($value as $item) {
            if (!is_scalar($item) || is_bool($item)) {
                throw DealCustomFieldValidationException::forPath($path, 'Each value must be a string option.');
            }
            $item = trim((string) $item);
            if (!in_array($item, $allowed, true)) {
                throw DealCustomFieldValidationException::forPath($path, "Value \"{$item}\" is not a valid option.");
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
            throw DealCustomFieldValidationException::forPath($path, 'Reference value must be a positive id.');
        }

        $target = is_array($options) && isset($options['target']) && is_string($options['target'])
            ? DealCustomFieldReferenceTarget::tryFrom($options['target'])
            : null;
        if ($target === null) {
            throw DealCustomFieldValidationException::forPath($path, 'Reference target is not configured.');
        }

        $exists = match ($target) {
            DealCustomFieldReferenceTarget::User => $this->users->findById($id) !== null,
            DealCustomFieldReferenceTarget::Counterparty => $this->counterparties->findById($id) !== null,
            DealCustomFieldReferenceTarget::Project => $this->projects->findById($id) !== null,
            DealCustomFieldReferenceTarget::Contract => $this->contracts->findById($id) !== null,
            DealCustomFieldReferenceTarget::LegalEntity => $this->legalEntities->findById($id) !== null,
        };

        if (!$exists) {
            throw DealCustomFieldValidationException::forPath(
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

        throw DealCustomFieldValidationException::forPath($path, 'Value must be a boolean.');
    }

    private function sortOrder(mixed $value): int
    {
        $sortOrder = $this->integerValue($value);
        if ($sortOrder === null || $sortOrder < 0) {
            throw DealCustomFieldValidationException::forPath('sortOrder', 'Sort order must be a non-negative integer.');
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
                throw DealCustomFieldValidationException::forPath($path, 'Each id must be a positive integer.');
            }
            if (!in_array($value, $result, true)) {
                $result[] = $value;
            }
        }

        if ($result === []) {
            throw DealCustomFieldValidationException::forPath($path, 'At least one id is required.');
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

    private function applyValue(DealCustomFieldValue $entity, DealCustomField $field, mixed $value): void
    {
        match ($field->getType()) {
            DealCustomFieldType::Text,
            DealCustomFieldType::Textarea,
            DealCustomFieldType::Select => $entity->setText((string) $value),
            DealCustomFieldType::Integer,
            DealCustomFieldType::Money,
            DealCustomFieldType::Reference => $entity->setNumber((int) $value),
            DealCustomFieldType::Number => $entity->setDecimal((string) $value),
            DealCustomFieldType::Boolean => $entity->setBoolean((bool) $value),
            DealCustomFieldType::Date => $entity->setDate(new DateTimeImmutable((string) $value)),
            DealCustomFieldType::Datetime => $entity->setDatetime(new DateTimeImmutable((string) $value)),
            DealCustomFieldType::Multiselect => $entity->setJson((array) $value),
        };
    }

    private function apiValue(DealCustomField $field, DealCustomFieldValue $row): mixed
    {
        return match ($field->getType()) {
            DealCustomFieldType::Text,
            DealCustomFieldType::Textarea,
            DealCustomFieldType::Select => $row->getValueText(),
            DealCustomFieldType::Integer,
            DealCustomFieldType::Money,
            DealCustomFieldType::Reference => $row->getValueNumber(),
            DealCustomFieldType::Number => $row->getValueDecimal() === null ? null : (float) $row->getValueDecimal(),
            DealCustomFieldType::Boolean => $row->getValueBoolean(),
            DealCustomFieldType::Date => $row->getValueDate()?->format('Y-m-d'),
            DealCustomFieldType::Datetime => $row->getValueDatetime()?->format(DATE_ATOM),
            DealCustomFieldType::Multiselect => $row->getValueJson() ?? [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(DealCustomField $field): array
    {
        return [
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
