<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\Helper\ProductionCalendarSourceStub;
use Codeception\Util\HttpCode;

use function array_filter;
use function array_values;
use function date;
use function is_array;
use function json_decode;

final class ProductionCalendarImportCest
{
    private ProductionCalendarSourceStub $stub;

    public function _before(ApiTester $I): void
    {
        $this->stub = new ProductionCalendarSourceStub();
        $this->stub->clear();
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        $this->stub->clear();
    }

    public function previewCachesAndSyncUpsertsIdempotently(ApiTester $I): void
    {
        $year = (int) date('Y') - 2;
        $expectedDays = (new \DateTimeImmutable($year . '-01-01'))->format('L') === '1' ? 366 : 365;

        $I->sendGET('/payroll/calendars/' . $year . '/source-preview?force=0');
        $I->seeResponseCodeIs(HttpCode::OK);
        $preview = $this->responseData($I);
        $I->assertSame('xmlcalendar.ru', $preview['source'] ?? null);
        $I->assertFalse($preview['fromCache'] ?? true);
        $I->assertFalse($preview['forecast'] ?? true);
        $I->assertSame($expectedDays, $preview['totalDays'] ?? null);
        $I->assertSame(0, $preview['conflictsCount'] ?? null);
        $I->assertSame([], $preview['conflictingDates'] ?? null);
        $I->assertNotEmpty($preview['fetchedAt'] ?? null);

        $I->sendGET('/payroll/calendars/' . $year . '/source-preview?force=0');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['fromCache' => true, 'source' => 'xmlcalendar.ru']]);

        $I->sendGET('/payroll/calendars/' . $year . '/source-preview?force=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['fromCache' => false, 'source' => 'xmlcalendar.ru']]);

        $I->sendPOST('/payroll/calendars/' . $year . '/sync', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $synced = $this->responseData($I);
        $I->assertSame('xmlcalendar.ru', $synced['source'] ?? null);
        $I->assertSame($expectedDays, $synced['totalDays'] ?? null);
        $I->assertGreaterThan(0, $synced['updated'] ?? 0);
        $I->assertSame(0, $synced['skippedOverrides'] ?? null);
        $day = $this->findDay($I, $year . '-01-01');
        $I->assertSame('holiday', $day['dayType'] ?? null);
        $I->assertSame('external', $day['source'] ?? null);
        $I->assertFalse($day['isOverride'] ?? true);

        $I->sendPOST('/payroll/calendars/' . $year . '/sync', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['updated' => 0, 'totalDays' => $expectedDays, 'source' => 'xmlcalendar.ru']]);
        $this->assertNoDuplicateDates($I, $year, $expectedDays);

        $I->sendGET('/payroll/calendars/' . $year);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'source' => 'xmlcalendar.ru',
            'forecast' => false,
            'overridesCount' => 0,
            'totalDays' => $expectedDays,
        ]]);
    }

    public function unavailableSourcesReturn503AndManualEditsStillWork(ApiTester $I): void
    {
        $year = 2022;
        $this->stub->configure(['fail' => true, 'source' => 'xmlcalendar.ru']);

        $I->sendGET('/payroll/calendars/' . $year . '/source-preview');
        $I->seeResponseCodeIs(HttpCode::SERVICE_UNAVAILABLE);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'calendar_source_unavailable', 'year' => $year]]);

        $I->sendPOST('/payroll/calendars/' . $year . '/sync', []);
        $I->seeResponseCodeIs(HttpCode::SERVICE_UNAVAILABLE);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'calendar_source_unavailable', 'year' => $year]]);

        $I->sendPUT('/payroll/calendars/' . $year, [
            'days' => [
                ['date' => $year . '-01-01', 'dayType' => 'weekend', 'hours' => 0, 'note' => 'Ручной выходной'],
                ['date' => $year . '-01-04', 'dayType' => 'working', 'hours' => 8],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['totalDays' => 2, 'overridesCount' => 2]]);
        $day = $this->findDay($I, $year . '-01-01');
        $I->assertSame('manual', $day['source'] ?? null);
        $I->assertTrue($day['isOverride'] ?? false);

        $this->stub->clear();
        $I->sendGET('/payroll/calendars/' . $year . '/source-preview');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['source' => 'xmlcalendar.ru', 'forecast' => false]]);
    }

    public function previewReportsManualConflictsAndSyncKeepsOrOverwritesOverrides(ApiTester $I): void
    {
        $year = 2021;

        $I->sendPOST('/payroll/calendars/' . $year . '/bulk', [
            'dates' => [$year . '-01-01'],
            'action' => 'make_working',
            'note' => 'Ручная правка',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/payroll/calendars/' . $year . '/source-preview');
        $I->seeResponseCodeIs(HttpCode::OK);
        $preview = $this->responseData($I);
        $I->assertSame(1, $preview['conflictsCount'] ?? null);
        $I->assertSame([$year . '-01-01'], $preview['conflictingDates'] ?? null);

        $I->sendPOST('/payroll/calendars/' . $year . '/sync', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $synced = $this->responseData($I);
        $I->assertSame(1, $synced['skippedOverrides'] ?? null);
        $I->assertSame(364, $synced['updated'] ?? null);
        $I->assertSame(365, $synced['totalDays'] ?? null);
        $I->assertSame(1, $synced['overridesCount'] ?? null);
        $day = $this->findDay($I, $year . '-01-01');
        $I->assertSame('working', $day['dayType'] ?? null);
        $I->assertSame('Ручная правка', $day['note'] ?? null);
        $I->assertTrue($day['isOverride'] ?? false);
        $I->assertSame('manual', $day['source'] ?? null);

        $I->sendPOST('/payroll/calendars/' . $year . '/sync', ['overwriteOverrides' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $overwritten = $this->responseData($I);
        $I->assertSame(0, $overwritten['skippedOverrides'] ?? null);
        $I->assertSame(0, $overwritten['overridesCount'] ?? null);
        $I->assertSame(365, $overwritten['totalDays'] ?? null);
        $day = $this->findDay($I, $year . '-01-01');
        $I->assertSame('holiday', $day['dayType'] ?? null);
        $I->assertSame('external', $day['source'] ?? null);
        $I->assertFalse($day['isOverride'] ?? true);
    }

    public function futureYearWithoutSourceGeneratesForecastWithWarning(ApiTester $I): void
    {
        $year = (int) date('Y') + 2;
        $this->stub->configure(['fail' => true, 'source' => 'xmlcalendar.ru']);

        $I->sendGET('/payroll/calendars/' . $year . '/source-preview');
        $I->seeResponseCodeIs(HttpCode::OK);
        $preview = $this->responseData($I);
        $I->assertSame('forecast', $preview['source'] ?? null);
        $I->assertTrue($preview['forecast'] ?? false);
        $I->assertNotEmpty($preview['warnings'] ?? []);
        $I->assertStringContainsString((string) $year, (string) (($preview['warnings'] ?? [''])[0] ?? ''));

        $I->sendPOST('/payroll/calendars/' . $year . '/sync', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $synced = $this->responseData($I);
        $I->assertSame('forecast', $synced['source'] ?? null);
        $I->assertTrue($synced['forecast'] ?? false);
        $I->assertGreaterThan(0, $synced['updated'] ?? 0);
        $day = $this->findDay($I, $year . '-01-01');
        $I->assertSame('holiday', $day['dayType'] ?? null);
        $I->assertSame('forecast', $day['source'] ?? null);

        $I->sendGET('/payroll/calendars/' . $year);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['source' => 'forecast', 'forecast' => true]]);
    }

    public function validationAndRbacManagerCalendarOnly(ApiTester $I): void
    {
        $year = 2020;
        $I->sendGET('/payroll/calendars/1899/source-preview');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/calendars/' . $year . '/source-preview?force=maybe');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/calendars/' . $year . '/sync', ['force' => 'maybe']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/calendars/' . $year . '/sync', ['overwriteOverrides' => 'nope']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // accountant: read only
        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/payroll/calendars/' . $year);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/calendars/' . $year . '/source-preview');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/calendars/' . $year . '/sync', []);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPUT('/payroll/calendars/' . $year, ['days' => []]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/calendars/' . $year . '/bulk', ['dates' => [$year . '-01-01'], 'action' => 'make_working']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/calendars/' . $year . '/reset');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/payroll');
        $I->seeResponseCodeIs(HttpCode::OK);

        // manager: only calendar routes of payroll module
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/payroll/calendars/' . $year);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/calendars/' . $year . '/source-preview');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/calendars/' . $year . '/sync', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPUT('/payroll/calendars/' . $year, [
            'days' => [['date' => $year . '-01-01', 'dayType' => 'weekend', 'hours' => 0]],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/calendars/' . $year . '/bulk', [
            'dates' => [$year . '-01-01'],
            'action' => 'make_working',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/calendars/' . $year . '/reset', ['dates' => [$year . '-01-01']]);
        // Базы за 2020 может не быть — маршрут доступен (не 403).
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/calendars/' . $year . '/sync', ['force' => 'maybe']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/payroll');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/payroll/policies');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/payroll/profiles/1');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/payroll/adjustments');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function swaggerDocumentsCalendarSourceEndpoints(ApiTester $I): void
    {
        $I->sendGET('/swagger/json-url');
        $I->seeResponseCodeIs(HttpCode::OK);
        $spec = json_decode($I->grabResponse(), true);
        $I->assertIsArray($spec);
        $preview = $spec['paths']['/payroll/calendars/{year}/source-preview']['get'] ?? null;
        $sync = $spec['paths']['/payroll/calendars/{year}/sync']['post'] ?? null;
        $I->assertIsArray($preview);
        $I->assertIsArray($sync);
        $I->assertArrayHasKey('503', $preview['responses'] ?? []);
        $I->assertArrayHasKey('503', $sync['responses'] ?? []);
        $I->assertArrayHasKey('403', $preview['responses'] ?? []);
        $I->assertArrayHasKey('422', $sync['responses'] ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    private function responseData(ApiTester $I): array
    {
        $decoded = json_decode($I->grabResponse(), true);
        if (!is_array($decoded)) {
            return [];
        }
        $data = $decoded['data'] ?? null;
        if (!is_array($data)) {
            return [];
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function findDay(ApiTester $I, string $date): array
    {
        $data = $this->responseData($I);
        $days = $data['days'] ?? [];
        if (!is_array($days)) {
            return [];
        }
        foreach ($days as $day) {
            if (is_array($day) && ($day['date'] ?? null) === $date) {
                return $day;
            }
        }

        return [];
    }

    private function assertNoDuplicateDates(ApiTester $I, int $year, int $expected): void
    {
        $data = $this->responseData($I);
        $days = $data['days'] ?? [];
        $I->assertIsArray($days);
        $dates = [];
        foreach ($days as $day) {
            if (is_array($day) && is_string($day['date'] ?? null)) {
                $dates[] = $day['date'];
            }
        }
        $I->assertCount($expected, $dates);
        $I->assertCount($expected, array_values(array_unique($dates)));
        $I->assertSame($expected, $data['totalDays'] ?? null);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }
}
