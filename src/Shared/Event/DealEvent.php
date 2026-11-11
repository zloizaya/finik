<?php

declare(strict_types=1);

namespace App\Shared\Event;

/**
 * Имена бизнес-событий модуля Deal.
 *
 * Контекст события — плоские скаляры: `dealId`, `title`, `pipelineId`,
 * `stageId`, `status`, `amount`, `currency`, `reason`.
 */
final class DealEvent
{
    public const CREATED = 'deal.created';
    public const UPDATED = 'deal.updated';
    public const STAGE_CHANGED = 'deal.stage_changed';
    public const WON = 'deal.won';
    public const LOST = 'deal.lost';
    public const REOPENED = 'deal.reopened';
}
