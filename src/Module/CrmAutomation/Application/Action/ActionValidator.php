<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\CrmAutomation\Application\Action;

use App\Module\CrmAutomation\Domain\Action\ActionValidationError;
use App\Module\CrmAutomation\Domain\Action\ActionValidatorInterface;
use App\Module\CrmAutomation\Domain\Condition\ConditionEngineInterface;
use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Service\ActionTypeRegistryInterface;
use App\Module\CrmAutomation\Domain\Service\OutboundUrlValidatorInterface;
use InvalidArgumentException;

use function array_is_list;
use function array_key_exists;
use function array_keys;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strtotime;
use function trim;

/**
 * Валидация действий правила по финальным JSON Schema и предметным правилам.
 *
 * Валидация не ходит в БД и не выполняет сетевые запросы: существование
 * ruleId/counterpartyId и DNS проверяются при исполнении. Синтаксис URL и
 * запрет приватных IP-литералов проверяются уже при сохранении правила.
 */
final readonly class ActionValidator implements ActionValidatorInterface
{
    public const MAX_BRANCH_DEPTH = 5;

    /**
     * @var list<string>
     */
    private const COUNTERPARTY_FIELDS = [
        'name', 'inn', 'kpp', 'ogrn', 'accountNumber', 'bankName', 'bik',
        'correspondentAccount', 'okved', 'legalAddress', 'actualAddress',
        'directorName', 'status', 'isCustomer', 'isSupplier', 'creditLimit',
        'paymentTermDays', 'notes', 'email', 'phone', 'legalEntityId',
        'responsibleUserId',
    ];

    /**
     * @var list<string>
     */
    private const READONLY_FIELDS = ['id', 'createdAt', 'updatedAt', 'paidAmount', 'outstanding', 'closedAt', 'daysLeft', 'expiring', 'overdue', 'kind'];

    public function __construct(
        private ActionTypeRegistryInterface $registry,
        private ConditionEngineInterface $conditions,
        private OutboundUrlValidatorInterface $urls,
        private JsonSchemaValidator $schemas = new JsonSchemaValidator(),
    ) {}

    /**
     * @return list<ActionValidationError>
     */
    public function validate(CrmAutomationEntity $entity, array $actions): array
    {
        if ($actions === []) {
            return [];
        }

        if (!array_is_list($actions)) {
            return [new ActionValidationError('actions', 'Actions must be a JSON array.')];
        }

        return $this->validateActionList($entity, $actions, 'actions', 0);
    }

    /**
     * @return list<ActionValidationError>
     */
    public function validateParams(
        string $type,
        array $params,
        string $path,
        CrmAutomationEntity $entity,
    ): array {
        $definition = $this->registry->get($type);
        if ($definition === null) {
            return [new ActionValidationError($path . '.type', sprintf('Unknown action type "%s".', $type))];
        }

        return $this->validateActionPayload($entity, $type, $params, $path, 0);
    }

    /**
     * @param array<array-key, mixed> $actions
     * @return list<ActionValidationError>
     */
    private function validateActionList(
        CrmAutomationEntity $entity,
        array $actions,
        string $path,
        int $branchDepth,
    ): array {
        $errors = [];

        foreach ($actions as $index => $action) {
            if (!is_array($action) || array_is_list($action)) {
                $errors[] = new ActionValidationError(
                    $path . '.' . $index,
                    'Action must be an object with "type" and "params".',
                );

                continue;
            }

            $type = $action['type'] ?? null;
            if (!is_string($type) || trim($type) === '') {
                $errors[] = new ActionValidationError(
                    $path . '.' . $index . '.type',
                    'Action type is required.',
                );

                continue;
            }

            if ($this->registry->get($type) === null) {
                $errors[] = new ActionValidationError(
                    $path . '.' . $index . '.type',
                    sprintf('Unknown action type "%s".', $type),
                );

                continue;
            }

            $params = $action['params'] ?? [];
            if (!is_array($params)) {
                $errors[] = new ActionValidationError(
                    $path . '.' . $index . '.params',
                    'Action params must be an object.',
                );

                continue;
            }

            $actionPath = $path . '.' . $index . '.params';
            $errors = [
                ...$errors,
                ...$this->validateActionPayload($entity, $type, $params, $actionPath, $branchDepth),
            ];
        }

        return $errors;
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateActionPayload(
        CrmAutomationEntity $entity,
        string $type,
        array $params,
        string $path,
        int $branchDepth,
    ): array {
        $definition = $this->registry->get($type);
        if ($definition === null) {
            return [new ActionValidationError($path . '.type', sprintf('Unknown action type "%s".', $type))];
        }

        $errors = $this->schemas->validate($definition->paramsSchema, $params, $path);

        return [
            ...$errors,
            ...match ($type) {
            'change_stage' => $this->validateEntityScope(
                $entity,
                [CrmAutomationEntity::Deal],
                $path,
                'change_stage is available only for deals.',
            ),
            'add_comment' => $this->validateEntityScope(
                $entity,
                [CrmAutomationEntity::Deal],
                $path,
                'Comments are supported only for deals.',
            ),
            'attach_file' => $this->validateEntityScope(
                $entity,
                [CrmAutomationEntity::Invoice, CrmAutomationEntity::Contract, CrmAutomationEntity::Counterparty],
                $path,
                'Attachments are supported only for invoices, contracts and counterparties.',
            ),
            'assign_responsible' => $this->validateEntityScope(
                $entity,
                [CrmAutomationEntity::Deal, CrmAutomationEntity::Counterparty],
                $path,
                'Responsible assignment is supported only for deals and counterparties.',
            ),
            'set_field' => $this->validateSetField($entity, $params, $path),
            'update_counterparty' => $this->validateCounterparty($params, $path),
            'create_invoice' => $this->validateInvoice($params, $path),
            'create_payment_request' => $this->validatePaymentRequest($params, $path),
            'create_scheduled_payment' => $this->validateScheduledPayment($params, $path),
            'create_document' => $this->validateDocument($params, $path),
            'delay' => $this->validateDelay($params, $path),
            'branch' => $this->validateBranch($entity, $params, $path, $branchDepth),
            'http_request', 'call_webhook' => $this->validateHttp($type, $params, $path),
            'attach_file' => $this->validateAttachFile($params, $path),
            'run_rule' => $this->validateRunRule($params, $path),
                default => [],
            },
        ];
    }

    /**
     * @param list<CrmAutomationEntity> $allowed
     * @return list<ActionValidationError>
     */
    private function validateEntityScope(
        CrmAutomationEntity $entity,
        array $allowed,
        string $path,
        string $message,
    ): array {
        return in_array($entity, $allowed, true)
            ? []
            : [new ActionValidationError($path . '.type', $message)];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateSetField(CrmAutomationEntity $entity, array $params, string $path): array
    {
        $field = isset($params['field']) && is_string($params['field']) ? trim($params['field']) : '';
        if ($field === '') {
            return [new ActionValidationError($path . '.field', 'Field is required.')];
        }

        if (in_array($field, self::READONLY_FIELDS, true)) {
            return [new ActionValidationError($path . '.field', sprintf('Field "%s" is read-only.', $field))];
        }

        if ($entity === CrmAutomationEntity::Deal && $field === 'status') {
            return [new ActionValidationError($path . '.field', 'Deal status is derived from the stage.')];
        }

        if ($entity === CrmAutomationEntity::Invoice && $field === 'status') {
            $value = $params['value'] ?? null;
            if (!in_array($value, ['sent', 'cancelled'], true)) {
                return [new ActionValidationError($path . '.value', 'Invoice status supports only sent or cancelled.')];
            }
        }

        if ($entity === CrmAutomationEntity::ScheduledPayment && $field === 'status') {
            $value = $params['value'] ?? null;
            if ($value !== 'cancelled') {
                return [new ActionValidationError($path . '.value', 'Scheduled payment status supports only cancelled.')];
            }
        }

        if (!EntityFieldCatalog::isKnownField($entity, $field)) {
            return [new ActionValidationError(
                $path . '.field',
                sprintf('Field "%s" is not allowed for entity "%s".', $field, $entity->value),
            )];
        }

        if (EntityFieldCatalog::isCustomField($field)) {
            return [new ActionValidationError($path . '.field', 'Custom fields are read-only.')];
        }

        $definition = EntityFieldCatalog::field($entity, $field);
        if ($definition === null || !array_key_exists('value', $params)) {
            return [];
        }

        $value = $params['value'];
        if (
            $value !== null
            && in_array($definition->type, [EntityFieldCatalog::TYPE_INTEGER, EntityFieldCatalog::TYPE_MONEY], true)
            && !is_numeric($value)
        ) {
            return [new ActionValidationError($path . '.value', 'Value must be an integer in minor units.')];
        }

        return [];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateCounterparty(array $params, string $path): array
    {
        $fields = $params['fields'] ?? null;
        if (!is_array($fields)) {
            return [new ActionValidationError($path . '.fields', 'Fields must be an object.')];
        }

        $errors = [];
        foreach (array_keys($fields) as $key) {
            if (!is_string($key) || !in_array($key, self::COUNTERPARTY_FIELDS, true)) {
                $errors[] = new ActionValidationError(
                    $path . '.fields.' . (string) $key,
                    'Unknown or read-only counterparty field.',
                );
            }
        }

        return $errors;
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateInvoice(array $params, string $path): array
    {
        $mode = $params['amountMode'] ?? (isset($params['percent']) ? 'percent' : 'fixed');
        if ($mode === 'percent' && !isset($params['percent'])) {
            return [new ActionValidationError($path . '.percent', 'Percent is required for percent amount mode.')];
        }

        return [];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validatePaymentRequest(array $params, string $path): array
    {
        return $this->validateDateParam($params, 'dueDate', $path);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateScheduledPayment(array $params, string $path): array
    {
        return $this->validateDateParam($params, 'dueDate', $path);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateDocument(array $params, string $path): array
    {
        return $this->validateDateParam($params, 'issuedAt', $path);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateDateParam(array $params, string $key, string $path): array
    {
        if (!isset($params[$key]) || $params[$key] === '') {
            return [];
        }

        if (!is_string($params[$key]) || strtotime($params[$key]) === false) {
            return [new ActionValidationError($path . '.' . $key, 'Value must be a valid date/time string.')];
        }

        return [];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateDelay(array $params, string $path): array
    {
        $total = 0;
        foreach (['minutes', 'hours', 'days'] as $key) {
            if (isset($params[$key]) && is_numeric($params[$key])) {
                $total += (int) $params[$key];
            }
        }

        return $total > 0
            ? []
            : [new ActionValidationError($path, 'Delay requires a positive duration (minutes, hours or days).')];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateBranch(
        CrmAutomationEntity $entity,
        array $params,
        string $path,
        int $branchDepth,
    ): array {
        if ($branchDepth >= self::MAX_BRANCH_DEPTH) {
            return [new ActionValidationError(
                $path,
                sprintf('Branch nesting depth must not exceed %d.', self::MAX_BRANCH_DEPTH),
            )];
        }

        $errors = [];
        $condition = $params['if'] ?? [];
        if (!is_array($condition)) {
            return [new ActionValidationError($path . '.if', 'Conditions must be an array or group object.')];
        }

        foreach ($this->conditions->validate($entity, $condition) as $error) {
            $errors[] = new ActionValidationError(
                $this->rewriteConditionPath($error->path, $path . '.if'),
                $error->message,
            );
        }

        foreach (['then', 'else'] as $key) {
            if (!array_key_exists($key, $params) || $params[$key] === null) {
                continue;
            }
            if (!is_array($params[$key]) || !array_is_list($params[$key])) {
                $errors[] = new ActionValidationError($path . '.' . $key, 'Branch actions must be an array.');
                continue;
            }

            $errors = [
                ...$errors,
                ...$this->validateActionList($entity, $params[$key], $path . '.' . $key, $branchDepth + 1),
            ];
        }

        if (
            (!isset($params['then']) || $params['then'] === [])
            && (!isset($params['else']) || $params['else'] === [])
        ) {
            $errors[] = new ActionValidationError($path . '.then', 'Branch requires then or else actions.');
        }

        return $errors;
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateHttp(string $type, array $params, string $path): array
    {
        $url = $params['url'] ?? null;
        if ($type === 'call_webhook' && ($url === null || $url === '') && !isset($params['preset'])) {
            return [new ActionValidationError($path . '.url', 'Either url or preset is required.')];
        }

        if (!is_string($url) || $url === '' || str_contains($url, '{')) {
            return [];
        }

        try {
            $this->urls->assertSafeSyntax($url);
        } catch (InvalidArgumentException $exception) {
            return [new ActionValidationError($path . '.url', $exception->getMessage())];
        }

        return [];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateAttachFile(array $params, string $path): array
    {
        $url = $params['url'] ?? null;
        $attachmentId = $params['attachmentId'] ?? null;
        if (($url === null || $url === '') && ($attachmentId === null || $attachmentId === 0)) {
            return [new ActionValidationError($path, 'Either url or attachmentId is required.')];
        }

        if (is_string($url) && $url !== '' && !str_starts_with($url, '{')) {
            try {
                $this->urls->assertSafeSyntax($url);
            } catch (InvalidArgumentException $exception) {
                return [new ActionValidationError($path . '.url', $exception->getMessage())];
            }
        }

        return [];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return list<ActionValidationError>
     */
    private function validateRunRule(array $params, string $path): array
    {
        if (!isset($params['ruleId']) || (int) $params['ruleId'] < 1) {
            return [new ActionValidationError($path . '.ruleId', 'Rule id must be positive.')];
        }

        return [];
    }

    private function rewriteConditionPath(string $path, string $prefix): string
    {
        if (str_starts_with($path, 'conditions')) {
            return $prefix . substr($path, strlen('conditions'));
        }

        return $prefix . '.' . str_replace('.', '.', $path);
    }
}
