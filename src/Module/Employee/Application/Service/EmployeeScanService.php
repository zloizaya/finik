<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Employee\Domain\Enum\EmployeeCalendarEventType;
use App\Module\Employee\Domain\Service\EmployeeCalendarServiceInterface;
use App\Module\Employee\Domain\Service\EmployeeScanServiceInterface;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function sprintf;

/**
 * Периодический скан кадровых событий: дней рождения, испытательного срока,
 * окончания договоров и истекающих документов. Уведомления создаются только
 * по совпавшим правилам; повторный скан подавляется dedupe-ключом.
 */
final readonly class EmployeeScanService implements EmployeeScanServiceInterface
{
    public function __construct(
        private EmployeeCalendarServiceInterface $calendar,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function scan(DateTimeImmutable $asOf, int $days = 30): int
    {
        if ($days < 1 || $days > 365) {
            throw new InvalidArgumentException('days: must be between 1 and 365.');
        }

        $from = $asOf->setTime(0, 0, 0);
        $to = $from->modify('+' . $days . ' days');

        $events = $this->calendar->eventsBetween($from, $to, [
            EmployeeCalendarEventType::BIRTHDAY,
            EmployeeCalendarEventType::PROBATION_END,
            EmployeeCalendarEventType::CONTRACT_END,
            EmployeeCalendarEventType::DOCUMENT_EXPIRING,
        ]);

        $dispatched = 0;
        foreach ($events as $event) {
            $notificationEvent = self::notificationEvent($event['type']);
            if ($notificationEvent === null) {
                continue;
            }

            $context = [
                'employeeId' => $event['employeeId'],
                'employeeName' => $event['employeeName'],
                'date' => $event['date'],
                'title' => $event['title'],
            ];
            foreach ($event['meta'] as $key => $value) {
                if (!array_key_exists($key, $context)) {
                    $context[$key] = $value;
                }
            }

            $this->eventDispatcher->dispatch(new BusinessEvent(
                $notificationEvent->value,
                $context,
                sprintf(
                    'employee:%d:%s:%s',
                    $event['employeeId'],
                    $event['type'],
                    $event['date'],
                ),
            ));
            $dispatched++;
        }

        return $dispatched;
    }

    private static function notificationEvent(string $calendarType): ?NotificationEvent
    {
        return match ($calendarType) {
            EmployeeCalendarEventType::BIRTHDAY->value => NotificationEvent::EMPLOYEE_BIRTHDAY,
            EmployeeCalendarEventType::PROBATION_END->value => NotificationEvent::EMPLOYEE_PROBATION_ENDING,
            EmployeeCalendarEventType::CONTRACT_END->value => NotificationEvent::EMPLOYEE_CONTRACT_EXPIRING,
            EmployeeCalendarEventType::DOCUMENT_EXPIRING->value => NotificationEvent::EMPLOYEE_DOCUMENT_EXPIRING,
            default => null,
        };
    }
}
