<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Exception;

use App\Module\Absence\Domain\Entity\Absence;
use Yiisoft\ErrorHandler\Exception\UserException;

use function sprintf;

#[UserException]
final class AbsenceOverlapException extends \RuntimeException
{
    private function __construct(
        private readonly Absence $conflict,
        private readonly string $typeName,
    ) {
        parent::__construct(sprintf(
            'Период пересекается с отсутствием «%s» с %s по %s.',
            $typeName,
            $conflict->getStartDate()->format('d.m.Y'),
            $conflict->getEndDate()->format('d.m.Y'),
        ));
    }

    public static function forAbsence(Absence $conflict, string $typeName): self
    {
        return new self($conflict, $typeName);
    }

    public function getConflict(): Absence
    {
        return $this->conflict;
    }

    public function getTypeName(): string
    {
        return $this->typeName;
    }
}
