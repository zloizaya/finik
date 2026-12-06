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
use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Module\Crm\Domain\Enum\AmoImportEntityType;
use App\Module\Crm\Domain\Enum\AmoImportPhase;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Repository\AmoImportRunRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoRawEntityRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use App\Module\Crm\Domain\Service\AmoReadApiFactoryInterface;
use App\Module\Crm\Domain\Service\AmoReadApiInterface;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

use function array_slice;
use function array_values;
use function hash;
use function is_array;
use function is_int;
use function is_string;
use function json_encode;
use function max;
use function sprintf;
use function substr;
use function trim;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Extract-фаза: читает amoCRM и складывает сырой JSON на диск.
 *
 * Никаких записей в Finik, кроме служебных run/raw-таблиц, на этом этапе нет.
 * Поэтому выгрузку можно безопасно останавливать и повторять.
 */
final readonly class AmoExtractService
{
    public function __construct(
        private AmoConnectionServiceInterface $connection,
        private AmoReadApiFactoryInterface $apiFactory,
        private AmoImportRunRepositoryInterface $runs,
        private AmoRawEntityRepositoryInterface $rawEntities,
        private AmoRawStorageInterface $storage,
        private AmoPayloadReader $payloadReader,
    ) {}

    public function extract(AmoImportEntityType $type, int $limit = 0, int $sleepMs = 200): AmoImportRun
    {
        $accountId = $this->connection->getState()->accountId;
        if ($accountId === null) {
            throw AmoConnectionException::notConfigured();
        }

        $run = new AmoImportRun(
            AmoImportPhase::EXTRACT,
            $type->value,
            ['limit' => $limit, 'sleep_ms' => $sleepMs],
        );
        $this->runs->save($run);
        $run->start();
        $this->runs->save($run);

        $api = $this->apiFactory->create();
        $account = (string) $accountId;

        try {
            if ($type === AmoImportEntityType::NOTES) {
                $run->addExtracted($this->extractNotes($account, $api, $run, $limit, $sleepMs));
            } elseif ($type === AmoImportEntityType::CATALOG_ELEMENTS) {
                $run->addExtracted($this->extractCatalogElements($account, $api, $run, $limit, $sleepMs));
            } elseif ($type->isReference()) {
                $items = $api->fetchReference($type);
                $saved = $this->saveItems($account, $type, $items);
                $run->addExtracted($saved);
            } else {
                $page = 1;
                $remaining = $limit > 0 ? $limit : null;

                while (true) {
                    if ($page > 1 && $sleepMs > 0) {
                        usleep($sleepMs * 1000);
                    }

                    $result = $api->fetchPage($type, $page, 250);
                    if ($result->items === []) {
                        break;
                    }

                    $items = $remaining === null
                        ? $result->items
                        : array_slice($result->items, 0, $remaining);

                    $saved = $this->saveItems($account, $type, $items);
                    $run->addExtracted($saved);
                    $run->setCursor((string) $page);
                    $this->runs->save($run);

                    if ($remaining !== null) {
                        $remaining -= $saved;
                        if ($remaining <= 0) {
                            break;
                        }
                    }

                    if (!$result->hasNext) {
                        break;
                    }

                    ++$page;
                }
            }

            $run->complete();
            $this->runs->save($run);
        } catch (Throwable $exception) {
            $run->fail($exception->getMessage());
            $this->runs->save($run);

            throw $exception;
        }

        return $run;
    }

    /**
     * Дозагрузка связей сделок с контактами для уже выгруженного архива.
     *
     * Сделки, выгруженные до появления `with=contacts`, не содержат контактов
     * в payload. Повторно скачивать 58k сделок не нужно: Entity Links API
     * отдаёт только связи по каждой уже сохранённой сделке. Результат
     * дописывается в тот же raw-файл (`contacts` и `_embedded.contacts`),
     * поэтому последующий `crm:amocrm:load --entity=leads` подхватит связи.
     */
    public function refreshLeadContacts(int $limit = 0, int $sleepMs = 200): AmoImportRun
    {
        $accountId = $this->connection->getState()->accountId;
        if ($accountId === null) {
            throw AmoConnectionException::notConfigured();
        }

        $run = new AmoImportRun(
            AmoImportPhase::EXTRACT,
            'lead_contacts',
            ['limit' => $limit, 'sleep_ms' => $sleepMs, 'refresh_links' => true],
        );
        $this->runs->save($run);
        $run->start();
        $this->runs->save($run);

        $api = $this->apiFactory->create();
        $account = (string) $accountId;
        $processed = 0;
        $consecutiveFailures = 0;

        try {
            foreach ($this->rawEntities->findByType($account, AmoImportEntityType::LEADS->value, $limit) as $rawEntity) {
                if ($processed > 0 && $sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }

                try {
                    $payload = $this->storage->read($rawEntity->getStoragePath());
                    $links = $api->fetchEntityLinks('leads', (int) $rawEntity->getAmoId());
                    $contacts = $this->payloadReader->entityContactLinks($links);

                    $payload['contacts'] = $contacts;
                    if (!isset($payload['_embedded']) || !is_array($payload['_embedded'])) {
                        $payload['_embedded'] = [];
                    }
                    $payload['_embedded']['contacts'] = $contacts;
                    $payload['_embedded']['links'] = $links;

                    $run->addExtracted($this->saveItems($account, AmoImportEntityType::LEADS, [$payload]));
                    $consecutiveFailures = 0;
                } catch (Throwable $exception) {
                    $run->addFailed(1);
                    $run->noteError($rawEntity->getAmoId() . ': ' . $exception->getMessage());
                    $this->runs->save($run);

                    // Не молотим 58k запросов при протухшем токене или
                    // недоступном API: несколько ошибок подряд — стоп.
                    if (++$consecutiveFailures >= 10) {
                        throw new RuntimeException(
                            'Слишком много ошибок подряд при дозагрузке связей: ' . $exception->getMessage(),
                            0,
                            $exception,
                        );
                    }
                }

                ++$processed;
                $run->setCursor($rawEntity->getAmoId());
                $this->runs->save($run);
            }

            $run->complete();
            $this->runs->save($run);
        } catch (Throwable $exception) {
            $run->fail($exception->getMessage());
            $this->runs->save($run);

            throw $exception;
        }

        return $run;
    }

    /**
     * Примечания забираются не страницами, а по родительской сущности.
     * Поэтому extract идёт по уже выгруженным сделкам/контактам/компаниям.
     */
    private function extractNotes(
        string $accountId,
        AmoReadApiInterface $api,
        AmoImportRun $run,
        int $limit,
        int $sleepMs,
    ): int {
        $total = 0;
        $requestCount = 0;

        foreach (['leads', 'contacts', 'companies'] as $parentType) {
            foreach ($this->rawEntities->findByType($accountId, $parentType) as $parent) {
                if ($limit > 0 && $total >= $limit) {
                    return $total;
                }

                if ($requestCount > 0 && $sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }
                ++$requestCount;

                $parentId = (int) $parent->getAmoId();
                $notes = $api->fetchNotes($parentType, $parentId);
                foreach ($notes as &$note) {
                    $note['_parent_type'] = $parentType;
                    $note['_parent_id'] = $parentId;
                }
                unset($note);

                if ($limit > 0) {
                    $notes = array_slice($notes, 0, $limit - $total);
                }

                $saved = $this->saveItems($accountId, AmoImportEntityType::NOTES, $notes);
                $total += $saved;
                $run->setCursor($parentType . ':' . $parentId);
                $this->runs->save($run);
            }
        }

        return $total;
    }

    /**
     * Элементы каталогов забираются по одному каталогу, поэтому сначала
     * нужна выгрузка самих каталогов.
     */
    private function extractCatalogElements(
        string $accountId,
        AmoReadApiInterface $api,
        AmoImportRun $run,
        int $limit,
        int $sleepMs,
    ): int {
        $total = 0;

        foreach ($this->rawEntities->findByType($accountId, AmoImportEntityType::CATALOGS->value) as $catalog) {
            if ($limit > 0 && $total >= $limit) {
                return $total;
            }

            $catalogId = (int) $catalog->getAmoId();
            $catalogPayload = $this->storage->read($catalog->getStoragePath());
            $catalogType = $catalogPayload['type'] ?? $catalogPayload['catalog_type'] ?? null;
            $page = 1;

            while (true) {
                if ($page > 1 && $sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }

                $result = $api->fetchCatalogElements($catalogId, $page, 250);
                if ($result->items === []) {
                    break;
                }

                $items = $result->items;
                foreach ($items as &$item) {
                    $item['_catalog_id'] = $catalogId;
                    $item['_catalog_type'] = is_string($catalogType) ? $catalogType : null;
                }
                unset($item);

                if ($limit > 0) {
                    $items = array_slice($items, 0, $limit - $total);
                }

                $saved = $this->saveItems($accountId, AmoImportEntityType::CATALOG_ELEMENTS, $items);
                $total += $saved;
                $run->setCursor($catalogId . ':' . $page);
                $this->runs->save($run);

                if ($limit > 0 && $total >= $limit) {
                    return $total;
                }
                if (!$result->hasNext) {
                    break;
                }
                ++$page;
            }
        }

        return $total;
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function saveItems(string $accountId, AmoImportEntityType $type, array $items): int
    {
        if ($items === []) {
            return 0;
        }

        /** @var list<array{0: string, 1: array<string, mixed>}> $prepared */
        $prepared = [];
        foreach ($items as $item) {
            $amoId = $this->amoId($type, $item);
            if ($amoId === null) {
                continue;
            }

            $prepared[] = [$amoId, $item];
        }

        $ids = [];
        foreach ($prepared as [$amoId]) {
            $ids[] = $amoId;
        }

        $existing = $this->rawEntities->findByKeys($accountId, $type->value, $ids);
        $entities = [];

        foreach ($prepared as [$amoId, $item]) {
            $json = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $payloadHash = hash('sha256', $json);
            $path = $this->storage->write($accountId, $type->value, $amoId, $item);
            $updatedAt = $this->updatedAt($item);

            $entity = $existing[$amoId] ?? null;
            if ($entity === null) {
                $entity = new AmoRawEntity($accountId, $type->value, $amoId, $path, $payloadHash, $updatedAt);
            } else {
                $entity->refresh($path, $payloadHash, $updatedAt);
            }

            $entities[] = $entity;
        }

        $this->rawEntities->saveAll($entities);

        return count($entities);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function amoId(AmoImportEntityType $type, array $item): ?string
    {
        $id = $item['id'] ?? null;
        if (!is_int($id) && !is_string($id)) {
            return null;
        }
        $id = trim((string) $id);
        if ($id === '') {
            return null;
        }

        $entityType = $item['_entity_type'] ?? null;
        if ($type === AmoImportEntityType::CUSTOM_FIELDS || $type === AmoImportEntityType::TAGS) {
            return is_string($entityType) && $entityType !== '' ? $entityType . ':' . $id : null;
        }

        if ($type === AmoImportEntityType::NOTES) {
            $parentType = $item['_parent_type'] ?? null;
            $parentId = $item['_parent_id'] ?? null;
            if (!is_string($parentType) || !is_int($parentId)) {
                return null;
            }

            return $parentType . ':' . $parentId . ':' . $id;
        }

        if ($type === AmoImportEntityType::CATALOG_ELEMENTS) {
            $catalogId = $item['_catalog_id'] ?? null;
            if (!is_int($catalogId)) {
                return null;
            }

            return $catalogId . ':' . $id;
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function updatedAt(array $item): ?DateTimeImmutable
    {
        $timestamp = $item['updated_at'] ?? $item['created_at'] ?? null;
        if (!is_int($timestamp) || $timestamp <= 0) {
            return null;
        }

        return new DateTimeImmutable('@' . $timestamp);
    }
}
