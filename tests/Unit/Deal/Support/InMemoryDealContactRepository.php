<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Repository\DealContactRepositoryInterface;

use function array_filter;
use function array_keys;
use function array_slice;
use function array_values;
use function count;
use function usort;

final class InMemoryDealContactRepository implements DealContactRepositoryInterface
{
    /** @var array<int, array<int, bool>> dealId => contactId => isMain */
    private array $links = [];

    /** @var list<int> */
    public array $dealIds = [];

    /** @var list<int> */
    public array $contactIds = [];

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
                $isMain = $normalized[$contactId] || $isMain;
            }
            $normalized[$contactId] = $isMain;
            if ($isMain) {
                $explicitMain = $contactId;
            }
        }

        if ($normalized === []) {
            return null;
        }

        $existing = $this->links[$dealId] ?? [];
        $existingMain = null;
        foreach ($existing as $contactId => $isMain) {
            if ($isMain) {
                $existingMain = $contactId;
                break;
            }
        }

        $mainContactId = $explicitMain ?? $existingMain ?? array_keys($normalized)[0];
        foreach ($normalized as $contactId => $isMain) {
            $existing[$contactId] = $contactId === $mainContactId;
        }
        if (isset($existing[$mainContactId])) {
            $existing[$mainContactId] = true;
        }

        $result = [];
        foreach ($existing as $contactId => $isMain) {
            $result[$contactId] = $isMain;
        }
        $this->links[$dealId] = $result;

        return $mainContactId;
    }

    public function findByDeal(int $dealId): array
    {
        $contacts = [];
        foreach ($this->links[$dealId] ?? [] as $contactId => $isMain) {
            $contacts[] = ['contactId' => (int) $contactId, 'isMain' => $isMain];
        }

        usort(
            $contacts,
            static fn(array $left, array $right): int => $left['contactId'] <=> $right['contactId'],
        );

        return $contacts;
    }

    public function countAll(): int
    {
        $count = 0;
        foreach ($this->links as $links) {
            $count += count($links);
        }

        return $count;
    }

    public function findDealIdsWithoutContacts(int $limit = 100): array
    {
        return array_values(array_slice(array_values(array_filter(
            $this->dealIds,
            fn(int $dealId): bool => !isset($this->links[$dealId]),
        )), 0, $limit));
    }

    public function findContactIdsWithoutDeals(int $limit = 100): array
    {
        $linked = [];
        foreach ($this->links as $links) {
            foreach (array_keys($links) as $contactId) {
                $linked[(int) $contactId] = true;
            }
        }

        return array_values(array_slice(array_values(array_filter(
            $this->contactIds,
            static fn(int $contactId): bool => !isset($linked[$contactId]),
        )), 0, $limit));
    }

    /**
     * @return array<int, array<int, bool>>
     */
    public function all(): array
    {
        return $this->links;
    }
}
