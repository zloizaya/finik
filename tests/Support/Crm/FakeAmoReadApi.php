<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Module\Crm\Domain\Enum\AmoImportEntityType;
use App\Module\Crm\Domain\Service\AmoReadApiInterface;
use App\Module\Crm\Domain\ValueObject\AmoPage;
use Throwable;

final class FakeAmoReadApi implements AmoReadApiInterface
{
    public int $lastPage = 0;

    public ?Throwable $talkMessagesError = null;

    /** @var list<array<string, mixed>> */
    public array $reference = [];

    /** @var array<string, list<array<string, mixed>>> */
    public array $notes = [];

    /** @var array<int, list<array<string, mixed>>> */
    public array $calls = [];

    /** @var array<int, list<array<string, mixed>>> */
    public array $talks = [];

    /** @var array<int, array<int, list<array<string, mixed>>>> */
    public array $talkMessages = [];

    /** @var array<string, list<array<string, mixed>>> */
    public array $entityLinks = [];

    /**
     * @param array<int, list<array<string, mixed>>> $pages
     */
    public function __construct(private readonly array $pages) {}

    public function fetchPage(AmoImportEntityType $type, int $page, int $limit): AmoPage
    {
        if ($type === AmoImportEntityType::CALLS) {
            return $this->fetchCalls($page, $limit);
        }

        $this->lastPage = $page;
        $items = $this->pages[$page] ?? [];

        return new AmoPage($items, isset($this->pages[$page + 1]));
    }

    public function fetchCalls(int $page, int $limit): AmoPage
    {
        $items = $this->calls[$page] ?? [];

        return new AmoPage($items, isset($this->calls[$page + 1]));
    }

    public function fetchTalks(int $page, int $limit): AmoPage
    {
        $items = $this->talks[$page] ?? [];

        return new AmoPage($items, isset($this->talks[$page + 1]));
    }

    public function fetchTalkMessages(
        int $talkId,
        int $page,
        int $limit,
        ?int $fromTimestamp = null,
        ?int $toTimestamp = null,
    ): AmoPage {
        if ($this->talkMessagesError !== null) {
            throw $this->talkMessagesError;
        }

        $items = $this->talkMessages[$talkId][$page] ?? [];

        return new AmoPage($items, isset($this->talkMessages[$talkId][$page + 1]));
    }

    public function fetchCatalogElements(int $catalogId, int $page, int $limit): AmoPage
    {
        $items = $this->pages[$catalogId][$page] ?? [];

        return new AmoPage($items, isset($this->pages[$catalogId][$page + 1]));
    }

    public function fetchEntityLinks(string $entityType, int $entityId): array
    {
        return $this->entityLinks[$entityType . ':' . $entityId] ?? [];
    }

    public function fetchReference(AmoImportEntityType $type): array
    {
        return $this->reference;
    }

    public function fetchNotes(string $entityType, int $parentId): array
    {
        return $this->notes[$entityType . ':' . $parentId] ?? [];
    }
}
