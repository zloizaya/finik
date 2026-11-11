<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\ValueObject\DealImportResult;

/**
 * @implements PresenterInterface<DealImportResult>
 */
final readonly class DealImportResultPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof DealImportResult) {
            return [];
        }

        return $value->toArray();
    }
}
