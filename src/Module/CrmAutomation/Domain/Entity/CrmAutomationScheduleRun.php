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

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Факт запуска периодического правила за период.
 *
 * Уникальный индекс `(rule_id, period_key)` делает `crm-automation:schedule`
 * идемпотентным: повторный запуск в тот же день/неделю/месяц не создаёт
 * повторных job.
 */
#[Entity(table: 'crm_automation_schedule_run')]
class CrmAutomationScheduleRun
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $ruleId;

    #[Column(type: 'string(32)')]
    private string $periodKey;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(int $ruleId, string $periodKey)
    {
        $this->ruleId = $ruleId;
        $this->periodKey = $periodKey;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRuleId(): int
    {
        return $this->ruleId;
    }

    public function getPeriodKey(): string
    {
        return $this->periodKey;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
