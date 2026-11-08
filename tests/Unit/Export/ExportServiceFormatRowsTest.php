<?php

declare(strict_types=1);

namespace App\Tests\Unit\Export;

use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Export\Application\Service\ExportService;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use Codeception\Test\Unit;

final class ExportServiceFormatRowsTest extends Unit
{
    public function testFormatsArbitraryRowsAsCsv(): void
    {
        $service = $this->service();

        $csv = $service->formatRows(
            [['id' => 1, 'number' => 'UPD;1', 'amount' => 150000, 'empty' => null]],
            ['id', 'number', 'amount', 'empty'],
            'csv',
        );

        $this->assertSame("id;number;amount;empty\n1;\"UPD;1\";150000;", $csv);
    }

    public function testFormatsArbitraryRowsAsJson(): void
    {
        $service = $this->service();

        $json = $service->formatRows([['id' => 1, 'number' => 'UPD-1']], ['id', 'number'], 'json');

        $this->assertJson($json);
        $this->assertSame([['id' => 1, 'number' => 'UPD-1']], json_decode($json, true));
    }

    private function service(): ExportService
    {
        return new ExportService(
            $this->createMock(TransactionRepositoryInterface::class),
            $this->createMock(SettingsServiceInterface::class),
            $this->createMock(CounterpartyRepositoryInterface::class),
        );
    }
}
