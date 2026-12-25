<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function in_array;
use function trim;

#[Entity(table: 'employee_documents')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class EmployeeDocument
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ARCHIVED = 'archived';

    /** @var list<string> */
    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_ARCHIVED];

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $employeeId;

    #[Column(type: 'integer')]
    private int $kindId;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $series = null;

    #[Column(type: 'string(64)')]
    private string $number;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $issuedAt = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $issuedBy = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $expiresAt = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $fileAttachmentId = null;

    #[Column(type: 'string(16)', default: self::STATUS_ACTIVE)]
    private string $status = self::STATUS_ACTIVE;

    #[Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $employeeId,
        int $kindId,
        string $number,
        ?string $series = null,
        ?DateTimeImmutable $issuedAt = null,
        ?string $issuedBy = null,
        ?DateTimeImmutable $expiresAt = null,
        ?int $fileAttachmentId = null,
        string $status = self::STATUS_ACTIVE,
        ?string $comment = null,
    ) {
        $this->employeeId = $employeeId;
        $this->kindId = $kindId;
        $this->number = self::normalizeNumber($number);
        $this->series = self::normalizeOptional($series);
        $this->issuedAt = $issuedAt;
        $this->issuedBy = self::normalizeOptional($issuedBy);
        $this->expiresAt = $expiresAt;
        $this->fileAttachmentId = $fileAttachmentId;
        $this->status = self::normalizeStatus($status);
        $this->comment = self::normalizeOptional($comment);
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployeeId(): int
    {
        return $this->employeeId;
    }

    public function getKindId(): int
    {
        return $this->kindId;
    }

    public function getSeries(): ?string
    {
        return $this->series;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getIssuedAt(): ?DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getIssuedBy(): ?string
    {
        return $this->issuedBy;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getFileAttachmentId(): ?int
    {
        return $this->fileAttachmentId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param array{
     *   kindId?: int,
     *   number?: string,
     *   series?: ?string,
     *   issuedAt?: ?DateTimeImmutable,
     *   issuedBy?: ?string,
     *   expiresAt?: ?DateTimeImmutable,
     *   fileAttachmentId?: ?int,
     *   status?: string,
     *   comment?: ?string,
     * } $changes
     */
    public function update(array $changes): void
    {
        if (isset($changes['kindId'])) {
            $this->kindId = $changes['kindId'];
        }
        if (isset($changes['number'])) {
            $this->number = self::normalizeNumber($changes['number']);
        }
        if (array_key_exists('series', $changes)) {
            $this->series = self::normalizeOptional($changes['series']);
        }
        if (array_key_exists('issuedAt', $changes)) {
            $this->issuedAt = $changes['issuedAt'];
        }
        if (array_key_exists('issuedBy', $changes)) {
            $this->issuedBy = self::normalizeOptional($changes['issuedBy']);
        }
        if (array_key_exists('expiresAt', $changes)) {
            $this->expiresAt = $changes['expiresAt'];
        }
        if (array_key_exists('fileAttachmentId', $changes)) {
            $this->fileAttachmentId = $changes['fileAttachmentId'];
        }
        if (isset($changes['status'])) {
            $this->status = self::normalizeStatus($changes['status']);
        }
        if (array_key_exists('comment', $changes)) {
            $this->comment = self::normalizeOptional($changes['comment']);
        }
        $this->updatedAt = new DateTimeImmutable();
    }

    public static function normalizeNumber(string $number): string
    {
        $number = trim($number);
        if ($number === '') {
            throw new InvalidArgumentException('number: must not be empty.');
        }

        return $number;
    }

    public static function normalizeStatus(string $status): string
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('status: must be active or archived.');
        }

        return $status;
    }

    private static function normalizeOptional(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
