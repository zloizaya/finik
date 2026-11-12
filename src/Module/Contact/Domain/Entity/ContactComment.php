<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function sprintf;
use function trim;

/**
 * Комментарий к контакту (лента активности).
 */
#[Entity(table: 'contact_comments')]
class ContactComment
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $contactId;

    #[Column(type: 'text')]
    private string $content;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $authorId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(int $contactId, string $content, ?int $authorId = null)
    {
        if ($contactId < 1) {
            throw new InvalidArgumentException('Contact comment contact id must be positive.');
        }
        if (trim($content) === '') {
            throw new InvalidArgumentException('Contact comment content must not be empty.');
        }

        $this->contactId = $contactId;
        $this->content = trim($content);
        $this->authorId = $authorId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContactId(): int
    {
        return $this->contactId;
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
            throw new InvalidArgumentException(
                sprintf('Contact comment #%s content must not be empty.', (string) $this->id),
            );
        }

        $this->content = trim($content);
    }
}
