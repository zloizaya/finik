<?php

declare(strict_types=1);

namespace App\Module\Currency\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Repository\CurrencyRepositoryInterface;

/**
 * Валюта справочника вместе с количеством использований.
 *
 * @implements PresenterInterface<Currency>
 */
final readonly class CurrencyPresenter implements PresenterInterface
{
    public function __construct(
        private CurrencyRepositoryInterface $currencies,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof Currency) {
            return [];
        }

        return [
            'code' => $value->getCode(),
            'name' => $value->getName(),
            'symbol' => $value->getSymbol(),
            'minorUnits' => $value->getMinorUnits(),
            'isActive' => $value->isActive(),
            'sortOrder' => $value->getSortOrder(),
            'usageCount' => $this->currencies->countUsage($value->getCode()),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
