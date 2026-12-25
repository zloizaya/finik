<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use App\Module\Employee\Domain\Enum\StaffPositionStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function mb_strlen;
use function preg_match;
use function sprintf;
use function trim;

#[Entity(table: 'staff_positions')]
class StaffPosition
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(64)')]
    private string $code;

    #[Column(type: 'integer', nullable: true)]
    private ?int $departmentId = null;

    #[Column(type: 'integer')]
    private int $salaryMinKopecks = 0;

    #[Column(type: 'integer')]
    private int $salaryMaxKopecks = 0;

    #[Column(type: 'string(8)')]
    private string $rate = '1.00';

    #[Column(type: 'string(16)')]
    private string $status = 'active';

    #[Column(type: 'integer')]
    private int $sortOrder = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        string $code,
        ?int $departmentId = null,
        int $salaryMinKopecks = 0,
        int $salaryMaxKopecks = 0,
        string $rate = '1.00',
        string|StaffPositionStatus $status = StaffPositionStatus::ACTIVE,
        int $sortOrder = 0,
    ) {
        $this->name = self::text($name, 'name', 255);
        $this->code = self::text($code, 'code', 64);
        $this->departmentId = $departmentId;
        $this->salaryMinKopecks = self::assertNonNegative($salaryMinKopecks, 'salaryMinKopecks');
        $this->salaryMaxKopecks = self::assertNonNegative($salaryMaxKopecks, 'salaryMaxKopecks');
        if ($this->salaryMaxKopecks > 0 && $this->salaryMaxKopecks < $this->salaryMinKopecks) {
            throw new InvalidArgumentException('salaryMaxKopecks must be greater than or equal to salaryMinKopecks.');
        }
        $this->rate = self::normalizeRate($rate);
        $this->status = $status instanceof StaffPositionStatus ? $status->value : StaffPositionStatus::from($status)->value;
        if ($sortOrder < 0) {
            throw new InvalidArgumentException('sortOrder must be non-negative.');
        }
        $this->sortOrder = $sortOrder;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getCode(): string { return $this->code; }
    public function getDepartmentId(): ?int { return $this->departmentId; }
    public function getSalaryMinKopecks(): int { return $this->salaryMinKopecks; }
    public function getSalaryMaxKopecks(): int { return $this->salaryMaxKopecks; }
    public function getRate(): string { return $this->rate; }
    public function getStatus(): StaffPositionStatus { return StaffPositionStatus::from($this->status); }
    public function getSortOrder(): int { return $this->sortOrder; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }

    /** @param array<string, mixed> $fields */
    public function update(array $fields): void
    {
        if (array_key_exists('name', $fields)) {
            $this->name = self::text((string) $fields['name'], 'name', 255);
        }
        if (array_key_exists('code', $fields)) {
            $this->code = self::text((string) $fields['code'], 'code', 64);
        }
        if (array_key_exists('departmentId', $fields)) {
            $this->departmentId = $fields['departmentId'] === null || $fields['departmentId'] === '' ? null : (int) $fields['departmentId'];
        }
        if (array_key_exists('salaryMinKopecks', $fields)) {
            $this->salaryMinKopecks = self::assertNonNegative((int) $fields['salaryMinKopecks'], 'salaryMinKopecks');
        }
        if (array_key_exists('salaryMaxKopecks', $fields)) {
            $this->salaryMaxKopecks = self::assertNonNegative((int) $fields['salaryMaxKopecks'], 'salaryMaxKopecks');
        }
        if ($this->salaryMaxKopecks > 0 && $this->salaryMaxKopecks < $this->salaryMinKopecks) {
            throw new InvalidArgumentException('salaryMaxKopecks must be greater than or equal to salaryMinKopecks.');
        }
        if (array_key_exists('rate', $fields)) {
            $this->rate = self::normalizeRate($fields['rate']);
        }
        if (array_key_exists('status', $fields)) {
            $value = $fields['status'];
            $this->status = $value instanceof StaffPositionStatus ? $value->value : StaffPositionStatus::from((string) $value)->value;
        }
        if (array_key_exists('sortOrder', $fields)) {
            $sortOrder = (int) $fields['sortOrder'];
            if ($sortOrder < 0) {
                throw new InvalidArgumentException('sortOrder must be non-negative.');
            }
            $this->sortOrder = $sortOrder;
        }
        $this->updatedAt = new DateTimeImmutable();
    }

    public static function normalizeRate(mixed $rate): string
    {
        if ($rate === null || $rate === '') {
            return '1.00';
        }
        $value = trim((string) $rate);
        if (preg_match('/^\d{1,2}(\.\d{1,2})?$/', $value) !== 1) {
            throw new InvalidArgumentException('rate must be a positive number with up to 2 decimals (0..99.99).');
        }
        $parts = explode('.', $value, 2);
        $whole = (int) $parts[0];
        $fraction = isset($parts[1]) ? str_pad($parts[1], 2, '0') : '00';
        $integer = $whole * 100 + (int) $fraction;
        if ($integer <= 0) {
            throw new InvalidArgumentException('rate must be greater than zero.');
        }

        return sprintf('%d.%02d', intdiv($integer, 100), $integer % 100);
    }

    public static function rateToHundredths(string $rate): int
    {
        $normalized = self::normalizeRate($rate);
        [$whole, $fraction] = explode('.', $normalized, 2);

        return ((int) $whole) * 100 + (int) $fraction;
    }

    public static function formatHundredths(int $value): string
    {
        return sprintf('%d.%02d', intdiv($value, 100), $value % 100);
    }

    private static function text(string $value, string $field, int $max): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return $value;
    }

    private static function assertNonNegative(int $value, string $field): int
    {
        if ($value < 0) {
            throw new InvalidArgumentException($field . ' must be non-negative.');
        }

        return $value;
    }
}
