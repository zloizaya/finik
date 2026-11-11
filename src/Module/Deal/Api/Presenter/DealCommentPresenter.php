<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\Entity\DealComment;

/**
 * @implements PresenterInterface<DealComment>
 */
final readonly class DealCommentPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof DealComment) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'dealId' => $value->getDealId(),
            'content' => $value->getContent(),
            'authorId' => $value->getAuthorId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
