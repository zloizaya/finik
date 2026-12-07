<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;

/**
 * @implements PresenterInterface<AbsenceType>
 */
final readonly class AbsenceTypePresenter implements PresenterInterface
{
    public function __construct(
        private AbsenceRepositoryInterface $absences,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof AbsenceType) {
            return [];
        }

        $id = $value->getId();

        return [
            'id' => $id,
            'name' => $value->getName(),
            'code' => $value->getCode(),
            'color' => $value->getColor(),
            'isActive' => $value->isActive(),
            'sortOrder' => $value->getSortOrder(),
            // usageCount учитывает и мягко удалённые отсутствия: тип нельзя
            // удалить, пока на него ссылается хотя бы одна строка (FK RESTRICT).
            'usageCount' => $id !== null ? $this->absences->countByType($id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
