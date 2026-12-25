<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

use function is_array;
use function json_decode;
use function sprintf;

final class ProductionCalendarCest
{
    private const YEAR = 2027;

    /**
     * Возвращает календарь года к состоянию «все дни рабочие» — на это
     * опираются остальные API-тесты ФОТ.
     */
    public function _after(ApiTester $I): void
    {
        $days = [];
        $cursor = new \DateTimeImmutable(sprintf('%04d-01-01', self::YEAR));
        $end = new \DateTimeImmutable(sprintf('%04d-12-31', self::YEAR));
        while ($cursor <= $end) {
            $days[] = ['date' => $cursor->format('Y-m-d'), 'isWorking' => true, 'note' => null];
            $cursor = $cursor->modify('+1 day');
        }
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/payroll/calendars/' . self::YEAR, ['days' => $days]);
    }

    public function legacyPutBackfillsTypesHoursAndSummary(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/payroll/calendars/' . self::YEAR, [
            'days' => [
                ['date' => '2027-01-01', 'isWorking' => false, 'note' => 'Новый год'],
                ['date' => '2027-01-04', 'isWorking' => true, 'note' => null],
                ['date' => '2027-01-05', 'isWorking' => true, 'note' => 'Короткий день'],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'year' => self::YEAR,
            'totalDays' => 3,
            'workingDays' => 2,
            'weekendDays' => 1,
            'holidayDays' => 0,
            'shortenedDays' => 0,
            'totalHours' => 16,
            'days' => [
                ['date' => '2027-01-01', 'isWorking' => false, 'dayType' => 'weekend', 'hours' => 0, 'note' => 'Новый год'],
                ['date' => '2027-01-04', 'isWorking' => true, 'dayType' => 'working', 'hours' => 8, 'note' => null],
                ['date' => '2027-01-05', 'isWorking' => true, 'dayType' => 'working', 'hours' => 8, 'note' => 'Короткий день'],
            ],
        ]]);

        $I->sendGET('/payroll/calendars/' . self::YEAR);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'totalDays' => 3,
            'workingDays' => 2,
            'totalHours' => 16,
            'days' => [
                ['date' => '2027-01-01', 'dayType' => 'weekend', 'hours' => 0],
                ['date' => '2027-01-04', 'dayType' => 'working', 'hours' => 8],
            ],
        ]]);
    }

    public function newPutNormalizesTypesAndAllowsHoursOverride(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/payroll/calendars/' . self::YEAR, [
            'days' => [
                ['date' => '2027-02-22', 'dayType' => 'working', 'note' => null],
                ['date' => '2027-02-23', 'dayType' => 'shortened', 'note' => 'Предпраздничный'],
                ['date' => '2027-02-24', 'dayType' => 'holiday', 'hours' => 0, 'note' => 'Праздник'],
                ['date' => '2027-02-25', 'dayType' => 'working', 'hours' => 6.5, 'note' => 'Особый график'],
                ['date' => '2027-02-26', 'dayType' => 'weekend', 'note' => null],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'year' => self::YEAR,
            'totalDays' => 5,
            'workingDays' => 3,
            'weekendDays' => 1,
            'holidayDays' => 1,
            'shortenedDays' => 1,
            'totalHours' => 21.5,
            'days' => [
                ['date' => '2027-02-22', 'dayType' => 'working', 'hours' => 8, 'isWorking' => true],
                ['date' => '2027-02-23', 'dayType' => 'shortened', 'hours' => 7, 'isWorking' => true],
                ['date' => '2027-02-24', 'dayType' => 'holiday', 'hours' => 0, 'isWorking' => false],
                ['date' => '2027-02-25', 'dayType' => 'working', 'hours' => 6.5, 'isWorking' => true],
                ['date' => '2027-02-26', 'dayType' => 'weekend', 'hours' => 0, 'isWorking' => false],
            ],
        ]]);

        // Некорректные тип/часы/дата → 422.
        $I->sendPUT('/payroll/calendars/' . self::YEAR, ['days' => [
            ['date' => '2027-02-22', 'dayType' => 'unknown'],
        ]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPUT('/payroll/calendars/' . self::YEAR, ['days' => [
            ['date' => '2027-02-22', 'dayType' => 'working', 'hours' => 25],
        ]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPUT('/payroll/calendars/' . self::YEAR, ['days' => [
            ['date' => '2026-12-31', 'dayType' => 'working'],
        ]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function bulkUpdateAndResetWithBase(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        // Весь год из эталонной базы (Пн–Пт рабочие, Сб–Вс выходные).
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/reset');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['year' => self::YEAR, 'totalDays' => 365, 'affectedCount' => 365]]);
        $summary = $this->responseData($I);
        $I->assertSame(365, $summary['totalDays'] ?? null);
        $I->assertSame(0, $summary['holidayDays'] ?? null);
        $I->assertSame(0, $summary['shortenedDays'] ?? null);
        $I->assertGreaterThan(100, $summary['weekendDays'] ?? 0);
        $I->assertSame(
            (int) $summary['workingDays'],
            (int) $summary['totalDays'] - (int) $summary['weekendDays'],
        );

        // Массовая правка: 1 января — праздник, 2 января — выходной, 4 января — сокращённый.
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2027-01-01'],
            'action' => 'make_holiday',
            'note' => 'Новый год',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['affectedCount' => 1, 'holidayDays' => 1]]);
        $day = $this->findDay($I, '2027-01-01');
        $I->assertSame('holiday', $day['dayType'] ?? null);
        $I->assertSame(0, $day['hours'] ?? null);
        $I->assertFalse($day['isWorking'] ?? true);
        $I->assertSame('Новый год', $day['note'] ?? null);

        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2027-01-02'],
            'action' => 'make_weekend',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['affectedCount' => 1]]);
        $day = $this->findDay($I, '2027-01-02');
        $I->assertSame('weekend', $day['dayType'] ?? null);
        $I->assertSame(0, $day['hours'] ?? null);
        $I->assertFalse($day['isWorking'] ?? true);
        $I->assertNull($day['note'] ?? null);

        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2027-01-04'],
            'action' => 'make_shortened',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['affectedCount' => 1, 'shortenedDays' => 1]]);
        $day = $this->findDay($I, '2027-01-04');
        $I->assertSame('shortened', $day['dayType'] ?? null);
        $I->assertSame(7, $day['hours'] ?? null);
        $I->assertTrue($day['isWorking'] ?? false);

        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2027-01-04'],
            'action' => 'make_working',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['affectedCount' => 1, 'shortenedDays' => 0]]);
        $day = $this->findDay($I, '2027-01-04');
        $I->assertSame('working', $day['dayType'] ?? null);
        $I->assertSame(8, $day['hours'] ?? null);
        $I->assertTrue($day['isWorking'] ?? false);

        // Сброс выбранных дат к эталону: праздник 1 января снова становится
        // базовым днём (пятница — рабочий).
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/reset', [
            'dates' => ['2027-01-01'],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['affectedCount' => 1, 'holidayDays' => 0]]);
        $day = $this->findDay($I, '2027-01-01');
        $I->assertSame('working', $day['dayType'] ?? null);
        $I->assertSame(8, $day['hours'] ?? null);
        $I->assertTrue($day['isWorking'] ?? false);
        $I->assertNull($day['note'] ?? null);

        // Ошибки валидации bulk/reset → 422.
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => [],
            'action' => 'make_working',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2027-01-01'],
            'action' => 'delete_everything',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2026-12-31'],
            'action' => 'make_weekend',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/reset', [
            'dates' => ['not-a-date'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function resetWithoutBaseReturnsCalendarBaseMissingCode(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/calendars/2099/reset');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'calendar_base_missing', 'year' => 2099]]);
    }

    public function calendarRbacAdminAndAccountantReadOnlyManagerCalendarOnly(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        // admin
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2027-01-04'],
            'action' => 'make_holiday',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // accountant: read ok, mutations 403
        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/payroll/calendars/' . self::YEAR);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPUT('/payroll/calendars/' . self::YEAR, ['days' => []]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2027-01-04'],
            'action' => 'make_working',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/reset');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // manager: calendar routes allowed, remaining payroll routes forbidden
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/payroll/calendars/' . self::YEAR);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/bulk', [
            'dates' => ['2027-01-04'],
            'action' => 'make_working',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/calendars/' . self::YEAR . '/reset', ['dates' => ['2027-01-04']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/payroll/policies');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/payroll/profiles/1');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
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
     * @return array<array-key, mixed>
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

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }
}
