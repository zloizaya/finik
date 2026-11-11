<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Application\Service\DealExportService;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Export\Application\Service\ExportService;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionProperty;

use function file_put_contents;
use function str_starts_with;
use function substr;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class DealExportServiceTest extends Unit
{
    public function testCsvExportHasBomHeaderAndStableColumns(): void
    {
        $service = $this->service('=SUM(A1)');

        $csv = $service->export('csv');

        $this->assertTrue(str_starts_with($csv, "\xEF\xBB\xBF"));
        $lines = explode("\n", substr($csv, 3));
        $this->assertSame(
            'id;title;counterparty;amountKopecks;currency;stage;pipeline;type;status;responsible;tags;dueDate;createdAt',
            $lines[0],
        );
        $this->assertStringContainsString("'=SUM(A1)", $lines[1]);
        $this->assertStringContainsString('150000', $lines[1]);
        $this->assertStringContainsString('VIP,Важный', $lines[1]);
        $this->assertStringContainsString('2026-12-31', $lines[1]);
    }

    public function testXlsxExportWritesStringsAsTextAndKeepsAmountNumeric(): void
    {
        $service = $this->service('=1+1');

        $contents = $service->export('xlsx');
        $path = tempnam(sys_get_temp_dir(), 'deals_test_');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);

        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
        } finally {
            unlink($path);
        }

        $this->assertSame('id', $sheet->getCell('A1')->getValue());
        $this->assertSame('=1+1', $sheet->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
        $this->assertSame(150000, $sheet->getCell('D2')->getValue());
        $this->assertSame('RUB', $sheet->getCell('E2')->getValue());
    }

    public function testUnknownFormatIsRejected(): void
    {
        $this->expectException(DealValidationException::class);

        $this->service('Сделка')->export('pdf');
    }

    public function testFilenameAndMimeTypeFollowFormat(): void
    {
        $service = $this->service('Сделка');

        $this->assertStringEndsWith('.csv', $service->filename('csv'));
        $this->assertStringEndsWith('.xlsx', $service->filename('xlsx'));
        $this->assertSame('text/csv; charset=utf-8', $service->mimeType('csv'));
        $this->assertStringContainsString('spreadsheetml', $service->mimeType('xlsx'));
    }

    private function service(string $title): DealExportService
    {
        $pipeline = new DealPipeline('Продажи', true, 0);
        $this->setId($pipeline, 1);

        $stage = new DealStage(1, 'Новая', 0);
        $this->setId($stage, 2);

        $type = new DealType('Новый клиент');
        $this->setId($type, 3);

        $tag = new DealTag('VIP');
        $this->setId($tag, 4);

        $secondTag = new DealTag('Важный');
        $this->setId($secondTag, 5);

        $deal = new Deal(
            title: $title,
            pipelineId: 1,
            stageId: 2,
            amount: 150000,
            currency: 'RUB',
            typeId: 3,
            counterpartyId: 5,
            responsibleId: 6,
            dueDate: new DateTimeImmutable('2026-12-31'),
            status: DealStatus::Open,
        );
        $this->setId($deal, 7);
        $this->setProperty($deal, 'createdAt', new DateTimeImmutable('2026-11-01 10:30:00'));

        $counterparty = new Counterparty(name: 'ООО Ромашка');
        $this->setId($counterparty, 5);

        $user = new User('manager@example.com', 'hash');
        $this->setId($user, 6);
        $user->changeProfile('Иван', 'Петров', null, null);

        $deals = $this->createMock(DealRepositoryInterface::class);
        $deals->method('findAll')->willReturn([$deal]);

        $pipelines = $this->createMock(DealPipelineRepositoryInterface::class);
        $pipelines->method('findAll')->willReturn([$pipeline]);

        $stages = $this->createMock(DealStageRepositoryInterface::class);
        $stages->method('findAll')->willReturn([$stage]);

        $types = $this->createMock(DealTypeRepositoryInterface::class);
        $types->method('findAll')->willReturn([$type]);

        $tags = $this->createMock(DealTagRepositoryInterface::class);
        $tags->method('findTagsByDeal')->willReturn([$tag, $secondTag]);
        $tags->method('findAll')->willReturn([$tag, $secondTag]);

        $counterparties = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterparties->method('findById')->willReturn($counterparty);

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->willReturn($user);

        $exportService = new ExportService(
            $this->createMock(TransactionRepositoryInterface::class),
            $this->createMock(SettingsServiceInterface::class),
            $this->createMock(CounterpartyRepositoryInterface::class),
        );

        return new DealExportService(
            $deals,
            $pipelines,
            $stages,
            $types,
            $tags,
            $counterparties,
            $users,
            $exportService,
        );
    }

    private function setId(object $entity, int $id): void
    {
        $this->setProperty($entity, 'id', $id);
    }

    private function setProperty(object $entity, string $property, mixed $value): void
    {
        $reflection = new ReflectionProperty($entity, $property);
        $reflection->setValue($entity, $value);
    }
}
