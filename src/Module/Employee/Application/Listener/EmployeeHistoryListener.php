<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Listener;

use App\Module\Employee\Domain\Service\EmployeeHistoryServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use App\Shared\Event\BusinessEvent;
use App\Shared\Module\RequiresModule;
use DateTimeImmutable;

use function is_string;

/**
 * Автоматически пишет историю при изменении должности, оклада или статуса
 * сотрудника (события публикует Payroll\EmployeeService).
 */
#[RequiresModule('employee')]
final readonly class EmployeeHistoryListener
{
    public function __construct(
        private EmployeeHistoryServiceInterface $history,
        private CurrentUserIdHolder $currentUser,
    ) {
    }

    public function __invoke(BusinessEvent $event): void
    {
        $employeeId = $event->getInt('employeeId');
        if ($employeeId === null) {
            return;
        }

        $actorId = $this->currentUser->get();
        $today = new DateTimeImmutable('today');

        if ($event->getName() === 'employee.updated') {
            $oldPosition = $event->getString('oldPosition');
            $newPosition = $event->getString('newPosition');
            if ($oldPosition !== $newPosition && $newPosition !== null) {
                $this->history->record($employeeId, 'position_change', $today, ['position' => $oldPosition], ['position' => $newPosition], null, $actorId);
            }

            $oldSalary = $event->getInt('oldSalary');
            $newSalary = $event->getInt('newSalary');
            if ($oldSalary !== $newSalary && $newSalary !== null) {
                $this->history->record($employeeId, 'salary_change', $today, ['salary' => $oldSalary], ['salary' => $newSalary], null, $actorId);
            }

            $oldStatus = $event->getString('oldStatus');
            $newStatus = $event->getString('newStatus');
            if ($oldStatus !== $newStatus && $newStatus !== null) {
                $this->history->record($employeeId, 'status_change', $today, ['status' => $oldStatus], ['status' => $newStatus], null, $actorId);
            }

            return;
        }

        if ($event->getName() === 'employee.terminated') {
            $oldStatus = $event->getString('oldStatus');
            $terminationDate = $event->getString('terminationDate');
            $to = ['status' => $event->getString('newStatus')];
            if (is_string($terminationDate)) {
                $to['terminationDate'] = $terminationDate;
            }
            $this->history->record($employeeId, 'status_change', $today, ['status' => $oldStatus], $to, null, $actorId);
        }
    }
}
