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

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Repository\DealContactRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

use function array_values;

/**
 * Связь many-to-many `deal_contacts`: отдельной сущности нет, операции идут
 * через Cycle DBAL. Наследуем общий базовый класс ради единого жизненного
 * цикла DI.
 */
final class CycleDealContactRepository extends AbstractCycleRepository implements DealContactRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return Deal::class;
    }

    public function syncForDeal(int $dealId, array $contacts): ?int
    {
        $normalized = [];
        $explicitMain = null;
        foreach ($contacts as $contact) {
            $contactId = $contact['contactId'];
            if ($contactId < 1) {
                continue;
            }

            $isMain = $contact['isMain'];
            if (isset($normalized[$contactId])) {
                $isMain = $normalized[$contactId]['isMain'] || $isMain;
            }
            $normalized[$contactId] = ['contactId' => $contactId, 'isMain' => $isMain];
            if ($isMain) {
                $explicitMain = $contactId;
            }
        }

        if ($normalized === []) {
            return null;
        }

        $existingMain = null;
        /** @var list<array{contact_id: int|string}> $mainRows */
        $mainRows = $this->database
            ->select('contact_id')
            ->from('deal_contacts')
            ->where('deal_id', $dealId)
            ->where('is_main', true)
            ->limit(1)
            ->fetchAll();
        if (isset($mainRows[0])) {
            $existingMain = (int) $mainRows[0]['contact_id'];
        }

        $mainContactId = $explicitMain ?? $existingMain ?? array_values($normalized)[0]['contactId'];
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        $this->database->transaction(function () use ($dealId, $normalized, $mainContactId, $now): void {
            $this->database
                ->update('deal_contacts')
                ->set('is_main', false)
                ->set('updated_at', $now)
                ->where('deal_id', $dealId)
                ->where('is_main', true)
                ->where('contact_id', '!=', $mainContactId)
                ->run();

            foreach ($normalized as $contact) {
                $contactId = $contact['contactId'];
                $isMain = $contactId === $mainContactId;
                $exists = $this->database
                    ->select()
                    ->from('deal_contacts')
                    ->where('deal_id', $dealId)
                    ->where('contact_id', $contactId)
                    ->count() > 0;

                if (!$exists) {
                    $this->database
                        ->insert('deal_contacts')
                        ->columns('deal_id', 'contact_id', 'is_main', 'created_at', 'updated_at')
                        ->values([
                            'deal_id' => $dealId,
                            'contact_id' => $contactId,
                            'is_main' => $isMain,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ])
                        ->run();

                    continue;
                }

                if ($isMain) {
                    $this->database
                        ->update('deal_contacts')
                        ->set('is_main', true)
                        ->set('updated_at', $now)
                        ->where('deal_id', $dealId)
                        ->where('contact_id', $contactId)
                        ->run();
                }
            }
        });

        return $mainContactId;
    }

    public function findByDeal(int $dealId): array
    {
        /** @var list<array{contact_id: int|string, is_main: bool|int|string}> $rows */
        $rows = $this->database
            ->select(['contact_id', 'is_main'])
            ->from('deal_contacts')
            ->where('deal_id', $dealId)
            ->orderBy('is_main', 'DESC')
            ->orderBy('contact_id', 'ASC')
            ->fetchAll();

        $contacts = [];
        foreach ($rows as $row) {
            $contacts[] = [
                'contactId' => (int) $row['contact_id'],
                'isMain' => (bool) $row['is_main'],
            ];
        }

        return $contacts;
    }

    public function countAll(): int
    {
        return $this->database->select()->from('deal_contacts')->count();
    }

    public function findDealIdsWithoutContacts(int $limit = 100): array
    {
        /** @var list<array{id: int|string}> $rows */
        $rows = $this->database
            ->select('d.id')
            ->from('deals as d')
            ->leftJoin('deal_contacts as dc')
            ->on('dc.deal_id', '=', 'd.id')
            ->where('dc.deal_id', null)
            ->where('d.deleted_at', null)
            ->orderBy('d.id', 'ASC')
            ->limit($limit)
            ->fetchAll();

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    public function findContactIdsWithoutDeals(int $limit = 100): array
    {
        /** @var list<array{id: int|string}> $rows */
        $rows = $this->database
            ->select('c.id')
            ->from('contacts as c')
            ->leftJoin('deal_contacts as dc')
            ->on('dc.contact_id', '=', 'c.id')
            ->where('dc.contact_id', null)
            ->where('c.deleted_at', null)
            ->orderBy('c.id', 'ASC')
            ->limit($limit)
            ->fetchAll();

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }
}
