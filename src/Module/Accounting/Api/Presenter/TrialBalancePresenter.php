<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Accounting\Domain\ValueObject\TrialBalanceRow;

/**
 * @implements PresenterInterface<TrialBalanceRow>
 */
final readonly class TrialBalancePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        /** @var TrialBalanceRow $value */
        return $value->toArray();
    }
}
