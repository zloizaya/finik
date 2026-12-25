<?php

declare(strict_types=1);

namespace App\Tests\Unit\Employee;

use App\Module\Employee\Application\Service\EmployeeScanService;
use App\Module\Employee\Domain\Enum\EmployeeCalendarEventType;
use App\Module\Employee\Domain\Service\EmployeeCalendarServiceInterface;
use App\Shared\Event\BusinessEvent;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_map;

final class EmployeeScanServiceTest extends Unit
{
    public function testScanDispatchesFourEmployeeNotificationEventsWithDedupeSuffix(): void
    {
        $events = [
            $this->event('2026-01-15', 'document_expiring', 'Истекает документ «Паспорт»'),
            $this->event('2026-02-01', 'probation_end', 'Конец испытательного срока'),
            $this->event('2026-03-01', 'contract_end', 'Истекает договор №ТД-1'),
            $this->event('2026-05-20', 'birthday', 'День рождения: Иванов', ['age' => 36]),
            // Не входит в рассылку уведомлений, даже если календарь вернул лишнее.
            $this->event('2026-04-01', 'absence', 'Отсутствие: Отпуск'),
        ];

        $calendar = $this->createMock(EmployeeCalendarServiceInterface::class);
        $calendar->expects($this->once())
            ->method('eventsBetween')
            ->with(
                new DateTimeImmutable('2026-01-10'),
                new DateTimeImmutable('2026-02-09'),
                [
                    EmployeeCalendarEventType::BIRTHDAY,
                    EmployeeCalendarEventType::PROBATION_END,
                    EmployeeCalendarEventType::CONTRACT_END,
                    EmployeeCalendarEventType::DOCUMENT_EXPIRING,
                ],
            )
            ->willReturn($events);

        $dispatched = [];
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')
            ->willReturnCallback(static function (object $event) use (&$dispatched): object {
                $dispatched[] = $event;

                return $event;
            });

        $service = new EmployeeScanService($calendar, $dispatcher);
        $count = $service->scan(new DateTimeImmutable('2026-01-10 15:30:00'), 30);

        self::assertSame(4, $count);
        self::assertCount(4, $dispatched);
        self::assertSame(
            [
                'employee.document_expiring',
                'employee.probation_ending',
                'employee.contract_expiring',
                'employee.birthday',
            ],
            array_map(static fn (BusinessEvent $event): string => $event->getName(), $dispatched),
        );

        /** @var BusinessEvent $birthday */
        $birthday = $dispatched[3];
        self::assertSame(
            [
                'employeeId' => 7,
                'employeeName' => 'Иванов Иван Иванович',
                'date' => '2026-05-20',
                'title' => 'День рождения: Иванов',
                'age' => 36,
            ],
            $birthday->getContext(),
        );
        self::assertSame('employee:7:birthday:2026-05-20', $birthday->getDedupeSuffix());
        self::assertSame('employee:7:document_expiring:2026-01-15', $dispatched[0]->getDedupeSuffix());
    }

    public function testScanRejectsInvalidHorizon(): void
    {
        $service = new EmployeeScanService(
            $this->createMock(EmployeeCalendarServiceInterface::class),
            $this->createMock(EventDispatcherInterface::class),
        );

        $this->expectException(InvalidArgumentException::class);
        $service->scan(new DateTimeImmutable('2026-01-10'), 0);
    }

    /**
     * @param array<string, scalar|null> $meta
     * @return array{date: string, type: string, employeeId: int, employeeName: string, title: string, meta: array<string, scalar|null>}
     */
    private function event(string $date, string $type, string $title, array $meta = []): array
    {
        return [
            'date' => $date,
            'type' => $type,
            'employeeId' => 7,
            'employeeName' => 'Иванов Иван Иванович',
            'title' => $title,
            'meta' => $meta,
        ];
    }
}
