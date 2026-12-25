<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class NdflEmployeeDataIncompleteException extends \RuntimeException
{
    /**
     * @param list<array{employeeId: int, employeeName: string, missingFields: list<string>}> $employees
     */
    private function __construct(
        string $message,
        private readonly array $employees,
    ) {
        parent::__construct($message);
    }

    /**
     * @param list<array{employeeId: int, employeeName: string, missingFields: list<string>}> $employees
     */
    public static function create(array $employees): self
    {
        return new self('Required employee data for NDFL reporting is incomplete.', $employees);
    }

    /**
     * @return array<string, mixed>
     */
    public function toErrorData(): array
    {
        return [
            'code' => 'ndfl_employee_data_incomplete',
            'employees' => $this->employees,
        ];
    }
}
