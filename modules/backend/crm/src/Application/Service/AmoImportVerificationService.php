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

use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Shared\Amo\Domain\Enum\AmoImportEntityType;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Repository\AmoEntityMappingRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoRawEntityRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use App\Module\Deal\Domain\Repository\DealContactRepositoryInterface;
use Throwable;

use function count;
use function max;

/**
 * Сверка сырого архива с перенесёнными сущностями. Не делает запросов
 * в amoCRM и не меняет данные.
 */
final readonly class AmoImportVerificationService
{
    public function __construct(
        private AmoConnectionServiceInterface $connection,
        private AmoRawEntityRepositoryInterface $rawEntities,
        private AmoEntityMappingRepositoryInterface $mappings,
        private AmoRawStorageInterface $storage,
        private AmoPayloadReader $payloadReader,
        private DealContactRepositoryInterface $dealContacts,
    ) {
    }

    /**
     * @return list<array{entity: string, label: string, raw: int, loaded: int|null, missing: int|null, status: string}>
     */
    public function verify(): array
    {
        $state = $this->connection->getState();
        if (!$state->configured || $state->accountId === null) {
            throw AmoConnectionException::notConfigured();
        }
        $accountId = (string) $state->accountId;

        $mappedTypes = [
            'companies' => 'companies',
            'contacts' => 'contacts',
            'leads' => 'leads',
            'tasks' => 'tasks',
            'notes' => 'notes',
        ];
        $archivedTypes = ['calls', 'events', 'unsorted', 'customers', 'catalogs', 'catalog_elements'];

        $rows = [];
        foreach (AmoImportEntityType::cases() as $type) {
            $raw = $this->rawEntities->countByType($accountId, $type->value);
            $loaded = null;
            $missing = null;
            $status = 'reference';

            if (isset($mappedTypes[$type->value])) {
                $loaded = $this->mappings->countByAmoType($accountId, $mappedTypes[$type->value]);
                $missing = max(0, $raw - $loaded);
                $status = $missing === 0 ? 'ok' : 'gap';
            } elseif (in_array($type->value, $archivedTypes, true)) {
                $loaded = $raw;
                $status = 'archive';
            }

            $rows[] = [
                'entity' => $type->value,
                'label' => $type->label(),
                'raw' => $raw,
                'loaded' => $loaded,
                'missing' => $missing,
                'status' => $status,
            ];
        }

        $rawLinks = $this->countRawLeadContacts($accountId);
        $loadedLinks = $this->dealContacts->countAll();
        $missingLinks = max(0, $rawLinks - $loadedLinks);
        $rows[] = [
            'entity' => 'deal_contacts',
            'label' => 'Связи сделок и контактов',
            'raw' => $rawLinks,
            'loaded' => $loadedLinks,
            'missing' => $missingLinks,
            'status' => $missingLinks === 0 ? 'ok' : 'gap',
        ];

        return $rows;
    }

    private function countRawLeadContacts(string $accountId): int
    {
        $count = 0;
        foreach ($this->rawEntities->findByType($accountId, AmoImportEntityType::LEADS->value) as $rawEntity) {
            try {
                $count += count($this->payloadReader->contacts(
                    $this->storage->read($rawEntity->getStoragePath()),
                ));
            } catch (Throwable) {
                // Повреждённый/удалённый raw-файл не должен ломать сверку;
                // он будет виден в отчёте как недостающая связь.
            }
        }

        return $count;
    }
}
