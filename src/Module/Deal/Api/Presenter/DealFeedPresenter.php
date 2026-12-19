<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Deal\Domain\Entity\DealComment;
use App\Module\DocumentFlow\Api\Presenter\DocumentPresenter;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\Invoice\Api\Presenter\InvoicePresenter;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;

use function array_map;
use function count;
use function is_array;

/**
 * Лента сделки: задачи, документы, счета, комментарии и проводки.
 *
 * @implements PresenterInterface<mixed>
 */
final readonly class DealFeedPresenter implements PresenterInterface
{
    public function __construct(
        private DealCommentPresenter $commentPresenter,
        private DealPostingPresenter $postingPresenter,
        private DocumentPresenter $documentPresenter,
        private InvoicePresenter $invoicePresenter,
        private AccountingEntryRepositoryInterface $entries,
        private TaskTypeRepositoryInterface $taskTypes,
        private TaskStageRepositoryInterface $taskStages,
    ) {}

    public function present(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        /** @var list<Task> $tasks */
        $tasks = is_array($value['tasks'] ?? null) ? $value['tasks'] : [];
        /** @var list<Document> $documents */
        $documents = is_array($value['documents'] ?? null) ? $value['documents'] : [];
        /** @var list<Invoice> $invoices */
        $invoices = is_array($value['invoices'] ?? null) ? $value['invoices'] : [];
        /** @var list<DealComment> $comments */
        $comments = is_array($value['comments'] ?? null) ? $value['comments'] : [];
        /** @var list<AccountingEntry> $postings */
        $postings = is_array($value['postings'] ?? null) ? $value['postings'] : [];

        $entryIds = [];
        foreach ($postings as $posting) {
            $entryIds[] = (int) $posting->getId();
        }
        $linesByEntry = $this->entries->findLinesByEntryIds($entryIds);

        return [
            'tasks' => array_map([$this, 'presentTask'], $tasks),
            'documents' => array_map(
                fn(Document $document): array => ['type' => 'document'] + $this->documentPresenter->present($document),
                $documents,
            ),
            'invoices' => array_map(
                fn(Invoice $invoice): array => ['type' => 'invoice'] + $this->invoicePresenter->present($invoice),
                $invoices,
            ),
            'comments' => array_map(
                fn(DealComment $comment): array => ['type' => 'comment'] + $this->commentPresenter->present($comment),
                $comments,
            ),
            'postings' => array_map(
                fn(AccountingEntry $entry): array => ['type' => 'posting'] + $this->postingPresenter->present([
                    'entry' => $entry,
                    'lines' => $linesByEntry[(int) $entry->getId()] ?? [],
                ]),
                $postings,
            ),
            'counts' => is_array($value['counts'] ?? null) ? $value['counts'] : [
                'tasks' => count($tasks),
                'documents' => count($documents),
                'invoices' => count($invoices),
                'comments' => count($comments),
                'postings' => count($postings),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTask(Task $task): array
    {
        return [
            'type' => 'task',
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'description' => $task->getDescription(),
            'status' => $task->getStatus()->value,
            'stageId' => $task->getStageId(),
            'stage' => $this->presentTaskStage($task->getStageId()),
            'priority' => $task->getPriority()->value,
            'dueDate' => $task->getDueDate()?->format('Y-m-d'),
            'completedAt' => $task->getCompletedAt()?->format(DATE_ATOM),
            'assigneeId' => $task->getAssigneeId(),
            'authorId' => $task->getAuthorId(),
            'entityType' => $task->getEntityType(),
            'entityId' => $task->getEntityId(),
            'taskTypeId' => $task->getTypeId(),
            'taskType' => $this->presentTaskType($task->getTypeId()),
            'createdAt' => $task->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $task->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * @return array{id: int|null, workspaceId: int, name: string, color: string|null, sortOrder: int}|null
     */
    private function presentTaskStage(?int $stageId): ?array
    {
        if ($stageId === null) {
            return null;
        }
        $stage = $this->taskStages->findById($stageId);

        return $stage instanceof TaskStage ? [
            'id' => $stage->getId(),
            'workspaceId' => $stage->getWorkspaceId(),
            'name' => $stage->getName(),
            'color' => $stage->getColor(),
            'sortOrder' => $stage->getSortOrder(),
        ] : null;
    }

    /**
     * @return array{id: int|null, name: string, color: string|null, isActive: bool}|null
     */
    private function presentTaskType(?int $typeId): ?array
    {
        if ($typeId === null) {
            return null;
        }

        $type = $this->taskTypes->findById($typeId);

        return $type instanceof TaskType ? $this->taskTypeData($type) : null;
    }

    /**
     * @return array{id: int|null, name: string, color: string|null, isActive: bool}
     */
    private function taskTypeData(TaskType $type): array
    {
        return [
            'id' => $type->getId(),
            'name' => $type->getName(),
            'color' => $type->getColor(),
            'isActive' => $type->isActive(),
        ];
    }
}
