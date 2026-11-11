<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\Entity\Deal;

use function array_map;
use function is_array;

/**
 * @implements PresenterInterface<mixed>
 */
final readonly class DealBulkResultPresenter implements PresenterInterface
{
    public function __construct(
        private DealPresenter $dealPresenter,
    ) {}

    public function present(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        /** @var list<Deal> $updated */
        $updated = is_array($value['updated'] ?? null) ? $value['updated'] : [];

        return [
            'applied' => (int) ($value['applied'] ?? 0),
            'skipped' => (int) ($value['skipped'] ?? 0),
            'errors' => is_array($value['errors'] ?? null) ? $value['errors'] : [],
            'updated' => array_map($this->dealPresenter->present(...), $updated),
        ];
    }
}
