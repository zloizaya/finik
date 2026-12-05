<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Комментарий к сделке (лента активности).
 */
#[Entity(table: 'deal_comments')]
class DealComment
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $dealId;

    #[Column(type: 'text')]
    private string $content;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $authorId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        int $dealId,
        string $content,
        ?int $authorId = null,
        ?DateTimeImmutable $createdAt = null,
    ) {
        if ($dealId < 1) {
            throw new InvalidArgumentException('Deal comment deal id must be positive.');
        }
        if (trim($content) === '') {
            throw new InvalidArgumentException('Deal comment content must not be empty.');
        }

        $this->dealId = $dealId;
        $this->content = trim($content);
        $this->authorId = $authorId;
        $this->createdAt = $createdAt ?? new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDealId(): int
    {
        return $this->dealId;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getAuthorId(): ?int
    {
        return $this->authorId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function changeContent(string $content): void
    {
        if (trim($content) === '') {
            throw new InvalidArgumentException('Deal comment content must not be empty.');
        }

        $this->content = trim($content);
    }
}
