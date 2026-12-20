<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Enum\ProductionCalendarSource;
use App\Module\Payroll\Infrastructure\Calendar\IsDayOffSource;
use App\Module\Payroll\Infrastructure\Calendar\ProductionCalendarForecastGenerator;
use App\Module\Payroll\Infrastructure\Calendar\ProductionCalendarRuSource;
use App\Module\Payroll\Infrastructure\Calendar\ProductionCalendarTokenProvider;
use App\Module\Payroll\Infrastructure\Calendar\XmlCalendarRuSource;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use Codeception\Test\Unit;
use HttpSoft\Message\RequestFactory;
use HttpSoft\Message\Response;
use HttpSoft\Message\Stream;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class ProductionCalendarAdaptersTest extends Unit
{
    public function testXmlCalendarFixtureParsesHolidaysTransfersAndShortenedDays(): void
    {
        $source = new XmlCalendarRuSource($this->clientWithFile('xmlcalendar-2025.xml'), new RequestFactory());
        self::assertSame('xmlcalendar.ru', $source->getName());

        $days = $this->indexDays($source->fetch(2025));
        self::assertCount(365, $days);
        self::assertSame('holiday', $days['2025-01-01']['dayType']);
        self::assertSame('Новогодние каникулы', $days['2025-01-01']['note']);
        self::assertSame(0.0, $days['2025-01-01']['hours']);
        self::assertSame('working', $days['2025-01-09']['dayType']);
        self::assertSame(8.0, $days['2025-01-09']['hours']);
        self::assertSame('shortened', $days['2025-03-07']['dayType']);
        self::assertSame(7.0, $days['2025-03-07']['hours']);
        self::assertSame('weekend', $days['2025-05-02']['dayType']);
        self::assertSame('holiday', $days['2025-05-09']['dayType']);
        self::assertSame('weekend', $days['2025-11-03']['dayType']);
        self::assertSame('shortened', $days['2025-11-01']['dayType']);
        self::assertSame('weekend', $days['2025-12-31']['dayType']);
    }

    public function testIsDayOffFixtureParsesFullYear(): void
    {
        $source = new IsDayOffSource($this->clientWithFile('isdayoff-2025.txt'), new RequestFactory());
        self::assertSame('isdayoff.ru', $source->getName());

        $days = $this->indexDays($source->fetch(2025));
        self::assertCount(365, $days);
        self::assertSame('holiday', $days['2025-01-01']['dayType']);
        self::assertSame('working', $days['2025-01-09']['dayType']);
        self::assertSame('shortened', $days['2025-03-07']['dayType']);
        self::assertSame(7.0, $days['2025-03-07']['hours']);
        self::assertSame('shortened', $days['2025-04-30']['dayType']);
        self::assertSame('weekend', $days['2025-01-11']['dayType']);
    }

    public function testProductionCalendarRuFixtureParsesTypesAndHours(): void
    {
        $settings = $this->createMock(SettingRepositoryInterface::class);
        $settings->method('findByKey')->willReturn(new Setting(ProductionCalendarTokenProvider::SETTING_KEY, 'test-token'));
        $source = new ProductionCalendarRuSource(
            $this->clientWithFile('production-calendar-2026.json'),
            new RequestFactory(),
            new ProductionCalendarTokenProvider($settings),
        );
        self::assertSame('production-calendar.ru', $source->getName());
        self::assertTrue($source->isAvailable());

        $days = $this->indexDays($source->fetch(2026));
        self::assertCount(365, $days);
        self::assertSame('holiday', $days['2026-01-01']['dayType']);
        self::assertSame('holiday', $days['2026-02-23']['dayType']);
        self::assertSame('working', $days['2026-01-12']['dayType']);
        self::assertSame(8.0, $days['2026-01-12']['hours']);
        self::assertSame('weekend', $days['2026-01-10']['dayType']);
        self::assertSame('shortened', $days['2026-04-30']['dayType']);
        self::assertSame(7.0, $days['2026-04-30']['hours']);
    }

    public function testProductionCalendarRuSkipsWithoutToken(): void
    {
        $settings = $this->createMock(SettingRepositoryInterface::class);
        $settings->method('findByKey')->willReturn(null);
        $source = new ProductionCalendarRuSource(
            $this->clientWithFile('production-calendar-2026.json'),
            new RequestFactory(),
            new ProductionCalendarTokenProvider($settings),
        );

        self::assertFalse($source->isAvailable());
    }

    public function testForecastGeneratorUsesLaborCodeRulesWithoutTransfers(): void
    {
        $days = $this->indexDays((new ProductionCalendarForecastGenerator())->generate(2027));
        self::assertCount(365, $days);
        self::assertSame('holiday', $days['2027-01-01']['dayType']);
        self::assertSame('holiday', $days['2027-01-08']['dayType']);
        self::assertSame('weekend', $days['2027-01-09']['dayType']);
        self::assertSame('working', $days['2027-01-11']['dayType']);
        self::assertSame(8.0, $days['2027-01-11']['hours']);
        self::assertSame('holiday', $days['2027-02-23']['dayType']);
        self::assertSame('working', $days['2027-02-24']['dayType']);
        self::assertSame('holiday', $days['2027-03-08']['dayType']);
        self::assertSame('holiday', $days['2027-05-01']['dayType']);
        self::assertSame('holiday', $days['2027-05-09']['dayType']);
        self::assertSame('holiday', $days['2027-06-12']['dayType']);
        self::assertSame('holiday', $days['2027-11-04']['dayType']);
        self::assertSame('holiday', $days['2027-01-02']['dayType']);
        self::assertSame('weekend', $days['2027-01-09']['dayType']);
    }

    public function testEntitiesKeepSourceDefaultsAndEnumValues(): void
    {
        self::assertSame(
            ['base', 'manual', 'external', 'forecast'],
            ProductionCalendarSource::values(),
        );
    }

    private function clientWithFile(string $file): ClientInterface
    {
        $body = file_get_contents(__DIR__ . '/Fixtures/' . $file);
        self::assertIsString($body);

        return new class ($body) implements ClientInterface {
            public function __construct(private readonly string $body)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $stream = new Stream();
                $stream->write($this->body);
                $stream->rewind();

                return new Response(200, ['Content-Type' => 'application/octet-stream'], $stream);
            }
        };
    }

    /**
     * @param list<array{date: \DateTimeImmutable, dayType: string, hours: float, note: string|null}> $days
     * @return array<string, array{date: \DateTimeImmutable, dayType: string, hours: float, note: string|null}>
     */
    private function indexDays(array $days): array
    {
        $result = [];
        foreach ($days as $day) {
            $result[$day['date']->format('Y-m-d')] = $day;
        }

        return $result;
    }
}
