<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Service\TaskControlServiceInterface;
use DateTimeImmutable;

final readonly class TaskControlService implements TaskControlServiceInterface
{
    public function __construct(private TaskRepositoryInterface $tasks)
    {
    }

    public function overdueReport(?string $asOf = null): array
    {
        $date = $asOf ?? (new DateTimeImmutable('today'))->format('Y-m-d');
        $items = array_filter(
            $this->tasks->findAll(['overdue' => true]),
            static function (Task $task) use ($date): bool {
                $due = $task->getDueDate();
                return $due !== null && $due->format('Y-m-d') < $date;
            },
        );

        return ['items' => array_map(self::present(...), array_values($items)), 'total' => count($items)];
    }

    public function staleTasksReport(int $days = 7): array
    {
        $threshold = new DateTimeImmutable('-' . max(1, $days) . ' days');
        $items = array_filter($this->tasks->findAll(), static function (Task $task) use ($threshold): bool {
            if (in_array($task->getStatus(), [TaskStatus::Done, TaskStatus::Cancelled], true)) return false;
            return ($task->getUpdatedAt() ?? $task->getCreatedAt()) < $threshold;
        });

        return ['items' => array_map(self::present(...), array_values($items)), 'total' => count($items)];
    }

    public function dueSoon(int $days = 3, ?string $asOf = null): array
    {
        $from = $asOf ?? (new DateTimeImmutable('today'))->format('Y-m-d');
        $to = (new DateTimeImmutable($from))->modify('+' . max(1, $days) . ' days')->format('Y-m-d');
        $items = array_filter($this->tasks->findAll(['dueFrom' => $from, 'dueTo' => $to]), static function (Task $task): bool {
            return !in_array($task->getStatus(), [TaskStatus::Done, TaskStatus::Cancelled], true);
        });

        return ['items' => array_map(self::present(...), array_values($items)), 'total' => count($items)];
    }

    /** @return array{id: ?int, title: string, status: string, priority: string, dueDate: ?string, assigneeId: ?int} */
    private static function present(Task $task): array
    {
        return [
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'status' => $task->getStatus()->value,
            'priority' => $task->getPriority()->value,
            'dueDate' => $task->getDueDate()?->format('Y-m-d'),
            'assigneeId' => $task->getAssigneeId(),
        ];
    }
}
