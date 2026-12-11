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

namespace App\Module\Salebot\Application\Service;

use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Salebot\Domain\Entity\SalebotClient;
use App\Module\Salebot\Domain\Entity\SalebotEvent;
use App\Module\Salebot\Domain\Entity\SalebotMessage;
use App\Module\Salebot\Domain\Enum\SalebotEventType;
use App\Module\Salebot\Domain\Enum\SalebotMessageDirection;
use App\Module\Salebot\Domain\Exception\SalebotWebhookException;
use App\Module\Salebot\Domain\Repository\SalebotClientRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotEventRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotMessageRepositoryInterface;
use App\Module\Salebot\Domain\Service\SalebotClientInterface;
use App\Module\Salebot\Domain\Service\SalebotClientServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotStageMappingServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotWebhookServiceInterface;
use App\Shared\Event\BusinessEvent;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function count;
use function hash_equals;
use function is_array;
use function is_bool;
use function is_numeric;
use function is_string;
use function json_encode;
use function sha1;
use function trim;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

final readonly class SalebotWebhookService implements SalebotWebhookServiceInterface
{
    public function __construct(
        private SalebotSettingsServiceInterface $settings,
        private SalebotEventRepositoryInterface $events,
        private SalebotMessageRepositoryInterface $messages,
        private SalebotClientRepositoryInterface $clients,
        private SalebotClientServiceInterface $clientService,
        private SalebotStageMappingServiceInterface $stageMappings,
        private SalebotClientInterface $api,
        private DealRepositoryInterface $deals,
        private DealServiceInterface $dealService,
        private DatabaseInterface $database,
        private EventDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function handle(array $payload, string $token): SalebotEvent
    {
        $configuredToken = $this->settings->getWebhookToken();
        if ($configuredToken === null || !hash_equals($configuredToken, $token)) {
            throw SalebotWebhookException::invalidToken();
        }

        [$type, $dedupeKey, $clientPayload] = $this->classify($payload);
        $existing = $this->events->findByDedupeKey($dedupeKey);
        if ($existing !== null) {
            return $existing;
        }

        $event = new SalebotEvent($type, $dedupeKey, $payload);
        $this->events->save($event);

        try {
            $context = $this->database->transaction(
                fn(): array => $this->process($type, $payload, $clientPayload, $event, $dedupeKey),
            );
        } catch (Throwable $exception) {
            $event->markFailed($exception->getMessage());
            $this->events->save($event);
            $this->logger->error('Salebot webhook processing failed.', [
                'eventType' => $type->value,
                'dedupeKey' => $dedupeKey,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $this->events->save($event);
        $this->dispatch($type, $event, $context);

        return $event;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{0: SalebotEventType, 1: string, 2: array<string, mixed>|null}
     */
    private function classify(array $payload): array
    {
        /** @var array<string, mixed>|null $client */
        $client = is_array($payload['client'] ?? null) ? $payload['client'] : null;
        $hasNativeMessage = $client !== null
            && (array_key_exists('is_input', $payload) || array_key_exists('project_id', $payload));

        if ($hasNativeMessage) {
            $messageId = $payload['id'] ?? null;
            $dedupe = $messageId === null
                ? 'salebot:message:hash:' . $this->payloadHash($payload)
                : 'salebot:message:' . (string) $messageId;
            $type = $this->isInbound($payload)
                ? SalebotEventType::MESSAGE_RECEIVED
                : SalebotEventType::MESSAGE_SENT;

            return [$type, $dedupe, $client];
        }

        $rawEventType = $payload['event_type'] ?? null;
        $eventType = is_string($rawEventType) ? $rawEventType : null;
        if ($eventType === null) {
            throw SalebotWebhookException::invalidPayload('нет поля event_type и нет native-сообщения.');
        }

        $eventId = $payload['event_id'] ?? null;
        $dedupe = is_string($eventId) && trim($eventId) !== ''
            ? 'salebot:event:' . trim($eventId)
            : 'salebot:event:hash:' . $this->payloadHash($payload);

        return [SalebotEventType::fromPayload($eventType), $dedupe, $client];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed>|null $clientPayload
     * @return array<string, scalar|null>
     */
    private function process(
        SalebotEventType $type,
        array $payload,
        ?array $clientPayload,
        SalebotEvent $event,
        string $dedupeKey,
    ): array {
        if ($clientPayload === null) {
            throw SalebotWebhookException::invalidPayload('отсутствует объект client.');
        }

        $enrichedClient = $this->enrichClient($clientPayload);
        $client = $this->clientService->upsertFromWebhook($enrichedClient);
        $context = [
            'clientId' => $client->getId(),
            'externalClientId' => $client->getExternalClientId(),
        ];

        if ($type === SalebotEventType::MESSAGE_RECEIVED || $type === SalebotEventType::MESSAGE_SENT) {
            $direction = array_key_exists('is_input', $payload)
                ? null
                : ($type === SalebotEventType::MESSAGE_RECEIVED
                    ? SalebotMessageDirection::INBOUND
                    : SalebotMessageDirection::OUTBOUND);
            $this->saveNativeMessage($payload, $client, $dedupeKey, $direction);
            $event->markProcessed();

            return $context;
        }

        if ($type === SalebotEventType::CLIENT_CREATED) {
            $event->markProcessed();

            return $context;
        }

        if ($type === SalebotEventType::DEAL_STAGE_CHANGED) {
            $skipReason = $this->applyStageChange($payload, $client);
            if ($skipReason === null) {
                $event->markProcessed();
            } else {
                $event->markSkipped($skipReason);
            }

            return $context;
        }

        if ($type === SalebotEventType::TASK_CREATED) {
            $event->markProcessed();

            return $context;
        }

        $event->markSkipped('Неизвестный тип события Salebot: ' . $type->value);

        return $context;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function saveNativeMessage(
        array $payload,
        SalebotClient $client,
        string $dedupeKey,
        ?SalebotMessageDirection $direction = null,
    ): void
    {
        $clientId = $client->getId();
        if ($clientId === null) {
            throw SalebotWebhookException::invalidPayload('клиент Salebot не сохранён.');
        }

        $externalId = $payload['id'] ?? null;
        if ($externalId !== null && $this->messages->existsByExternalId((string) $externalId)) {
            return;
        }

        $attachments = $payload['attachments'] ?? null;
        $deliveredRaw = $payload['delivered'] ?? null;
        $delivered = is_bool($deliveredRaw) ? $deliveredRaw : null;
        /** @var array<string, mixed> $data */
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $textRaw = $payload['message'] ?? $data['text'] ?? null;
        $text = is_string($textRaw) ? $textRaw : null;
        $errorRaw = $payload['error_message'] ?? null;
        $errorMessage = is_string($errorRaw) ? $errorRaw : null;
        $sentAt = $this->messageDate($payload['created_at'] ?? null);
        $message = new SalebotMessage(
            clientId: $clientId,
            direction: $direction ?? ($this->isInbound($payload)
                ? SalebotMessageDirection::INBOUND
                : SalebotMessageDirection::OUTBOUND),
            text: $text,
            sentAt: $sentAt,
            externalMessageId: $externalId === null ? null : (string) $externalId,
            delivered: $delivered,
            errorMessage: $errorMessage,
            dedupeKey: $dedupeKey,
            attachments: is_array($attachments) ? $attachments : null,
            rawPayload: $payload,
        );
        $this->messages->save($message);

        $client->markMessageAt($sentAt);
        $this->clients->save($client);
    }

    /**
     * @param array<string, mixed> $payload
     * @return string|null причина пропуска, null — этап применён
     */
    private function applyStageChange(array $payload, SalebotClient $client): ?string
    {
        /** @var array<string, mixed> $data */
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $funnelId = $this->stringValue($data['funnel_id'] ?? $data['pipeline_id'] ?? '');
        $stageId = $this->stringValue($data['funnel_stage_id'] ?? $data['stage_id'] ?? '');
        $stageName = $this->stringValue($data['funnel_stage_name'] ?? $data['stage_name'] ?? null);

        if ($stageId === null || $stageId === '') {
            $stageId = $stageName;
        }
        if ($stageId === null || $stageId === '') {
            return 'В событии нет идентификатора или названия этапа Salebot.';
        }

        $client->changeStage($stageName ?? $stageId);
        $this->clients->save($client);

        $mapping = $this->stageMappings->resolve($funnelId ?? '', $stageId, $stageName);
        $finikStageId = $mapping->getFinikStageId();
        if ($finikStageId === null) {
            return 'Для этапа Salebot «' . ($stageName ?? $stageId) . '» не настроен маппинг.';
        }

        $dealId = $client->getDealId();
        if ($dealId === null) {
            $counterpartyId = $client->getCounterpartyId();
            if ($counterpartyId !== null) {
                $dealId = $this->singleOpenDealId($counterpartyId);
                if ($dealId !== null) {
                    $client->linkDeal($dealId);
                    $this->clients->save($client);
                }
            }
        }

        if ($dealId === null) {
            return 'У клиента Salebot нет однозначной открытой сделки Finik.';
        }

        $deal = $this->deals->findById($dealId);
        if ($deal === null) {
            return 'Сделка Finik не найдена.';
        }
        if ($deal->getStageId() !== $finikStageId) {
            $this->dealService->moveToStage($dealId, $finikStageId, 'salebot');
        }

        return null;
    }

    private function singleOpenDealId(int $counterpartyId): ?int
    {
        $open = [];
        foreach ($this->deals->findByCounterparty($counterpartyId) as $deal) {
            if ($deal->getStatus() === DealStatus::Open) {
                $open[] = $deal;
            }
        }

        return count($open) === 1 ? $open[0]->getId() : null;
    }

    /**
     * Native-webhook Salebot не содержит телефона/email. Если ключ настроен,
     * пробуем добрать переменные клиента. Ошибки чтения не ломают webhook.
     *
     * @param array<string, mixed> $client
     * @return array<string, mixed>
     */
    private function enrichClient(array $client): array
    {
        $hasPhone = isset($client['phone']) || isset($client['variables']['phone']);
        $hasEmail = isset($client['email']) || isset($client['variables']['email']);
        if ($hasPhone || $hasEmail || !$this->settings->isEnabled() || !$this->settings->hasApiKey()) {
            return $client;
        }

        $externalId = $client['id'] ?? $client['client_id'] ?? null;
        if (!is_numeric($externalId)) {
            return $client;
        }

        try {
            $variables = $this->api->getVariables((string) $externalId);
            $client['variables'] = is_array($variables['variables'] ?? null)
                ? $variables['variables']
                : $variables;
        } catch (Throwable $exception) {
            $this->logger->warning('Salebot client variables enrichment failed.', [
                'clientId' => (string) $externalId,
                'error' => $exception->getMessage(),
            ]);
        }

        return $client;
    }

    /**
     * @param array<string, scalar|null> $context
     */
    private function dispatch(SalebotEventType $type, SalebotEvent $event, array $context): void
    {
        $name = match ($type) {
            SalebotEventType::MESSAGE_RECEIVED => 'salebot.message_inbound',
            SalebotEventType::MESSAGE_SENT => 'salebot.message_outbound',
            SalebotEventType::CLIENT_CREATED => 'salebot.client_created',
            SalebotEventType::DEAL_STAGE_CHANGED => 'salebot.deal_stage_changed',
            SalebotEventType::TASK_CREATED => 'salebot.task_created',
            default => 'salebot.event',
        };

        try {
            $this->dispatcher->dispatch(new BusinessEvent(
                $name,
                $context,
                'salebot:' . $event->getDedupeKey(),
            ));
        } catch (Throwable $exception) {
            $this->logger->warning('Salebot business event listener failed.', [
                'event' => $name,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function isInbound(array $payload): bool
    {
        $isInput = $payload['is_input'] ?? null;

        return $isInput === true || $isInput === 1 || $isInput === '1';
    }

    private function messageDate(mixed $value): DateTimeImmutable
    {
        if (is_numeric($value)) {
            return (new DateTimeImmutable())->setTimestamp((int) $value);
        }
        if (is_string($value) && trim($value) !== '') {
            try {
                return new DateTimeImmutable($value);
            } catch (Throwable) {
                return new DateTimeImmutable();
            }
        }

        return new DateTimeImmutable();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function payloadHash(array $payload): string
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return sha1($encoded === false ? 'invalid-payload' : $encoded);
    }

    private function stringValue(mixed $value): ?string
    {
        if (is_string($value)) {
            return trim($value) === '' ? null : trim($value);
        }
        if (is_numeric($value)) {
            return (string) $value;
        }

        return null;
    }
}
