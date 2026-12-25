<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Employee\Domain\Entity\EmployeeHistory;
use App\Module\Employee\Domain\Repository\EmployeeHistoryRepositoryInterface;
use App\Module\Employee\Domain\Service\EmployeeHistoryServiceInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_map;
use function strlen;
use function trim;

final readonly class EmployeeHistoryService implements EmployeeHistoryServiceInterface
{
    public function __construct(
        private EmployeeHistoryRepositoryInterface $historyRepository,
        private EmployeeRepositoryInterface $employeeRepository,
        private UserRepositoryInterface $userRepository,
    ) {
    }

    public function record(
        int $employeeId,
        string $eventType,
        DateTimeImmutable $eventDate,
        ?array $from = null,
        ?array $to = null,
        ?int $orderId = null,
        ?int $authorUserId = null,
    ): void {
        if ($this->employeeRepository->findById($employeeId) === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }

        $eventType = trim($eventType);
        if ($eventType === '' || strlen($eventType) > 64) {
            throw new InvalidArgumentException('Тип события истории обязателен (до 64 символов).');
        }

        $history = new EmployeeHistory(
            $employeeId,
            $eventType,
            $eventDate,
            $from,
            $to,
            $orderId,
            $authorUserId,
        );
        $this->historyRepository->save($history);
    }

    public function findForEmployee(int $employeeId): array
    {
        if ($this->employeeRepository->findById($employeeId) === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }

        $items = $this->historyRepository->findForEmployee($employeeId);

        return array_map(function (EmployeeHistory $item): array {
            $authorId = $item->getAuthorUserId();
            $author = $authorId === null ? null : $this->userRepository->findById($authorId);

            return [
                'id' => $item->getId(),
                'employeeId' => $item->getEmployeeId(),
                'eventType' => $item->getEventType(),
                'eventDate' => $item->getEventDate()->format('Y-m-d'),
                'fromValue' => $item->getFromValue(),
                'toValue' => $item->getToValue(),
                'orderId' => $item->getOrderId(),
                'authorUserId' => $authorId,
                'authorName' => $author?->getEmail(),
                'createdAt' => $item->getCreatedAt()->format(DATE_ATOM),
            ];
        }, $items);
    }
}
