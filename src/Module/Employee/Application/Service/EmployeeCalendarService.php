<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Employee\Domain\Entity\EmployeeDocumentKind;
use App\Module\Employee\Domain\Enum\EmployeeCalendarEventType;
use App\Module\Employee\Domain\Repository\EmployeeDocumentKindRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmployeeDocumentRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmployeeProfileRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface;
use App\Module\Employee\Domain\Service\EmployeeCalendarServiceInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Shared\Module\ModuleStateInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_fill_keys;
use function array_map;
use function array_values;
use function checkdate;
use function explode;
use function max;
use function sprintf;
use function strcmp;
use function trim;
use function usort;

final readonly class EmployeeCalendarService implements EmployeeCalendarServiceInterface
{
    public function __construct(
        private EmployeeRepositoryInterface $employees,
        private EmployeeDocumentRepositoryInterface $documents,
        private EmployeeDocumentKindRepositoryInterface $documentKinds,
        private EmploymentContractRepositoryInterface $contracts,
        private EmployeeProfileRepositoryInterface $profiles,
        private ?AbsenceRepositoryInterface $absences = null,
        private ?AbsenceTypeRepositoryInterface $absenceTypes = null,
        private ?ModuleStateInterface $moduleState = null,
    ) {
    }

    public function events(string $from, string $to, ?string $types = null): array
    {
        $fromDate = $this->parseDate($from, 'from');
        $toDate = $this->parseDate($to, 'to');
        if ($fromDate > $toDate) {
            throw new InvalidArgumentException('from: must not be after to.');
        }

        return $this->eventsBetween($fromDate, $toDate, $this->parseTypes($types));
    }

    public function eventsBetween(DateTimeImmutable $from, DateTimeImmutable $to, ?array $types = null): array
    {
        $from = $from->setTime(0, 0, 0);
        $to = $to->setTime(0, 0, 0);
        if ($from > $to) {
            throw new InvalidArgumentException('from: must not be after to.');
        }

        $selected = $types === null
            ? null
            : array_fill_keys(
                array_map(static fn (EmployeeCalendarEventType $type): string => $type->value, $types),
                true,
            );
        if ($selected === []) {
            return [];
        }

        $wanted = static fn (EmployeeCalendarEventType $type): bool => $selected === null || isset($selected[$type->value]);

        $employees = $this->employees->findAll();
        /** @var array<int, Employee> $employeesById */
        $employeesById = [];
        foreach ($employees as $employee) {
            $employeeId = $employee->getId();
            if ($employeeId !== null) {
                $employeesById[$employeeId] = $employee;
            }
        }

        $events = [];

        if ($wanted(EmployeeCalendarEventType::BIRTHDAY)
            || $wanted(EmployeeCalendarEventType::WORK_ANNIVERSARY)
            || $wanted(EmployeeCalendarEventType::PROBATION_END)
        ) {
            foreach ($employeesById as $employeeId => $employee) {
                $name = $employee->getFullName();

                $birthDate = $employee->getBirthDate();
                if ($wanted(EmployeeCalendarEventType::BIRTHDAY) && $birthDate !== null) {
                    $birthYear = (int) $birthDate->format('Y');
                    $startYear = max((int) $from->format('Y'), $birthYear);
                    $endYear = (int) $to->format('Y');
                    for ($year = $startYear; $year <= $endYear; $year++) {
                        $date = $this->dateInYear($birthDate, $year);
                        if ($date < $from || $date > $to) {
                            continue;
                        }
                        $events[] = $this->event(
                            $date,
                            EmployeeCalendarEventType::BIRTHDAY,
                            $employeeId,
                            $name,
                            'День рождения: ' . $name,
                            [
                                'age' => $year - $birthYear,
                                'birthDate' => $birthDate->format('Y-m-d'),
                            ],
                        );
                    }
                }

                if ($wanted(EmployeeCalendarEventType::WORK_ANNIVERSARY)) {
                    $hireDate = $employee->getHireDate();
                    $hireYear = (int) $hireDate->format('Y');
                    $startYear = max((int) $from->format('Y'), $hireYear + 1);
                    $endYear = (int) $to->format('Y');
                    for ($year = $startYear; $year <= $endYear; $year++) {
                        $years = $year - $hireYear;
                        if ($years < 1) {
                            continue;
                        }
                        $date = $this->dateInYear($hireDate, $year);
                        if ($date < $from || $date > $to) {
                            continue;
                        }
                        $events[] = $this->event(
                            $date,
                            EmployeeCalendarEventType::WORK_ANNIVERSARY,
                            $employeeId,
                            $name,
                            sprintf('%d %s в компании: %s', $years, self::yearsWord($years), $name),
                            [
                                'years' => $years,
                                'hireDate' => $hireDate->format('Y-m-d'),
                            ],
                        );
                    }
                }

                $probationEndDate = $employee->getProbationEndDate();
                if ($wanted(EmployeeCalendarEventType::PROBATION_END)
                    && $probationEndDate !== null
                ) {
                    $probationEnd = $probationEndDate->setTime(0, 0, 0);
                    if ($probationEnd >= $from && $probationEnd <= $to) {
                        $events[] = $this->event(
                            $probationEnd,
                            EmployeeCalendarEventType::PROBATION_END,
                            $employeeId,
                            $name,
                            'Конец испытательного срока',
                            ['probationEndDate' => $probationEnd->format('Y-m-d')],
                        );
                    }
                }
            }
        }

        if ($wanted(EmployeeCalendarEventType::CONTRACT_END)) {
            foreach ($this->contracts->findActiveEndingBetween($from, $to) as $contract) {
                $endDate = $contract->getEndDate();
                $contractId = $contract->getId();
                if ($endDate === null || $contractId === null) {
                    continue;
                }
                $employeeId = $contract->getEmployeeId();
                $type = $contract->getType();
                $events[] = $this->event(
                    $endDate,
                    EmployeeCalendarEventType::CONTRACT_END,
                    $employeeId,
                    $this->employeeName($employeesById, $employeeId),
                    sprintf('Истекает договор №%s (%s)', $contract->getNumber(), $type->label()),
                    [
                        'contractId' => $contractId,
                        'contractNumber' => $contract->getNumber(),
                        'contractType' => $type->value,
                        'contractTypeLabel' => $type->label(),
                        'endDate' => $endDate->format('Y-m-d'),
                    ],
                );
            }
        }

        if ($wanted(EmployeeCalendarEventType::DOCUMENT_EXPIRING)) {
            /** @var array<int, EmployeeDocumentKind> $kinds */
            $kinds = [];
            foreach ($this->documentKinds->findAll() as $kind) {
                $kindId = $kind->getId();
                if ($kindId !== null) {
                    $kinds[$kindId] = $kind;
                }
            }

            foreach ($this->documents->findExpiringBetween($from, $to) as $document) {
                $expiresAt = $document->getExpiresAt();
                $documentId = $document->getId();
                if ($expiresAt === null || $documentId === null) {
                    continue;
                }
                $kind = $kinds[$document->getKindId()] ?? null;
                $kindName = $kind?->getName();
                $title = $kindName !== null
                    ? sprintf('Истекает документ «%s» №%s', $kindName, $document->getNumber())
                    : sprintf('Истекает документ №%s', $document->getNumber());
                $events[] = $this->event(
                    $expiresAt,
                    EmployeeCalendarEventType::DOCUMENT_EXPIRING,
                    $document->getEmployeeId(),
                    $this->employeeName($employeesById, $document->getEmployeeId()),
                    $title,
                    [
                        'documentId' => $documentId,
                        'documentNumber' => $document->getNumber(),
                        'kindId' => $document->getKindId(),
                        'kindName' => $kindName,
                        'expiresAt' => $expiresAt->format('Y-m-d'),
                    ],
                );
            }
        }

        if ($wanted(EmployeeCalendarEventType::CERTIFICATION_EXPIRING)) {
            foreach ($this->profiles->findCertificationsExpiringBetween($from, $to) as $certification) {
                $expiresAt = $certification->getExpiresAt();
                $certificationId = $certification->getId();
                if ($expiresAt === null || $certificationId === null) {
                    continue;
                }
                $events[] = $this->event(
                    $expiresAt,
                    EmployeeCalendarEventType::CERTIFICATION_EXPIRING,
                    $certification->getEmployeeId(),
                    $this->employeeName($employeesById, $certification->getEmployeeId()),
                    sprintf('Истекает сертификация «%s»', $certification->getName()),
                    [
                        'certificationId' => $certificationId,
                        'name' => $certification->getName(),
                        'issuer' => $certification->getIssuer(),
                        'number' => $certification->getNumber(),
                        'expiresAt' => $expiresAt->format('Y-m-d'),
                    ],
                );
            }
        }

        if ($wanted(EmployeeCalendarEventType::CONSENT_EXPIRING)) {
            foreach ($this->profiles->findConsentsExpiringBetween($from, $to) as $consent) {
                $expiresAt = $consent->getExpiresAt();
                $consentId = $consent->getId();
                if ($expiresAt === null || $consentId === null || $consent->getRevokedAt() !== null) {
                    continue;
                }
                $type = $consent->getType();
                $typeLabel = self::consentLabel($type);
                $events[] = $this->event(
                    $expiresAt,
                    EmployeeCalendarEventType::CONSENT_EXPIRING,
                    $consent->getEmployeeId(),
                    $this->employeeName($employeesById, $consent->getEmployeeId()),
                    sprintf('Истекает согласие «%s»', $typeLabel),
                    [
                        'consentId' => $consentId,
                        'consentType' => $type,
                        'consentTypeLabel' => $typeLabel,
                        'expiresAt' => $expiresAt->format('Y-m-d'),
                    ],
                );
            }
        }

        if ($wanted(EmployeeCalendarEventType::ABSENCE)
            && $this->absences !== null
            && ($this->moduleState === null || $this->moduleState->isEnabled('absence'))
        ) {
            /** @var array<int, AbsenceType> $typesById */
            $typesById = [];
            if ($this->absenceTypes !== null) {
                foreach ($this->absenceTypes->findAll() as $absenceType) {
                    $typeId = $absenceType->getId();
                    if ($typeId !== null) {
                        $typesById[$typeId] = $absenceType;
                    }
                }
            }

            foreach ($this->absences->findAll(['from' => $from, 'to' => $to]) as $absence) {
                $absenceId = $absence->getId();
                if ($absenceId === null) {
                    continue;
                }
                $startDate = $absence->getStartDate()->setTime(0, 0, 0);
                $endDate = $absence->getEndDate()->setTime(0, 0, 0);
                if ($endDate < $from || $startDate > $to) {
                    continue;
                }
                $date = $startDate > $from ? $startDate : $from;
                if ($date > $to) {
                    continue;
                }
                $type = $typesById[$absence->getTypeId()] ?? null;
                $typeName = $type?->getName() ?? ('Тип #' . $absence->getTypeId());
                $events[] = $this->event(
                    $date,
                    EmployeeCalendarEventType::ABSENCE,
                    $absence->getEmployeeId(),
                    $this->employeeName($employeesById, $absence->getEmployeeId()),
                    'Отсутствие: ' . $typeName,
                    [
                        'absenceId' => $absenceId,
                        'typeId' => $absence->getTypeId(),
                        'typeName' => $typeName,
                        'typeCode' => $type?->getCode(),
                        'startDate' => $startDate->format('Y-m-d'),
                        'endDate' => $endDate->format('Y-m-d'),
                        'comment' => $absence->getComment(),
                    ],
                );
            }
        }

        usort($events, self::compareEvents(...));

        return $events;
    }

    /**
     * @param array<string, scalar|null> $meta
     * @return array{
     *     date: string,
     *     type: string,
     *     employeeId: int,
     *     employeeName: string,
     *     title: string,
     *     meta: array<string, scalar|null>
     * }
     */
    private function event(
        DateTimeImmutable $date,
        EmployeeCalendarEventType $type,
        int $employeeId,
        string $employeeName,
        string $title,
        array $meta,
    ): array {
        return [
            'date' => $date->format('Y-m-d'),
            'type' => $type->value,
            'employeeId' => $employeeId,
            'employeeName' => $employeeName,
            'title' => $title,
            'meta' => $meta,
        ];
    }

    /**
     * @param array{date: string, type: string, employeeId: int, employeeName: string, title: string, meta: array<string, scalar|null>} $a
     * @param array{date: string, type: string, employeeId: int, employeeName: string, title: string, meta: array<string, scalar|null>} $b
     */
    private static function compareEvents(array $a, array $b): int
    {
        return strcmp($a['date'], $b['date'])
            ?: strcmp($a['type'], $b['type'])
            ?: ($a['employeeId'] <=> $b['employeeId'])
            ?: (self::eventSortId($a) <=> self::eventSortId($b));
    }

    /**
     * Стабильный id сущности для сортировки событий одного типа/сотрудника.
     *
     * @param array{date: string, type: string, employeeId: int, employeeName: string, title: string, meta: array<string, scalar|null>} $event
     */
    private static function eventSortId(array $event): int
    {
        foreach (['contractId', 'documentId', 'certificationId', 'consentId', 'absenceId'] as $key) {
            $value = $event['meta'][$key] ?? null;
            if ($value !== null) {
                return (int) $value;
            }
        }

        return 0;
    }

    /**
     * @param array<int, Employee> $employeesById
     */
    private function employeeName(array $employeesById, int $employeeId): string
    {
        return ($employeesById[$employeeId] ?? null)?->getFullName() ?? ('Сотрудник #' . $employeeId);
    }

    private function dateInYear(DateTimeImmutable $source, int $year): DateTimeImmutable
    {
        $month = (int) $source->format('n');
        $day = (int) $source->format('j');
        if (!checkdate($month, $day, $year)) {
            // 29 февраля в невисокосный год переносим на 28 февраля.
            $day = 28;
        }

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    private function parseDate(string $value, string $field): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($field . ': invalid date, expected Y-m-d.');
        }

        return $date;
    }

    /**
     * @return list<EmployeeCalendarEventType>|null null — все типы
     */
    private function parseTypes(?string $raw): ?array
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $types = [];
        foreach (explode(',', $raw) as $part) {
            $value = trim($part);
            if ($value === '') {
                continue;
            }
            $type = EmployeeCalendarEventType::tryFrom($value);
            if ($type === null) {
                throw new InvalidArgumentException('types: unknown event type "' . $value . '".');
            }
            $types[$type->value] = $type;
        }
        if ($types === []) {
            throw new InvalidArgumentException('types: at least one type is required.');
        }

        return array_values($types);
    }

    private static function yearsWord(int $years): string
    {
        $mod100 = $years % 100;
        $mod10 = $years % 10;
        if ($mod10 === 1 && $mod100 !== 11) {
            return 'год';
        }
        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            return 'года';
        }

        return 'лет';
    }

    private static function consentLabel(string $type): string
    {
        return match ($type) {
            'personal_data' => 'Персональные данные',
            'medical' => 'Медицинские данные',
            'military' => 'Воинский учёт',
            default => $type,
        };
    }
}
