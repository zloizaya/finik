<?php

declare(strict_types=1);

namespace App\Tests\Unit\Employee;

use App\Module\Absence\Domain\Entity\Absence;
use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Employee\Application\Service\EmployeeCalendarService;
use App\Module\Employee\Domain\Entity\EmployeeCertification;
use App\Module\Employee\Domain\Entity\EmployeeConsent;
use App\Module\Employee\Domain\Entity\EmployeeDocument;
use App\Module\Employee\Domain\Entity\EmployeeDocumentKind;
use App\Module\Employee\Domain\Entity\EmploymentContract;
use App\Module\Employee\Domain\Enum\EmployeeCalendarEventType;
use App\Module\Employee\Domain\Repository\EmployeeDocumentKindRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmployeeDocumentRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmployeeProfileRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Shared\Module\ModuleStateInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;
use ReflectionProperty;

use function array_column;

final class EmployeeCalendarServiceTest extends Unit
{
    public function testBuildsAllEventTypesSortedByDateTypeAndId(): void
    {
        $employee = $this->employee();
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findAll')->willReturn([$employee]);

        $kind = new EmployeeDocumentKind('passport', 'Паспорт', true);
        $this->setId($kind, 10);
        $kinds = $this->createMock(EmployeeDocumentKindRepositoryInterface::class);
        $kinds->method('findAll')->willReturn([$kind]);

        $document = new EmployeeDocument(
            7,
            10,
            '4510 123456',
            expiresAt: new DateTimeImmutable('2026-01-15'),
        );
        $this->setId($document, 31);
        $documents = $this->createMock(EmployeeDocumentRepositoryInterface::class);
        $documents->method('findExpiringBetween')->willReturn([$document]);

        $contract = new EmploymentContract(
            7,
            'ТД-001',
            'main',
            new DateTimeImmutable('2025-01-01'),
            'Менеджер',
            1000000,
            endDate: new DateTimeImmutable('2026-03-01'),
            status: 'active',
        );
        $this->setId($contract, 41);
        $contracts = $this->createMock(EmploymentContractRepositoryInterface::class);
        $contracts->method('findActiveEndingBetween')->willReturn([$contract]);

        $certification = new EmployeeCertification(
            7,
            'ISO 9001',
            'Регистр',
            new DateTimeImmutable('2025-01-01'),
            new DateTimeImmutable('2026-04-01'),
        );
        $this->setId($certification, 51);
        $consent = new EmployeeConsent(
            7,
            'personal_data',
            new DateTimeImmutable('2025-01-01'),
            new DateTimeImmutable('2026-05-01'),
        );
        $this->setId($consent, 61);
        $profiles = $this->createMock(EmployeeProfileRepositoryInterface::class);
        $profiles->method('findCertificationsExpiringBetween')->willReturn([$certification]);
        $profiles->method('findConsentsExpiringBetween')->willReturn([$consent]);

        $absenceType = new AbsenceType('Отпуск', 'vacation');
        $this->setId($absenceType, 5);
        $absenceTypes = $this->createMock(AbsenceTypeRepositoryInterface::class);
        $absenceTypes->method('findAll')->willReturn([$absenceType]);

        $absence = new Absence(
            7,
            5,
            new DateTimeImmutable('2025-12-20'),
            new DateTimeImmutable('2026-01-10'),
        );
        $this->setId($absence, 71);
        $absences = $this->createMock(AbsenceRepositoryInterface::class);
        $absences->method('findAll')->willReturn([$absence]);

        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->with('absence')->willReturn(true);

        $service = new EmployeeCalendarService(
            $employees,
            $documents,
            $kinds,
            $contracts,
            $profiles,
            $absences,
            $absenceTypes,
            $moduleState,
        );

        $events = $service->eventsBetween(
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-12-31'),
        );

        self::assertSame(
            [
                '2026-01-01',
                '2026-01-15',
                '2026-02-01',
                '2026-03-01',
                '2026-04-01',
                '2026-05-01',
                '2026-05-15',
                '2026-05-20',
            ],
            array_column($events, 'date'),
        );
        self::assertSame(
            [
                'absence',
                'document_expiring',
                'probation_end',
                'contract_end',
                'certification_expiring',
                'consent_expiring',
                'work_anniversary',
                'birthday',
            ],
            array_column($events, 'type'),
        );

        $byType = [];
        foreach ($events as $event) {
            $byType[$event['type']] = $event;
            self::assertArrayNotHasKey('_sortId', $event);
            self::assertSame(7, $event['employeeId']);
            self::assertSame('Иванов Иван Иванович', $event['employeeName']);
        }

        self::assertSame('День рождения: Иванов Иван Иванович', $byType['birthday']['title']);
        self::assertSame(36, $byType['birthday']['meta']['age']);
        self::assertSame('6 лет в компании: Иванов Иван Иванович', $byType['work_anniversary']['title']);
        self::assertSame(6, $byType['work_anniversary']['meta']['years']);
        self::assertSame('Конец испытательного срока', $byType['probation_end']['title']);
        self::assertSame('Истекает договор №ТД-001 (Основной)', $byType['contract_end']['title']);
        self::assertSame('Истекает документ «Паспорт» №4510 123456', $byType['document_expiring']['title']);
        self::assertSame('Истекает сертификация «ISO 9001»', $byType['certification_expiring']['title']);
        self::assertSame('Истекает согласие «Персональные данные»', $byType['consent_expiring']['title']);
        self::assertSame('Отсутствие: Отпуск', $byType['absence']['title']);
        self::assertSame('2025-12-20', $byType['absence']['meta']['startDate']);
        self::assertSame('2026-01-10', $byType['absence']['meta']['endDate']);
    }

    public function testTypeFilterAndExplicitEventsValidation(): void
    {
        $employee = $this->employee();
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findAll')->willReturn([$employee]);
        $documents = $this->createMock(EmployeeDocumentRepositoryInterface::class);
        $documents->expects($this->never())->method('findExpiringBetween');
        $kinds = $this->createMock(EmployeeDocumentKindRepositoryInterface::class);
        $contracts = $this->createMock(EmploymentContractRepositoryInterface::class);
        $contracts->expects($this->never())->method('findActiveEndingBetween');
        $profiles = $this->createMock(EmployeeProfileRepositoryInterface::class);
        $profiles->expects($this->never())->method('findCertificationsExpiringBetween');
        $profiles->expects($this->never())->method('findConsentsExpiringBetween');

        $service = new EmployeeCalendarService(
            $employees,
            $documents,
            $kinds,
            $contracts,
            $profiles,
        );

        $events = $service->events('2026-05-01', '2026-05-31', 'birthday, work_anniversary,birthday');

        self::assertSame(['work_anniversary', 'birthday'], array_column($events, 'type'));
        self::assertNotEmpty($events);
    }

    public function testBirthdayAndAnniversaryRecurrenceSkipsYearZero(): void
    {
        $employee = $this->employee();
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findAll')->willReturn([$employee]);

        $service = new EmployeeCalendarService(
            $employees,
            $this->createMock(EmployeeDocumentRepositoryInterface::class),
            $this->createMock(EmployeeDocumentKindRepositoryInterface::class),
            $this->createMock(EmploymentContractRepositoryInterface::class),
            $this->createMock(EmployeeProfileRepositoryInterface::class),
        );

        $hireYearEvents = $service->eventsBetween(
            new DateTimeImmutable('2020-01-01'),
            new DateTimeImmutable('2020-12-31'),
            [EmployeeCalendarEventType::WORK_ANNIVERSARY],
        );
        self::assertSame([], $hireYearEvents);

        $anniversaryEvents = $service->eventsBetween(
            new DateTimeImmutable('2021-01-01'),
            new DateTimeImmutable('2021-12-31'),
            [EmployeeCalendarEventType::WORK_ANNIVERSARY],
        );
        self::assertCount(1, $anniversaryEvents);
        self::assertSame('2021-05-15', $anniversaryEvents[0]['date']);
        self::assertSame('1 год в компании: Иванов Иван Иванович', $anniversaryEvents[0]['title']);
        self::assertSame(1, $anniversaryEvents[0]['meta']['years']);
    }

    public function testAbsenceEventsAreSkippedWhenModuleDisabledOrRepositoryMissing(): void
    {
        $employee = $this->employee();
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findAll')->willReturn([$employee]);
        $absences = $this->createMock(AbsenceRepositoryInterface::class);
        $absences->expects($this->never())->method('findAll');
        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->with('absence')->willReturn(false);

        $service = new EmployeeCalendarService(
            $employees,
            $this->createMock(EmployeeDocumentRepositoryInterface::class),
            $this->createMock(EmployeeDocumentKindRepositoryInterface::class),
            $this->createMock(EmploymentContractRepositoryInterface::class),
            $this->createMock(EmployeeProfileRepositoryInterface::class),
            $absences,
            $this->createMock(AbsenceTypeRepositoryInterface::class),
            $moduleState,
        );

        self::assertSame(
            [],
            $service->eventsBetween(
                new DateTimeImmutable('2026-01-01'),
                new DateTimeImmutable('2026-12-31'),
                [EmployeeCalendarEventType::ABSENCE],
            ),
        );
    }

    public function testInvalidRangeDatesAndTypesAreRejected(): void
    {
        $service = $this->serviceWithNoData();

        foreach (
            [
                static fn () => $service->events('2026-12-31', '2026-01-01'),
                static fn () => $service->events('2026-01-01', 'not-a-date'),
                static fn () => $service->events('2026-01-01', '2026-12-31', 'birthday,unknown'),
                static fn () => $service->events('2026-01-01', '2026-12-31', ','),
            ] as $call
        ) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function serviceWithNoData(): EmployeeCalendarService
    {
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findAll')->willReturn([]);

        return new EmployeeCalendarService(
            $employees,
            $this->createMock(EmployeeDocumentRepositoryInterface::class),
            $this->createMock(EmployeeDocumentKindRepositoryInterface::class),
            $this->createMock(EmploymentContractRepositoryInterface::class),
            $this->createMock(EmployeeProfileRepositoryInterface::class),
        );
    }

    private function employee(): Employee
    {
        $employee = new Employee(
            'Иванов Иван Иванович',
            'Менеджер',
            new DateTimeImmutable('2020-05-15'),
            1000000,
        );
        $employee->changeBirthDate(new DateTimeImmutable('1990-05-20'));
        $employee->changeProbationEndDate(new DateTimeImmutable('2026-02-01'));
        $this->setId($employee, 7);

        return $employee;
    }

    private function setId(object $entity, int $id): void
    {
        (new ReflectionProperty($entity, 'id'))->setValue($entity, $id);
    }
}
