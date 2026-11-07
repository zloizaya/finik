<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Application\Service;

use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentFlow\Domain\Exception\DocumentValidationException;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentRegistryServiceInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

use function array_map;
use function is_string;

final readonly class DocumentRegistryService implements DocumentRegistryServiceInterface
{
    public function __construct(
        private DocumentRepositoryInterface $documents,
        private DocumentServiceInterface $service,
        private CounterpartyRepositoryInterface $counterparties,
    ) {
    }

    public function search(array $filters, int $page = 1, int $perPage = 50): PaginatedResult
    {
        if (isset($filters['q']) && is_string($filters['q']) && trim($filters['q']) !== '') {
            $filters['q'] = trim($filters['q']);
            $ids = [];
            foreach ($this->counterparties->findAllActive() as $counterparty) {
                if (mb_stripos($counterparty->getName() ?? '', $filters['q']) !== false) {
                    $ids[] = $counterparty->getId();
                }
            }
            $filters['counterpartyIds'] = array_values(array_filter($ids));
        }

        return $this->documents->searchPage($filters, new PaginationParams($page, $perPage));
    }

    public function archiveBulk(array $ids, string $reason, ?int $actorId = null): array
    {
        if (count($ids) > 200) {
            throw DocumentValidationException::tooManyItems(200);
        }
        $archived = 0;
        $skipped = 0;
        $errors = [];
        foreach ($ids as $id) {
            try {
                $this->service->archive($id, $reason, $actorId);
                $archived++;
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = ['id' => $id, 'message' => $e->getMessage()];
            }
        }

        return [
            'applied' => $archived,
            'skipped' => $skipped,
            'errors' => $errors,
            // BC: прежний ключ архивации сохранён.
            'archived' => $archived,
        ];
    }
}
