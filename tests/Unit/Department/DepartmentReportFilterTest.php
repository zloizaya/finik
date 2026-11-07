<?php

declare(strict_types=1);

namespace App\Tests\Unit\Department;

use App\Module\Report\Domain\Service\ReportServiceInterface;
use Codeception\Test\Unit;
use ReflectionMethod;

final class DepartmentReportFilterTest extends Unit
{
    /**
     * @return list<array{string, int}>
     */
    public static function reportMethods(): array
    {
        return [
            ['incomeStatement', 4],
            ['cashFlow', 4],
            ['balanceSheet', 3],
            ['trialBalance', 5],
            ['receivables', 3],
            ['payables', 3],
            ['agingReport', 4],
            ['payrollReport', 3],
            ['vatReport', 2],
        ];
    }

    /**
     * @dataProvider reportMethods
     */
    public function testDepartmentIdFollowsLegalEntityFilter(string $method, int $legalEntityIndex): void
    {
        $parameters = (new ReflectionMethod(ReportServiceInterface::class, $method))->getParameters();
        $names = array_map(static fn ($parameter): string => $parameter->getName(), $parameters);

        $legalEntityPosition = array_search('legalEntityFilter', $names, true);
        $departmentPosition = array_search('departmentId', $names, true);

        self::assertSame($legalEntityIndex, $legalEntityPosition, $method);
        self::assertSame($legalEntityIndex + 1, $departmentPosition, $method);
        self::assertTrue($parameters[$departmentPosition]->allowsNull(), $method);
    }
}
