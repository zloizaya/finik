<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Deal\Domain\Entity\DealComment;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Task\Domain\Entity\Task;

interface DealActivityServiceInterface
{
    /**
     * @return list<Task>
     */
    public function getTasks(int $dealId): array;

    /**
     * @return list<Document>
     */
    public function getDocuments(int $dealId): array;

    /**
     * @return list<Invoice>
     */
    public function getInvoices(int $dealId): array;

    /**
     * @return list<DealComment>
     */
    public function getComments(int $dealId): array;

    /**
     * Комментарии, задачи, документы, счета и проводки сделки одним ответом.
     *
     * @return array{
     *     tasks: list<Task>,
     *     documents: list<Document>,
     *     invoices: list<Invoice>,
     *     comments: list<DealComment>,
     *     postings: list<AccountingEntry>,
     *     counts: array{tasks: int, documents: int, invoices: int, comments: int, postings: int}
     * }
     */
    public function getFeed(int $dealId): array;

    /**
     * Количество открытых задач по сделкам (без N+1).
     *
     * @param list<int> $dealIds
     *
     * @return array<int, int>
     */
    public function getTaskCounts(array $dealIds): array;

    public function addComment(int $dealId, string $content, ?int $authorId = null): DealComment;
}
