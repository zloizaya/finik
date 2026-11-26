<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Entity\DealComment;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Repository\DealCommentRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Application\Service\DealActivityServiceInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;

use function count;

final class DealActivityService implements DealActivityServiceInterface
{
    public function __construct(
        private readonly DealRepositoryInterface $deals,
        private readonly DealCommentRepositoryInterface $comments,
        private readonly TaskRepositoryInterface $tasks,
        private readonly DocumentServiceInterface $documents,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly AuditServiceInterface $auditService,
        private readonly ?AccountingEntryRepositoryInterface $postings = null,
    ) {
    }

    public function getTasks(int $dealId): array
    {
        return $this->tasks->findByEntity('deal', $dealId);
    }

    public function getDocuments(int $dealId): array
    {
        return $this->documents->findBySource('deal', $dealId);
    }

    public function getInvoices(int $dealId): array
    {
        return $this->invoices->findByDealId($dealId);
    }

    public function getComments(int $dealId): array
    {
        return $this->comments->findByDeal($dealId);
    }

    public function getFeed(int $dealId): array
    {
        $this->requireDeal($dealId);

        $tasks = $this->getTasks($dealId);
        $documents = $this->getDocuments($dealId);
        $invoices = $this->getInvoices($dealId);
        $comments = $this->getComments($dealId);
        $postings = $this->postings?->findByDeal($dealId) ?? [];

        return [
            'tasks' => $tasks,
            'documents' => $documents,
            'invoices' => $invoices,
            'comments' => $comments,
            'postings' => $postings,
            'counts' => [
                'tasks' => count($tasks),
                'documents' => count($documents),
                'invoices' => count($invoices),
                'comments' => count($comments),
                'postings' => count($postings),
            ],
        ];
    }

    public function getTaskCounts(array $dealIds): array
    {
        if ($dealIds === []) {
            return [];
        }

        return $this->tasks->countOpenByEntity('deal', $dealIds);
    }

    public function addComment(int $dealId, string $content, ?int $authorId = null): DealComment
    {
        $this->requireDeal($dealId);

        $comment = new DealComment($dealId, $content, $authorId);
        $this->comments->save($comment);

        $this->auditService->log(
            'deal_comment',
            (string) $comment->getId(),
            AuditAction::Create,
            $authorId,
            ['dealId' => $dealId],
        );

        return $comment;
    }

    private function requireDeal(int $dealId): void
    {
        if ($this->deals->findById($dealId) === null) {
            throw DealNotFoundException::forId($dealId);
        }
    }
}
