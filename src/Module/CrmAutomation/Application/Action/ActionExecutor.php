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

use App\Module\CrmAutomation\Application\Condition\CrmAutomationFieldCatalog;
use App\Module\CrmAutomation\Domain\Action\ActionContext;
use App\Module\CrmAutomation\Domain\Action\ActionExecutionResult;
use App\Module\CrmAutomation\Domain\Action\ActionExecutorInterface;
use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationWebhookDelivery;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationWebhookDeliveryRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationEntityGatewayInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationOutboundClientInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationWebhookPresetProviderInterface;
use App\Module\CrmAutomation\Domain\Service\OutboundUrlValidatorInterface;
use App\Shared\Event\AutomationEventContext;
use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;

use function array_merge;
use function basename;
use function bin2hex;
use function date;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_numeric;
use function is_string;
use function json_encode;
use function mb_strtolower;
use function parse_url;
use function random_bytes;
use function sprintf;
use function str_contains;
use function strtoupper;
use function substr;
use function trim;

/**
 * Исполнитель атомарных действий.
 *
 * Не выполняет branch/delay/run_rule — это делает движок исполнения, чтобы
 * контролировать recursion guard и перепланирование job. Каждое действие
 * изолировано: исключение превращается в failed-результат, а следующие
 * действия продолжают выполняться.
 */
final readonly class ActionExecutor implements ActionExecutorInterface
{
    /**
     * @var list<string>
     */
    private const SIMPLE_ACTIONS = [
        'set_field',
        'change_stage',
        'assign_responsible',
        'create_task',
        'add_comment',
        'send_notification',
        'send_email',
        'create_invoice',
        'create_payment_request',
        'create_scheduled_payment',
        'create_document',
        'http_request',
        'update_counterparty',
        'attach_file',
        'call_webhook',
    ];

    /**
     * @var list<string>
     */
    private const SENSITIVE_HEADERS = [
        'authorization',
        'proxy-authorization',
        'cookie',
        'set-cookie',
        'x-api-key',
        'api-key',
        'x-signature',
        'x-webhook-secret',
        'x-auth-token',
        'token',
        'secret',
    ];

    private CrmAutomationFieldCatalog $fields;

    public function __construct(
        private CrmAutomationEntityGatewayInterface $gateway,
        private CrmAutomationOutboundClientInterface $outbound,
        private OutboundUrlValidatorInterface $urls,
        private CrmAutomationWebhookPresetProviderInterface $presets,
        private CrmAutomationWebhookDeliveryRepositoryInterface $deliveries,
        private PlaceholderRenderer $placeholders = new PlaceholderRenderer(),
        ?CrmAutomationFieldCatalog $fields = null,
    ) {
        $this->fields = $fields ?? new CrmAutomationFieldCatalog();
    }

    public function supports(string $type): bool
    {
        return in_array($type, self::SIMPLE_ACTIONS, true);
    }

    public function execute(string $type, array $params, ActionContext $context): ActionExecutionResult
    {
        $started = microtime(true);

        try {
            $output = AutomationEventContext::run($context->causationChain, fn(): array => match ($type) {
                'set_field' => $this->setField($params, $context),
                'change_stage' => $this->changeStage($params, $context),
                'assign_responsible' => $this->assignResponsible($params, $context),
                'create_task' => $this->createTask($params, $context),
                'add_comment' => $this->addComment($params, $context),
                'send_notification' => $this->sendNotification($params, $context),
                'send_email' => $this->sendEmail($params, $context),
                'create_invoice' => $this->createInvoice($params, $context),
                'create_payment_request' => $this->createPaymentRequest($params, $context),
                'create_scheduled_payment' => $this->createScheduledPayment($params, $context),
                'create_document' => $this->createDocument($params, $context),
                'http_request' => $this->httpRequest($params, $context, false),
                'call_webhook' => $this->httpRequest($params, $context, true),
                'update_counterparty' => $this->updateCounterparty($params, $context),
                'attach_file' => $this->attachFile($params, $context),
                default => throw new InvalidArgumentException(sprintf('Unsupported action "%s".', $type)),
            });

            return ActionExecutionResult::success(
                $type,
                $output,
                $this->durationMs($started),
            );
        } catch (Throwable $exception) {
            return ActionExecutionResult::failed(
                $type,
                $exception->getMessage(),
                $this->durationMs($started),
            );
        }
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function setField(array $params, ActionContext $context): array
    {
        $field = $this->string($params, 'field');
        if (!$this->fields->isKnownField($context->entity, $field)) {
            throw new InvalidArgumentException(sprintf('Field "%s" is not allowed.', $field));
        }

        $isCustom = EntityFieldCatalog::isCustomField($field);
        if ($isCustom && !$this->fields->isActiveCustomField($context->entity, $field)) {
            throw new InvalidArgumentException(sprintf('Field "%s" is unknown, inactive or archived.', $field));
        }

        $value = $params['value'] ?? null;
        if (is_string($value)) {
            $value = $this->renderString($value, $context);
        }

        $definition = $this->fields->field($context->entity, $field);
        if (!$isCustom && $definition !== null && is_string($value)) {
            $value = match ($definition->type) {
                EntityFieldCatalog::TYPE_INTEGER,
                EntityFieldCatalog::TYPE_MONEY,
                EntityFieldCatalog::TYPE_NUMBER => is_numeric($value) ? (int) $value : $value,
                EntityFieldCatalog::TYPE_BOOLEAN => in_array(mb_strtolower($value), ['1', 'true', 'yes', 'on'], true),
                default => $value,
            };
        }

        $after = $this->gateway->updateField(
            $context->entity,
            $context->entityId,
            $field,
            $value,
            $context->actorId,
        );

        return [
            'field' => $field,
            'value' => $after[$field] ?? null,
            'snapshot' => $after,
        ];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function changeStage(array $params, ActionContext $context): array
    {
        if ($context->entity !== CrmAutomationEntity::Deal) {
            throw new InvalidArgumentException('change_stage is available only for deals.');
        }

        $stageId = (int) ($params['stageId'] ?? 0);
        $pipelineId = isset($params['pipelineId']) ? (int) $params['pipelineId'] : null;
        if ($stageId < 1) {
            throw new InvalidArgumentException('stageId must be positive.');
        }

        return $this->gateway->changeDealStage($context->entityId, $stageId, $pipelineId, $context->actorId);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function assignResponsible(array $params, ActionContext $context): array
    {
        $userId = array_key_exists('userId', $params) && $params['userId'] !== null
            ? (int) $params['userId']
            : $context->actorId;

        if ($userId !== null && $userId < 1) {
            throw new InvalidArgumentException('userId must be positive.');
        }

        return $this->gateway->assignResponsible(
            $context->entity,
            $context->entityId,
            $userId,
            $context->actorId,
        );
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function createTask(array $params, ActionContext $context): array
    {
        $dueAt = $params['dueAt'] ?? null;
        $data = [
            'title' => $this->renderString($this->string($params, 'title'), $context),
            'description' => isset($params['description'])
                ? $this->renderString((string) $params['description'], $context)
                : null,
            'due_date' => is_string($dueAt) && $dueAt !== '' ? $dueAt : null,
            'assignee_id' => isset($params['assigneeId'])
                ? (int) $params['assigneeId']
                : $context->actorId,
            'priority' => isset($params['priority']) ? (string) $params['priority'] : 'normal',
            'typeId' => isset($params['taskTypeId']) ? (int) $params['taskTypeId'] : null,
            'entity_type' => $context->entity->value,
            'entity_id' => $context->entityId,
            'legal_entity_id' => $context->legalEntityId,
        ];

        return $this->gateway->createTask($data, $context->actorId);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function addComment(array $params, ActionContext $context): array
    {
        $text = $this->renderString($this->string($params, 'text'), $context);
        if (trim($text) === '') {
            throw new InvalidArgumentException('Comment text must not be empty.');
        }

        return $this->gateway->addComment($context->entity, $context->entityId, $text, $context->actorId);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function sendNotification(array $params, ActionContext $context): array
    {
        $subject = isset($params['subject'])
            ? $this->renderString((string) $params['subject'], $context)
            : 'Автоматизация CRM';
        $body = $params['body'] ?? $params['template'] ?? '';
        $body = is_string($body) ? $this->renderString($body, $context) : '';
        if ($body === '') {
            $body = 'Событие: ' . $context->event->value;
        }

        $recipients = [];
        if (isset($params['recipientUserId'])) {
            $recipients[] = (int) $params['recipientUserId'];
        } elseif (isset($params['role']) && is_string($params['role']) && $params['role'] !== '') {
            foreach ($this->gateway->findUsersByRole($params['role']) as $user) {
                $recipients[] = $user['id'];
            }
        } elseif ($context->actorId !== null) {
            $recipients[] = $context->actorId;
        }

        if ($recipients === []) {
            // Broadcast: userId = null, канал in_app увидит любой пользователь.
            $recipients[] = null;
        }

        $ids = [];
        foreach ($recipients as $userId) {
            $notification = $this->gateway->sendNotification([
                'subject' => $subject,
                'body' => $body,
                'userId' => $userId,
                'channel' => isset($params['channel']) ? (string) $params['channel'] : 'in_app',
                'event' => 'crm.automation.' . $context->event->value,
                'payload' => [
                    'ruleId' => $context->ruleId,
                    'entity' => $context->entity->value,
                    'entityId' => $context->entityId,
                ],
            ], $context->actorId);

            if (isset($notification['id'])) {
                $ids[] = (int) $notification['id'];
            }
        }

        return ['recipients' => $recipients, 'notificationIds' => $ids];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function sendEmail(array $params, ActionContext $context): array
    {
        $to = $this->renderString($this->string($params, 'to'), $context);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) && !str_contains($to, '{')) {
            throw new InvalidArgumentException(sprintf('Invalid email recipient "%s".', $to));
        }

        $subject = $this->renderString($this->string($params, 'subject'), $context);
        $body = $params['bodyTemplate'] ?? $params['body'] ?? '';
        $body = is_string($body) ? $this->renderString($body, $context) : '';

        $attachments = [];
        if (($params['attachInvoicePdf'] ?? false) === true) {
            $invoiceId = $context->entity === CrmAutomationEntity::Invoice
                ? $context->entityId
                : (isset($context->after['invoiceId']) ? (int) $context->after['invoiceId'] : null);

            if ($invoiceId !== null && $invoiceId > 0) {
                $pdf = $this->gateway->renderInvoicePdf($invoiceId);
                if ($pdf !== null) {
                    $attachments[] = [
                        'contents' => $pdf['contents'],
                        'fileName' => $pdf['fileName'],
                        'mimeType' => 'application/pdf',
                    ];
                }
            }
        }

        return $this->gateway->sendEmail([
            'to' => $to,
            'subject' => $subject,
            'body' => $body,
            'attachments' => $attachments,
        ], $context->actorId);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function createInvoice(array $params, ActionContext $context): array
    {
        $kind = $this->string($params, 'kind');
        if ($kind === 'sale') {
            $kind = 'receivable';
        }

        $amount = isset($params['amount']) ? (int) $params['amount'] : null;
        $mode = $params['amountMode'] ?? (isset($params['percent']) ? 'percent' : 'fixed');
        if ($mode === 'percent') {
            $base = (int) ($context->after['amount'] ?? 0);
            $percent = (float) ($params['percent'] ?? 0);
            $amount = (int) round($base * $percent / 100);
        }
        if ($amount === null) {
            $amount = (int) ($context->after['amount'] ?? 0);
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Invoice amount must be positive.');
        }

        $dueDays = isset($params['dueDays']) ? (int) $params['dueDays'] : 0;
        $counterpartyId = isset($params['counterpartyId'])
            ? (int) $params['counterpartyId']
            : (isset($context->after['counterpartyId']) ? (int) $context->after['counterpartyId'] : null);

        if ($counterpartyId === null || $counterpartyId < 1) {
            throw new InvalidArgumentException('Invoice requires counterpartyId.');
        }

        $dealId = $context->entity === CrmAutomationEntity::Deal
            ? $context->entityId
            : (isset($context->after['dealId']) ? (int) $context->after['dealId'] : null);

        return $this->gateway->createInvoice([
            'number' => 'AUTO-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4))),
            'counterpartyId' => $counterpartyId,
            'kind' => $kind,
            'issuedAt' => new DateTimeImmutable('today'),
            'amount' => $amount,
            'dueAt' => new DateTimeImmutable('today +' . $dueDays . ' days'),
            'currency' => isset($params['currency']) ? (string) $params['currency'] : (string) ($context->after['currency'] ?? 'RUB'),
            'description' => isset($params['description'])
                ? $this->renderString((string) $params['description'], $context)
                : null,
            'legalEntityId' => $context->legalEntityId,
            'dealId' => $dealId,
        ], $context->actorId);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function createPaymentRequest(array $params, ActionContext $context): array
    {
        $amount = isset($params['amount'])
            ? (int) $params['amount']
            : (int) ($context->after['outstanding'] ?? $context->after['amount'] ?? 0);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment request amount must be positive.');
        }

        $dueDate = $this->date($params['dueDate'] ?? $context->after['dueAt'] ?? $context->after['dueDate'] ?? null);
        $counterpartyId = isset($params['counterpartyId'])
            ? (int) $params['counterpartyId']
            : (isset($context->after['counterpartyId']) ? (int) $context->after['counterpartyId'] : null);

        return $this->gateway->createPaymentRequest([
            'amount' => $amount,
            'currency' => isset($params['currency']) ? (string) $params['currency'] : (string) ($context->after['currency'] ?? 'RUB'),
            'dueDate' => $dueDate,
            'projectId' => isset($params['projectId']) ? (int) $params['projectId'] : (isset($context->after['projectId']) ? (int) $context->after['projectId'] : null),
            'budgetId' => isset($params['budgetId']) ? (int) $params['budgetId'] : null,
            'counterpartyId' => $counterpartyId,
            'walletId' => isset($params['walletId']) ? (int) $params['walletId'] : null,
            'categoryId' => isset($params['categoryId']) ? (int) $params['categoryId'] : null,
            'description' => isset($params['description'])
                ? $this->renderString((string) $params['description'], $context)
                : null,
        ], $context->actorId);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function createScheduledPayment(array $params, ActionContext $context): array
    {
        $amount = isset($params['amount'])
            ? (int) $params['amount']
            : (int) ($context->after['outstanding'] ?? $context->after['amount'] ?? 0);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Scheduled payment amount must be positive.');
        }

        return $this->gateway->createScheduledPayment([
            'dueDate' => $this->date($params['dueDate'] ?? $context->after['dueDate'] ?? $context->after['dueAt'] ?? null),
            'amount' => $amount,
            'direction' => isset($params['direction']) ? (string) $params['direction'] : 'out',
            'currency' => isset($params['currency']) ? (string) $params['currency'] : (string) ($context->after['currency'] ?? 'RUB'),
            'counterpartyId' => isset($params['counterpartyId']) ? (int) $params['counterpartyId'] : (isset($context->after['counterpartyId']) ? (int) $context->after['counterpartyId'] : null),
            'contractId' => isset($params['contractId']) ? (int) $params['contractId'] : (isset($context->after['contractId']) ? (int) $context->after['contractId'] : null),
            'invoiceId' => isset($params['invoiceId']) ? (int) $params['invoiceId'] : ($context->entity === CrmAutomationEntity::Invoice ? $context->entityId : null),
            'walletId' => isset($params['walletId']) ? (int) $params['walletId'] : null,
            'categoryId' => isset($params['categoryId']) ? (int) $params['categoryId'] : null,
            'description' => isset($params['description'])
                ? $this->renderString((string) $params['description'], $context)
                : null,
            'projectId' => isset($params['projectId']) ? (int) $params['projectId'] : (isset($context->after['projectId']) ? (int) $context->after['projectId'] : null),
        ]);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function createDocument(array $params, ActionContext $context): array
    {
        $sourceType = isset($params['sourceEntityType'])
            ? (string) $params['sourceEntityType']
            : $context->entity->value;
        $sourceId = isset($params['sourceEntityId'])
            ? (int) $params['sourceEntityId']
            : $context->entityId;

        $payload = [
            'kind' => $this->string($params, 'kind'),
            'title' => isset($params['title']) ? $this->renderString((string) $params['title'], $context) : null,
            'description' => isset($params['description'])
                ? $this->renderString((string) $params['description'], $context)
                : null,
            'amount' => isset($params['amount']) ? (int) $params['amount'] : (isset($context->after['amount']) ? (int) $context->after['amount'] : null),
            'currency' => isset($params['currency']) ? (string) $params['currency'] : (string) ($context->after['currency'] ?? 'RUB'),
            'counterparty_id' => $context->entity === CrmAutomationEntity::Counterparty
                ? $context->entityId
                : (isset($context->after['counterpartyId']) ? (int) $context->after['counterpartyId'] : null),
            'contract_id' => $context->entity === CrmAutomationEntity::Contract
                ? $context->entityId
                : (isset($context->after['contractId']) ? (int) $context->after['contractId'] : null),
            'invoice_id' => $context->entity === CrmAutomationEntity::Invoice
                ? $context->entityId
                : (isset($context->after['invoiceId']) ? (int) $context->after['invoiceId'] : null),
            'legal_entity_id' => $context->legalEntityId,
            'source_entity_type' => $sourceType,
            'source_entity_id' => $sourceId,
            'template_id' => isset($params['templateId']) ? (int) $params['templateId'] : null,
        ];
        if (isset($params['issuedAt']) && $params['issuedAt'] !== '') {
            $payload['issued_at'] = $this->date($params['issuedAt'])->format('Y-m-d');
        }

        return $this->gateway->createDocument($payload, $context->actorId);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function httpRequest(array $params, ActionContext $context, bool $presetAlias): array
    {
        $resolved = $params;
        if ($presetAlias && isset($params['preset']) && is_string($params['preset']) && $params['preset'] !== '') {
            $preset = $this->presets->resolve($params['preset']);
            if ($preset === null) {
                throw new InvalidArgumentException(sprintf('Unknown webhook preset "%s".', $params['preset']));
            }
            $resolved = array_merge([
                'url' => $preset['url'],
                'method' => $preset['method'],
                'headers' => $preset['headers'],
                'bodyTemplate' => $preset['bodyTemplate'] ?? '',
            ], $params);
        }

        $url = $this->renderString($this->string($resolved, 'url'), $context);
        $method = strtoupper(isset($resolved['method']) ? (string) $resolved['method'] : 'POST');
        $headers = isset($resolved['headers']) && is_array($resolved['headers'])
            ? $this->renderHeaders($resolved['headers'], $context)
            : [];

        $body = null;
        if (isset($resolved['bodyTemplate']) && is_string($resolved['bodyTemplate']) && $resolved['bodyTemplate'] !== '') {
            $body = $this->renderString($resolved['bodyTemplate'], $context);
        } elseif (isset($resolved['body']) && (is_array($resolved['body']) || is_string($resolved['body']))) {
            $body = is_array($resolved['body'])
                ? (string) json_encode($this->placeholders->renderArray($resolved['body'], $context), JSON_UNESCAPED_UNICODE)
                : $this->renderString($resolved['body'], $context);
        }

        try {
            $this->urls->resolveAndAssert($url);
        } catch (Throwable $exception) {
            $this->recordDelivery($context, $url, $method, $headers, $body, null, null, $exception->getMessage());

            throw $exception;
        }

        try {
            $response = $this->outbound->request($method, $url, $headers, $body);
        } catch (Throwable $exception) {
            $this->recordDelivery($context, $url, $method, $headers, $body, null, null, $exception->getMessage());

            throw $exception;
        }

        $ok = $response['status'] >= 200 && $response['status'] < 300;
        $this->recordDelivery(
            $context,
            $url,
            $method,
            $headers,
            $body,
            $response['status'],
            $response['body'],
            $ok ? null : 'HTTP status ' . $response['status'],
        );

        if (!$ok) {
            throw new InvalidArgumentException(sprintf('HTTP request failed with status %d.', $response['status']));
        }

        return [
            'url' => $url,
            'method' => $method,
            'status' => $response['status'],
            'body' => $response['body'],
            'durationMs' => $response['durationMs'],
        ];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function updateCounterparty(array $params, ActionContext $context): array
    {
        $counterpartyId = isset($params['counterpartyId'])
            ? (int) $params['counterpartyId']
            : ($context->entity === CrmAutomationEntity::Counterparty
                ? $context->entityId
                : (isset($context->after['counterpartyId']) ? (int) $context->after['counterpartyId'] : null));

        if ($counterpartyId === null || $counterpartyId < 1) {
            throw new InvalidArgumentException('counterpartyId is required.');
        }

        $fields = $params['fields'] ?? null;
        if (!is_array($fields)) {
            throw new InvalidArgumentException('fields must be an object.');
        }

        return $this->gateway->updateCounterparty(
            $counterpartyId,
            $this->placeholders->renderArray($fields, $context),
            $context->actorId,
        );
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    private function attachFile(array $params, ActionContext $context): array
    {
        $attachmentId = $params['attachmentId'] ?? null;
        if (is_string($attachmentId) && str_contains($attachmentId, '{')) {
            $attachmentId = $this->renderString($attachmentId, $context);
        }
        if ($attachmentId !== null && $attachmentId !== '' && (int) $attachmentId > 0) {
            return $this->gateway->attachFile(
                $context->entity,
                $context->entityId,
                ['attachmentId' => (int) $attachmentId],
                $context->actorId,
            );
        }

        $url = $this->renderString($this->string($params, 'url'), $context);
        $this->urls->resolveAndAssert($url);
        $download = $this->outbound->download($url);
        $fileName = isset($params['fileName'])
            ? $this->renderString((string) $params['fileName'], $context)
            : $download['fileName'];

        return $this->gateway->createAttachmentFromContents(
            $context->entity,
            $context->entityId,
            $fileName,
            $download['mimeType'],
            $download['contents'],
            $context->actorId,
        );
    }

    /**
     * @param array<array-key, mixed> $headers
     * @return array<string, string>
     */
    private function renderHeaders(array $headers, ActionContext $context): array
    {
        $result = [];
        foreach ($headers as $name => $value) {
            if (!is_string($name)) {
                continue;
            }
            $result[$name] = is_scalar($value) ? $this->renderString((string) $value, $context) : '';
        }

        return $result;
    }

    /**
     * @param array<string, string> $headers
     */
    private function recordDelivery(
        ActionContext $context,
        string $url,
        string $method,
        array $headers,
        ?string $body,
        ?int $status,
        ?string $responseBody,
        ?string $error,
    ): void {
        $logId = $context->logId;
        if ($logId === null || $logId < 1) {
            return;
        }

        $delivery = new CrmAutomationWebhookDelivery(
            logId: $logId,
            url: $url,
            method: $method,
            requestHeaders: $this->maskHeaders($headers),
            requestBody: $body,
        );

        if ($error === null) {
            $delivery->markSuccess((int) $status, $responseBody);
        } else {
            $delivery->markFailed($error, $status, $responseBody);
        }

        $this->deliveries->save($delivery);
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    private function maskHeaders(array $headers): array
    {
        $masked = [];
        foreach ($headers as $name => $value) {
            $masked[$name] = in_array(mb_strtolower($name), self::SENSITIVE_HEADERS, true) ? '***' : $value;
        }

        return $masked;
    }

    private function renderString(string $value, ActionContext $context): string
    {
        return $this->placeholders->render($value, $context);
    }

    /**
     * @param array<array-key, mixed> $params
     */
    private function string(array $params, string $key): string
    {
        $value = $params[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Parameter "%s" is required.', $key));
        }

        return $value;
    }

    private function date(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if ($value === null || $value === '') {
            return new DateTimeImmutable('today');
        }

        return new DateTimeImmutable((string) $value);
    }

    private function durationMs(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
