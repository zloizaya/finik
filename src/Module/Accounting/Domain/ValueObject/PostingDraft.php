<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\ValueObject;

use App\Module\Accounting\Domain\Enum\AccountingEventType;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Черновик проводки: заголовок + строки.
 *
 * Баланс (сумма дебета = сумма кредита) проверяет PostingService, однако
 * VO умеет посчитать итоги, чтобы сервис не дублировал арифметику.
 */
final readonly class PostingDraft
{
    /**
     * @param list<PostingLine> $lines
     */
    public function __construct(
        public DateTimeImmutable $entryDate,
        public string $description,
        public array $lines,
        public AccountingEventType $eventType = AccountingEventType::Manual,
        public ?string $sourceEntityType = null,
        public ?int $sourceEntityId = null,
        public ?int $dealId = null,
        public ?int $createdBy = null,
    ) {
        if (trim($description) === '') {
            throw new InvalidArgumentException('Posting draft description must not be empty.');
        }
        if ($lines === []) {
            throw new InvalidArgumentException('Posting draft must contain at least one line.');
        }
        if (($sourceEntityType === null) !== ($sourceEntityId === null)) {
            throw new InvalidArgumentException(
                'Posting draft source entity type and id must be set together.',
            );
        }
    }

    public function totalDebit(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            $total += $line->debit;
        }

        return $total;
    }

    public function totalCredit(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            $total += $line->credit;
        }

        return $total;
    }

    public function isBalanced(): bool
    {
        return $this->totalDebit() === $this->totalCredit();
    }
}
