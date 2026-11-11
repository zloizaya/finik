<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Плоская строка экспорта сделок (CSV/XLSX).
 *
 * Сумма передаётся в минорных единицах валюты сделки без конвертации.
 */
final readonly class DealExportRow
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $counterparty,
        public int $amountKopecks,
        public string $currency,
        public string $stage,
        public string $pipeline,
        public string $type,
        public string $status,
        public string $responsible,
        public array $tags,
        public ?DateTimeImmutable $dueDate,
        public DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @return array{
     *     id: int,
     *     title: string,
     *     counterparty: string,
     *     amountKopecks: int,
     *     currency: string,
     *     stage: string,
     *     pipeline: string,
     *     type: string,
     *     status: string,
     *     responsible: string,
     *     tags: list<string>,
     *     dueDate: string|null,
     *     createdAt: string
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'counterparty' => $this->counterparty,
            'amountKopecks' => $this->amountKopecks,
            'currency' => $this->currency,
            'stage' => $this->stage,
            'pipeline' => $this->pipeline,
            'type' => $this->type,
            'status' => $this->status,
            'responsible' => $this->responsible,
            'tags' => $this->tags,
            'dueDate' => $this->dueDate?->format('Y-m-d'),
            'createdAt' => $this->createdAt->format(DATE_ATOM),
        ];
    }
}
