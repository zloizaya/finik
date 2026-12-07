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

namespace App\Module\Crm\Infrastructure\Amo;

use AmoCRM\Client\AmoCRMApiClient;
use AmoCRM\Client\LongLivedAccessToken;
use AmoCRM\Collections\Leads\LeadsCollection;
use AmoCRM\Exceptions\AmoCRMApiNoContentException;
use AmoCRM\Filters\PagesFilter;
use AmoCRM\Models\ContactModel;
use AmoCRM\Models\LeadModel;
use App\Module\Crm\Domain\Enum\AmoImportEntityType;
use App\Module\Crm\Domain\Service\AmoReadApiInterface;
use App\Module\Crm\Domain\ValueObject\AmoPage;
use RuntimeException;

use function array_values;
use function count;
use function in_array;
use function is_array;
use function method_exists;

/**
 * Read-only обёртка над официальным SDK. Намеренно не вызывает add/update/
 * delete: миграция не должна менять данные в amoCRM.
 */
final class AmoSdkReadApi implements AmoReadApiInterface
{
    private readonly AmoCRMApiClient $client;

    public function __construct(string $subdomain, string $accessToken)
    {
        $client = new AmoCRMApiClient();
        $client
            ->setAccessToken(new LongLivedAccessToken($accessToken))
            ->setAccountBaseDomain(AmoDomain::base($subdomain))
            ->setUserAgent('Finik amoCRM migration/1.0');

        $this->client = $client;
    }

    public function fetchPage(AmoImportEntityType $type, int $page, int $limit): AmoPage
    {
        $limit = max(1, min(250, $limit));

        /** @psalm-suppress UndefinedDocblockClass */
        $filter = new PagesFilter();
        /** @psalm-suppress UndefinedDocblockClass */
        $filter->setPage(max(1, $page));
        /** @psalm-suppress UndefinedDocblockClass */
        $filter->setLimit($limit);

        try {
            /** @psalm-suppress MixedArgument */
            if ($type === AmoImportEntityType::CALLS) {
                return $this->fetchCalls($page, $limit);
            }

            $collection = match ($type) {
                AmoImportEntityType::COMPANIES => $this->client->companies()->get($filter),
                AmoImportEntityType::CONTACTS => $this->client->contacts()->get($filter),
                AmoImportEntityType::LEADS => $this->client->leads()->get($filter, ['catalog_elements', 'contacts']),
                AmoImportEntityType::TASKS => $this->client->tasks()->get($filter),
                AmoImportEntityType::EVENTS => $this->client->events()->get($filter),
                AmoImportEntityType::UNSORTED => $this->client->unsorted()->get($filter),
                AmoImportEntityType::CUSTOMERS => $this->client->customers()->get($filter),
                AmoImportEntityType::CATALOGS => $this->client->catalogs()->get($filter),
                default => throw new RuntimeException('Entity type is not pageable: ' . $type->value),
            };
        } catch (AmoCRMApiNoContentException) {
            return new AmoPage([], false);
        }

        if ($collection === null) {
            return new AmoPage([], false);
        }

        /** @var list<array<string, mixed>> $items */
        $items = $type === AmoImportEntityType::LEADS && $collection instanceof LeadsCollection
            ? $this->leadItemsWithContacts($collection)
            : array_values($collection->toArray());

        return new AmoPage($items, count($items) >= $limit);
    }

    public function fetchCalls(int $page, int $limit): AmoPage
    {
        $limit = max(1, min(250, $limit));

        /** @psalm-suppress MixedAssignment */
        $response = $this->client->getRequest()->get('api/v4/calls', [
            'page' => max(1, $page),
            'limit' => $limit,
        ]);

        /** @psalm-suppress MixedArrayAccess */
        $rawItems = $response['_embedded']['calls'] ?? [];
        if (!is_array($rawItems)) {
            return new AmoPage([], false);
        }

        $items = [];
        foreach ($rawItems as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $items[] = $item;
            }
        }

        /** @psalm-suppress MixedArrayAccess */
        $pageCount = isset($response['_page_count']) && is_numeric($response['_page_count'])
            ? (int) $response['_page_count']
            : null;
        $hasNext = $pageCount !== null ? $page < $pageCount : count($items) >= $limit;

        return new AmoPage($items, $hasNext);
    }

    public function fetchTalks(int $page, int $limit): AmoPage
    {
        $limit = max(1, min(250, $limit));

        /** @psalm-suppress MixedAssignment */
        $response = $this->client->getRequest()->get('api/v4/talks', [
            'page' => max(1, $page),
            'limit' => $limit,
        ]);

        return $this->pageFromResponse($response, 'talks', $page, $limit);
    }

    public function fetchTalkMessages(
        int $talkId,
        int $page,
        int $limit,
        ?int $fromTimestamp = null,
        ?int $toTimestamp = null,
    ): AmoPage {
        $limit = max(1, min(250, $limit));
        $params = [
            'page' => max(1, $page),
            'limit' => $limit,
        ];
        if ($fromTimestamp !== null) {
            $params['filter[created_at][from]'] = $fromTimestamp;
        }
        if ($toTimestamp !== null) {
            $params['filter[created_at][to]'] = $toTimestamp;
        }

        /** @psalm-suppress MixedAssignment */
        $response = $this->client->getRequest()->get(
            'api/v4/talks/' . $talkId . '/messages',
            $params,
        );

        return $this->pageFromResponse($response, 'messages', $page, $limit);
    }

    public function fetchCatalogElements(int $catalogId, int $page, int $limit): AmoPage
    {
        $limit = max(1, min(250, $limit));
        /** @psalm-suppress UndefinedDocblockClass */
        $filter = new PagesFilter();
        /** @psalm-suppress UndefinedDocblockClass */
        $filter->setPage(max(1, $page));
        /** @psalm-suppress UndefinedDocblockClass */
        $filter->setLimit($limit);

        try {
            /** @psalm-suppress MixedArgument */
            $collection = $this->client->catalogElements($catalogId)->get($filter);
        } catch (AmoCRMApiNoContentException) {
            return new AmoPage([], false);
        }

        if ($collection === null) {
            return new AmoPage([], false);
        }

        /** @var list<array<string, mixed>> $items */
        $items = array_values($collection->toArray());

        return new AmoPage($items, count($items) >= $limit);
    }

    /**
     * `LeadModel::toArray()` вызывает `ContactModel::toArray()`, который теряет
     * `is_main`. Для миграции важен именно признак основного контакта, поэтому
     * заменяем вложенные контакты на `ContactModel::toLeadApi()` (id + is_main).
     *
     * @return list<array<string, mixed>>
     */
    private function leadItemsWithContacts(LeadsCollection $collection): array
    {
        $items = [];
        foreach ($collection as $lead) {
            if (!$lead instanceof LeadModel) {
                continue;
            }

            /** @var array<string, mixed> $item */
            $item = $lead->toArray();
            $contacts = $lead->getContacts();
            if ($contacts !== null) {
                $contactLinks = [];
                foreach ($contacts as $contact) {
                    if ($contact instanceof ContactModel) {
                        $contactLinks[] = $contact->toLeadApi();
                    }
                }
                $item['contacts'] = $contactLinks;
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * Entity Links API: связи конкретной сущности. Для сделки контакты лежат
     * здесь, а не в самой карточке, если extract не запросил `with=contacts`.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchEntityLinks(string $entityType, int $entityId): array
    {
        if (!in_array($entityType, ['leads', 'contacts', 'companies', 'customers'], true)) {
            throw new RuntimeException('Links are not supported for entity type: ' . $entityType);
        }

        try {
            /** @psalm-suppress MixedAssignment */
            $response = $this->client->getRequest()->get(
                'api/v4/' . $entityType . '/' . $entityId . '/links',
            );
        } catch (AmoCRMApiNoContentException) {
            return [];
        }

        /** @psalm-suppress MixedArrayAccess */
        $rawLinks = $response['_embedded']['links'] ?? [];
        if (!is_array($rawLinks)) {
            return [];
        }

        $links = [];
        foreach ($rawLinks as $link) {
            if (is_array($link)) {
                /** @var array<string, mixed> $link */
                $links[] = $link;
            }
        }

        return $links;
    }

    public function fetchReference(AmoImportEntityType $type): array
    {
        return match ($type) {
            AmoImportEntityType::USERS => $this->collectionToArray($this->client->users()->get()),
            AmoImportEntityType::PIPELINES => $this->collectionToArray($this->client->pipelines()->get()),
            AmoImportEntityType::CUSTOM_FIELDS => $this->fetchCustomFields(),
            AmoImportEntityType::TAGS => $this->fetchTags(),
            default => throw new RuntimeException('Entity type is not a reference: ' . $type->value),
        };
    }

    public function fetchNotes(string $entityType, int $parentId): array
    {
        if (!in_array($entityType, ['leads', 'contacts', 'companies'], true)) {
            throw new RuntimeException('Notes are not supported for entity type: ' . $entityType);
        }

        try {
            /** @psalm-suppress MixedMethodCall */
            $collection = $this->client->notes($entityType)->getByParentId($parentId);
        } catch (AmoCRMApiNoContentException) {
            return [];
        }

        return $this->collectionToArray($collection);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchCustomFields(): array
    {
        $result = [];
        foreach (['leads', 'contacts', 'companies'] as $entityType) {
            $collection = $this->client->customFields($entityType)->get();
            foreach ($this->collectionToArray($collection) as $item) {
                $item['_entity_type'] = $entityType;
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchTags(): array
    {
        $result = [];
        foreach (['leads', 'contacts', 'companies'] as $entityType) {
            $collection = $this->client->tags($entityType)->get();
            if ($collection === null) {
                continue;
            }

            foreach ($this->collectionToArray($collection) as $item) {
                $item['_entity_type'] = $entityType;
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $response
     */
    private function pageFromResponse(array $response, string $embeddedKey, int $page, int $limit): AmoPage
    {
        $rawItems = $response['_embedded'][$embeddedKey] ?? [];
        if (!is_array($rawItems)) {
            return new AmoPage([], false);
        }

        $items = [];
        foreach ($rawItems as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $items[] = $item;
            }
        }

        $pageCount = isset($response['_page_count']) && is_numeric($response['_page_count'])
            ? (int) $response['_page_count']
            : null;
        $hasNext = $pageCount !== null ? $page < $pageCount : count($items) >= $limit;

        return new AmoPage($items, $hasNext);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectionToArray(mixed $collection): array
    {
        if ($collection === null) {
            return [];
        }
        if (!is_array($collection) && (!is_object($collection) || !method_exists($collection, 'toArray'))) {
            throw new RuntimeException('Unexpected amoCRM SDK collection type.');
        }

        $items = is_array($collection) ? $collection : $collection->toArray();
        if (!is_array($items)) {
            throw new RuntimeException('Unexpected amoCRM SDK collection payload.');
        }

        $result = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $result[] = $item;
            }
        }

        return $result;
    }
}
