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

namespace App\Module\CrmAutomation\Domain\Entity;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationWebhookStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Журнал одной попытки доставки webhook-действия (`http_request` /
 * `call_webhook`). Секреты в `request_headers` маскируются перед отдачей
 * через API (`***`), как в банковском модуле.
 */
#[Entity(table: 'crm_automation_webhook_delivery')]
class CrmAutomationWebhookDelivery
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $logId;

    #[Column(type: 'text')]
    private string $url;

    #[Column(type: 'string(10)', defaultValue: 'POST')]
    private string $method = 'POST';

    /** @var array<array-key, mixed> */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $requestHeaders;

    #[Column(type: 'text', nullable: true)]
    private ?string $requestBody = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $responseStatus = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $responseBody = null;

    #[Column(type: 'integer', defaultValue: 1)]
    private int $attempt = 1;

    #[Column(type: 'string(16)', defaultValue: 'pending')]
    private string $status = 'pending';

    #[Column(type: 'text', nullable: true)]
    private ?string $error = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    /**
     * @param array<array-key, mixed> $requestHeaders
     */
    public function __construct(
        int $logId,
        string $url,
        string $method,
        array $requestHeaders,
        ?string $requestBody = null,
        int $attempt = 1,
    ) {
        $this->logId = $logId;
        $this->url = $url;
        $this->method = $method;
        $this->requestHeaders = $requestHeaders;
        $this->requestBody = $requestBody;
        $this->attempt = $attempt;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLogId(): int
    {
        return $this->logId;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getRequestHeaders(): array
    {
        return $this->requestHeaders;
    }

    public function getRequestBody(): ?string
    {
        return $this->requestBody;
    }

    public function getResponseStatus(): ?int
    {
        return $this->responseStatus;
    }

    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }

    public function getAttempt(): int
    {
        return $this->attempt;
    }

    public function getStatus(): CrmAutomationWebhookStatus
    {
        return CrmAutomationWebhookStatus::from($this->status);
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function markSuccess(int $responseStatus, ?string $responseBody): void
    {
        $this->status = CrmAutomationWebhookStatus::Success->value;
        $this->responseStatus = $responseStatus;
        $this->responseBody = $responseBody;
        $this->error = null;
    }

    public function markFailed(string $error, ?int $responseStatus = null, ?string $responseBody = null): void
    {
        $this->status = CrmAutomationWebhookStatus::Failed->value;
        $this->responseStatus = $responseStatus;
        $this->responseBody = $responseBody;
        $this->error = $error;
    }
}
