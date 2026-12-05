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

namespace App\Module\Uis\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

use function array_key_exists;
use function trim;

/**
 * Настройки интеграции UIS (виртуальная АТС).
 *
 * Секреты (access token и webhook secret) хранятся в зашифрованном виде.
 * Маппинг сотрудник → внутренний номер лежит в JSONB: один Finik-пользователь
 * соответствует одному добавочному номеру UIS.
 */
#[Entity(table: 'uis_settings')]
class UisSettings
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $accessTokenEncrypted = null;

    #[Column(type: 'string', length: 512)]
    private string $apiEndpoint = '';

    #[Column(type: 'text', nullable: true)]
    private ?string $webhookSecret = null;

    #[Column(type: 'boolean')]
    private bool $isEnabled = false;

    /** @var array<string, string>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $employeeMap = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<string, string>|null $employeeMap
     */
    public function __construct(
        string $apiEndpoint = '',
        ?string $accessTokenEncrypted = null,
        ?string $webhookSecret = null,
        bool $isEnabled = false,
        ?array $employeeMap = null,
    ) {
        $this->apiEndpoint = trim($apiEndpoint);
        $this->accessTokenEncrypted = $this->nullable($accessTokenEncrypted);
        $this->webhookSecret = $this->nullable($webhookSecret);
        $this->isEnabled = $isEnabled;
        $this->employeeMap = $employeeMap;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccessTokenEncrypted(): ?string
    {
        return $this->accessTokenEncrypted;
    }

    public function changeAccessTokenEncrypted(?string $encrypted): void
    {
        $this->accessTokenEncrypted = $this->nullable($encrypted);
        $this->touch();
    }

    public function getApiEndpoint(): string
    {
        return $this->apiEndpoint;
    }

    public function changeApiEndpoint(string $apiEndpoint): void
    {
        $this->apiEndpoint = trim($apiEndpoint);
        $this->touch();
    }

    public function getWebhookSecret(): ?string
    {
        return $this->webhookSecret;
    }

    public function changeWebhookSecret(?string $secret): void
    {
        $this->webhookSecret = $this->nullable($secret);
        $this->touch();
    }

    public function isEnabled(): bool
    {
        return $this->isEnabled;
    }

    public function changeEnabled(bool $enabled): void
    {
        $this->isEnabled = $enabled;
        $this->touch();
    }

    /**
     * @return array<string, string>
     */
    public function getEmployeeMap(): array
    {
        return $this->employeeMap ?? [];
    }

    /**
     * @param array<string, string> $employeeMap
     */
    public function changeEmployeeMap(array $employeeMap): void
    {
        $this->employeeMap = $employeeMap === [] ? null : $employeeMap;
        $this->touch();
    }

    public function getEmployeeExtension(int $userId): ?string
    {
        $value = $this->getEmployeeMap()[(string) $userId] ?? null;

        return $value === null || trim($value) === '' ? null : $value;
    }

    public function findUserIdByExtension(string $extension): ?int
    {
        $needle = trim($extension);
        if ($needle === '') {
            return null;
        }

        foreach ($this->getEmployeeMap() as $userId => $value) {
            if ($value === $needle) {
                return (int) $userId;
            }
        }

        return null;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private function nullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
