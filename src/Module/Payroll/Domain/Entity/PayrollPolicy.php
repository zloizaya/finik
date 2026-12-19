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

namespace App\Module\Payroll\Domain\Entity;

use App\Module\Payroll\Domain\Enum\PayrollPolicyStatus;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function mb_strlen;
use function trim;

/**
 * Эффективная (с даты) политика статутного расчёта ФОТ.
 *
 * Выбирается последняя активная политика с effective_from <= даты окончания
 * периода начисления. Конфигурация нормализуется PayrollPolicyConfig.
 */
#[Entity(table: 'payroll_policies')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PayrollPolicy
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $effectiveFrom;

    #[Column(type: 'string(255)')]
    private string $name;

    /** active|archived — см. PayrollPolicyStatus. */
    #[Column(type: 'string(16)', defaultValue: 'active')]
    private string $status = 'active';

    /** @var array<string, mixed> */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $config;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed> $config
     */
    public function __construct(
        string $name,
        DateTimeImmutable $effectiveFrom,
        array $config,
        PayrollPolicyStatus|string $status = PayrollPolicyStatus::ACTIVE,
    ) {
        $this->name = self::normalizeName($name);
        $this->effectiveFrom = $effectiveFrom->setTime(0, 0, 0);
        $this->status = $status instanceof PayrollPolicyStatus ? $status->value : PayrollPolicyStatus::from($status)->value;
        $this->config = PayrollPolicyConfig::fromArray($config)->toArray();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEffectiveFrom(): DateTimeImmutable
    {
        return $this->effectiveFrom;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getStatusEnum(): PayrollPolicyStatus
    {
        return PayrollPolicyStatus::from($this->status);
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    public function getConfigValueObject(): PayrollPolicyConfig
    {
        return PayrollPolicyConfig::fromArray($this->config);
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isActive(): bool
    {
        return $this->getStatusEnum() === PayrollPolicyStatus::ACTIVE;
    }

    public function changeName(string $name): void
    {
        $this->name = self::normalizeName($name);
    }

    public function changeEffectiveFrom(DateTimeImmutable $effectiveFrom): void
    {
        $this->effectiveFrom = $effectiveFrom->setTime(0, 0, 0);
    }

    public function changeStatus(PayrollPolicyStatus|string $status): void
    {
        $this->status = $status instanceof PayrollPolicyStatus ? $status->value : PayrollPolicyStatus::from($status)->value;
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public function changeConfig(array $config): void
    {
        $this->config = PayrollPolicyConfig::fromArray($config)->toArray();
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Payroll policy name must be 1..255 characters.');
        }

        return $name;
    }
}
