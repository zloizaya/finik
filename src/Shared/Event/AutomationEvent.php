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

namespace App\Shared\Event;

use DateTimeImmutable;
use InvalidArgumentException;

use function is_string;
use function sprintf;
use function trim;

/**
 * Событие предметной области для движка автоматизации CRM.
 *
 * Отдельный типизированный контракт.
 * `BusinessEvent` остаётся плоским набором скаляров для текстов уведомлений;
 * автоматизации нужны before/after-снимки, версия события и юрлицо, а также
 * строгая форма, которую можно версионировать независимо от шаблонов писем.
 * Эмиттеры публикуют `AutomationEvent` дополнительно к `BusinessEvent`, так
 * что существующие слушатели не меняются.
 *
 * `eventVersion` — монотонная версия изменения сущности (или 1 для создания);
 * вместе с entity/entityId она образует ключ идемпотентности
 * `event:{event}:{entity}:{entityId}:{eventVersion}`.
 */
final readonly class AutomationEvent
{
    /**
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     * @param list<int> $causationChain
     */
    public function __construct(
        private string $entity,
        private string $event,
        private int $entityId,
        private ?int $legalEntityId,
        private array $before,
        private array $after,
        private int $eventVersion,
        private DateTimeImmutable $occurredAt,
        private array $causationChain = [],
    ) {
        if (trim($entity) === '' || trim($event) === '') {
            throw new InvalidArgumentException('Automation event entity and event must not be empty.');
        }
        if ($entityId < 1) {
            throw new InvalidArgumentException('Automation event entityId must be positive.');
        }
        if ($eventVersion < 1) {
            throw new InvalidArgumentException('Automation event eventVersion must be positive.');
        }
    }

    public function getEntity(): string
    {
        return $this->entity;
    }

    public function getEvent(): string
    {
        return $this->event;
    }

    public function getEntityId(): int
    {
        return $this->entityId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getBefore(): array
    {
        return $this->before;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getAfter(): array
    {
        return $this->after;
    }

    public function getEventVersion(): int
    {
        return $this->eventVersion;
    }

    public function getOccurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return list<int>
     */
    public function getCausationChain(): array
    {
        return $this->causationChain;
    }

    /**
     * Ключ идемпотентности событийного запуска.
     */
    public function dedupeKey(): string
    {
        return sprintf(
            'event:%s:%s:%d:%d',
            $this->event,
            $this->entity,
            $this->entityId,
            $this->eventVersion,
        );
    }

    /**
     * Монотонная в пределах миллисекунды версия события.
     *
     * Таблицы доменных сущностей не имеют отдельного счетчика версий, а
     * `updated_at` в Postgres хранит секунды. Миллисекундная метка даёт
     * достаточно уникальный ключ идемпотентности для событий автоматизации.
     */
    public static function nextVersion(): int
    {
        /** @var int $last */
        static $last = 0;

        $candidate = (int) floor(microtime(true) * 1000);
        if ($candidate <= $last) {
            $candidate = $last + 1;
        }
        $last = $candidate;

        return $candidate;
    }

    /**
     * Поля, реально изменившиеся между снимками (для условий `changed_*`).
     *
     * @return list<string>
     */
    public function changedFields(): array
    {
        $fields = [];
        $keys = array_unique([...array_keys($this->before), ...array_keys($this->after)]);

        foreach ($keys as $key) {
            if (!is_string($key)) {
                continue;
            }
            if (($this->before[$key] ?? null) !== ($this->after[$key] ?? null)) {
                $fields[] = $key;
            }
        }

        return $fields;
    }
}
