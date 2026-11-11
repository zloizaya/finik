<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Exception\DealConflictException;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Exception\DealTagNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Service\DealTagServiceInterface;
use Cycle\Database\DatabaseInterface;

use function array_key_exists;
use function array_unique;
use function array_values;
use function is_string;
use function preg_match;
use function sort;
use function trim;

final class DealTagService implements DealTagServiceInterface
{
    private const ENTITY_TYPE = 'deal_tag';

    public function __construct(
        private readonly DealTagRepositoryInterface $tags,
        private readonly DealRepositoryInterface $deals,
        private readonly AuditServiceInterface $auditService,
        private readonly DatabaseInterface $database,
    ) {
    }

    public function findAll(bool $onlyActive = false): array
    {
        return $this->tags->findAll($onlyActive);
    }

    public function findById(int $id): DealTag
    {
        return $this->tags->findById($id) ?? throw DealTagNotFoundException::forId($id);
    }

    public function findByDeal(int $dealId): array
    {
        return $this->tags->findTagsByDeal($dealId);
    }

    public function create(array $data, ?int $actorId = null): DealTag
    {
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            throw DealValidationException::invalid('Deal tag name must not be empty.');
        }
        if ($this->tags->existsByName($name)) {
            throw DealConflictException::duplicateTagName($name);
        }

        $tag = new DealTag(
            name: $name,
            color: $this->color($data['color'] ?? null),
            sortOrder: array_key_exists('sortOrder', $data)
                ? $data['sortOrder']
                : $this->tags->maxSortOrder() + 1,
            isActive: array_key_exists('isActive', $data) ? $data['isActive'] : true,
        );
        $this->tags->save($tag);

        $this->auditService->log(self::ENTITY_TYPE, (string) $tag->getId(), AuditAction::Create, $actorId);

        return $tag;
    }

    public function update(int $id, array $data, ?int $actorId = null): DealTag
    {
        $tag = $this->findById($id);
        $before = $this->snapshot($tag);

        if (array_key_exists('name', $data)) {
            $name = trim($data['name']);
            if ($name === '') {
                throw DealValidationException::invalid('Deal tag name must not be empty.');
            }
            if ($this->tags->existsByName($name, $id)) {
                throw DealConflictException::duplicateTagName($name);
            }
            $tag->changeName($name);
        }
        if (array_key_exists('color', $data)) {
            $tag->changeColor($this->color($data['color']));
        }
        if (array_key_exists('sortOrder', $data)) {
            $tag->changeSortOrder($data['sortOrder']);
        }
        if (array_key_exists('isActive', $data)) {
            $tag->setActive($data['isActive']);
        }

        $this->tags->save($tag);
        $changes = $this->auditService->diff($before, $this->snapshot($tag));
        if ($changes !== []) {
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        return $tag;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $tag = $this->findById($id);
        $usage = $this->tags->countUsageByTagIds([$id]);

        if (($usage[$id] ?? 0) > 0) {
            throw DealConflictException::tagInUse($id);
        }

        $this->tags->delete($tag);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    public function reorder(array $tagIds, ?int $actorId = null): array
    {
        $tags = $this->tags->findAll();
        $existingIds = [];
        foreach ($tags as $tag) {
            $existingIds[] = (int) $tag->getId();
        }

        $requested = array_values(array_unique($tagIds));
        sort($existingIds);
        sort($requested);

        if ($existingIds !== $requested) {
            throw DealValidationException::invalid('Reorder must contain every tag exactly once.');
        }

        $byId = [];
        foreach ($tags as $tag) {
            $byId[(int) $tag->getId()] = $tag;
        }

        $this->database->transaction(function () use ($tagIds, $byId): void {
            foreach ($tagIds as $sortOrder => $tagId) {
                $tag = $byId[$tagId] ?? throw DealTagNotFoundException::forId($tagId);
                $tag->changeSortOrder($sortOrder);
                $this->tags->save($tag);
            }
        });

        $this->auditService->log(
            self::ENTITY_TYPE,
            'reorder',
            AuditAction::Update,
            $actorId,
            ['action' => 'deal_tag.reorder', 'tagIds' => $tagIds],
        );

        return $this->tags->findAll();
    }

    public function syncTags(int $dealId, array $tagIds, ?int $actorId = null): void
    {
        $this->deals->findById($dealId) ?? throw DealNotFoundException::forId($dealId);

        $normalized = [];
        foreach ($tagIds as $tagId) {
            if ($tagId < 1) {
                throw DealValidationException::invalid('Deal tag id must be a positive integer.');
            }
            if ($this->tags->findById($tagId) === null) {
                throw DealValidationException::invalid("Deal tag {$tagId} not found.");
            }
            $normalized[] = $tagId;
        }

        /** @var list<int> $normalized */
        $normalized = array_values(array_unique($normalized));

        $before = $this->tags->findTagIdsByDeal($dealId);
        $this->tags->syncTags($dealId, $normalized);

        $this->auditService->log(
            'deal',
            (string) $dealId,
            AuditAction::Update,
            $actorId,
            ['tags' => ['old' => $before, 'new' => $normalized]],
        );
    }

    private function color(mixed $color): ?string
    {
        if ($color === null || $color === '') {
            return null;
        }

        if (!is_string($color) || preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            throw DealValidationException::invalidColor((string) $color);
        }

        return $color;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(DealTag $tag): array
    {
        return [
            'name' => $tag->getName(),
            'color' => $tag->getColor(),
            'sortOrder' => $tag->getSortOrder(),
            'isActive' => $tag->isActive(),
        ];
    }
}
