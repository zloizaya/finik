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

namespace App\Module\Crm\Application\Service;

use App\Module\Crm\Domain\Entity\AmoImportRun;
use App\Shared\Amo\Domain\Enum\AmoImportEntityType;

use function iterator_to_array;

/**
 * Оркестрация полной миграции amoCRM: CLI-команды и админские HTTP-эндпоинты
 * используют один и тот же порядок сущностей и одни и те же значения по
 * умолчанию.
 */
final readonly class AmoImportRunner
{
    public function __construct(
        private AmoExtractService $extractService,
        private AmoLoadService $loadService,
    ) {
    }

    /**
     * @param list<AmoImportEntityType>|null $types null — все поддерживаемые типы, как `crm:amocrm:extract` без `--entity`.
     * @param null|callable(AmoImportEntityType):void $onType
     * @return iterable<AmoImportRun>
     */
    public function extractEach(
        ?array $types = null,
        int $limit = 0,
        int $sleepMs = 200,
        ?callable $onType = null,
    ): iterable {
        foreach ($types ?? AmoImportEntityType::cases() as $type) {
            if ($onType !== null) {
                $onType($type);
            }

            yield $this->extractService->extract($type, $limit, $sleepMs);
        }
    }

    /**
     * @param list<AmoImportEntityType>|null $types null — все поддерживаемые типы.
     * @return list<AmoImportRun>
     */
    public function extractAll(?array $types = null, int $limit = 0, int $sleepMs = 200): array
    {
        return iterator_to_array($this->extractEach($types, $limit, $sleepMs), false);
    }

    /**
     * Дозагрузка только связей сделок с контактами (Entity Links API) для
     * уже выгруженных сделок. Не перекачивает карточки целиком.
     */
    public function refreshLeadContacts(int $limit = 0, int $sleepMs = 200): AmoImportRun
    {
        return $this->extractService->refreshLeadContacts($limit, $sleepMs);
    }

    /**
     * @param list<AmoImportEntityType>|null $types null — основные типы, как `crm:amocrm:load` без `--entity`.
     * @param list<int> $excludeStatusIds
     * @param null|callable(AmoImportEntityType):void $onType
     * @return iterable<AmoImportRun>
     */
    public function loadEach(
        ?array $types = null,
        int $limit = 0,
        array $excludeStatusIds = [],
        ?callable $onType = null,
    ): iterable {
        foreach ($types ?? self::loadTypes() as $type) {
            if ($onType !== null) {
                $onType($type);
            }

            yield $this->loadService->load($type, $limit, $excludeStatusIds);
        }
    }

    /**
     * @param list<AmoImportEntityType>|null $types null — основные типы.
     * @param list<int> $excludeStatusIds
     * @return list<AmoImportRun>
     */
    public function loadAll(
        ?array $types = null,
        int $limit = 0,
        array $excludeStatusIds = [],
    ): array {
        return iterator_to_array($this->loadEach($types, $limit, $excludeStatusIds), false);
    }

    /**
     * Основные сущности для загрузки (порядок совпадает с CLI-командой):
     * воронки и поля — до сделок, каталоги — до их элементов.
     *
     * @return list<AmoImportEntityType>
     */
    public static function loadTypes(): array
    {
        return [
            AmoImportEntityType::PIPELINES,
            AmoImportEntityType::CUSTOM_FIELDS,
            AmoImportEntityType::TAGS,
            AmoImportEntityType::COMPANIES,
            AmoImportEntityType::CONTACTS,
            AmoImportEntityType::LEADS,
            AmoImportEntityType::TASKS,
            AmoImportEntityType::NOTES,
            AmoImportEntityType::CALLS,
            AmoImportEntityType::EVENTS,
            AmoImportEntityType::UNSORTED,
            AmoImportEntityType::CUSTOMERS,
            AmoImportEntityType::CATALOGS,
            AmoImportEntityType::CATALOG_ELEMENTS,
        ];
    }
}
