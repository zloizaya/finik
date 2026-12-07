<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function array_filter;
use function array_values;
use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Absence API: CRUD, пересечения, soft delete, календарь и RBAC.
 */
final class AbsenceCest
{
    /** @var list<int> */
    private array $absenceIds = [];
    /** @var list<int> */
    private array $typeIds = [];

    public function _before(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
        foreach ($this->absenceIds as $id) {
            $I->sendDELETE('/absences/' . $id);
        }
        foreach ($this->typeIds as $id) {
            // Используемый тип удалить нельзя — _after не должен падать.
            $I->sendDELETE('/absence-types/' . $id);
        }
        $this->absenceIds = [];
        $this->typeIds = [];
    }

    public function createUpdateDeleteAndSoftDelete(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $typeId = $this->typeIdByCode($I, 'vacation');

        $I->sendPOST('/absences', [
            'userId' => 2,
            'typeId' => $typeId,
            'startDate' => '2036-01-10',
            'endDate' => '2036-01-12',
            'comment' => 'Плановый отпуск',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'userId' => 2,
                'typeId' => $typeId,
                'startDate' => '2036-01-10',
                'endDate' => '2036-01-12',
                'comment' => 'Плановый отпуск',
                'userName' => 'Борисов Борис Борисович',
            ],
        ]);
        $absenceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->absenceIds[] = $absenceId;

        $I->sendGET('/absences?from=2036-01-01&to=2036-01-31&userId=2');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $absenceId, 'userId' => 2]]]);

        $I->sendPATCH('/absences/' . $absenceId, [
            'endDate' => '2036-01-14',
            'comment' => 'Продлён',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['endDate' => '2036-01-14', 'comment' => 'Продлён']]);

        $I->sendDELETE('/absences/' . $absenceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->absenceIds = [];

        $I->sendGET('/absences?from=2036-01-01&to=2036-01-31&userId=2');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data[?(@.id == ' . $absenceId . ')]');

        // После soft delete тот же период снова свободен.
        $I->sendPOST('/absences', [
            'userId' => 2,
            'typeId' => $typeId,
            'startDate' => '2036-01-10',
            'endDate' => '2036-01-12',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->absenceIds[] = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    public function overlapReturnsConflictBodyAndAdjacentDatesAreAllowed(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $typeId = $this->typeIdByCode($I, 'vacation');

        $I->sendPOST('/absences', [
            'userId' => 2,
            'typeId' => $typeId,
            'startDate' => '2036-02-10',
            'endDate' => '2036-02-12',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $absenceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->absenceIds[] = $absenceId;

        $I->sendPOST('/absences', [
            'userId' => 2,
            'typeId' => $typeId,
            'startDate' => '2036-02-12',
            'endDate' => '2036-02-13',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson([
            'error' => [
                'code' => 'ABSENCE_OVERLAP',
                'conflict' => [
                    'id' => $absenceId,
                    'userId' => 2,
                    'typeId' => $typeId,
                    'typeName' => 'Отпуск',
                    'startDate' => '2036-02-10',
                    'endDate' => '2036-02-12',
                ],
            ],
        ]);

        // Соседние даты не считаются пересечением.
        $I->sendPOST('/absences', [
            'userId' => 2,
            'typeId' => $typeId,
            'startDate' => '2036-02-13',
            'endDate' => '2036-02-14',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->absenceIds[] = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        // Другой сотрудник может отсутствовать в те же даты.
        $I->sendPOST('/absences', [
            'userId' => 3,
            'typeId' => $typeId,
            'startDate' => '2036-02-10',
            'endDate' => '2036-02-12',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->absenceIds[] = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    public function startAfterEndAndUnknownTypeAreRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $typeId = $this->typeIdByCode($I, 'vacation');

        $I->sendPOST('/absences', [
            'userId' => 1,
            'typeId' => $typeId,
            'startDate' => '2036-03-10',
            'endDate' => '2036-03-09',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/absences', [
            'userId' => 1,
            'typeId' => 999_999,
            'startDate' => '2036-03-10',
            'endDate' => '2036-03-11',
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/absences?from=not-a-date');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/absences/99999999', ['comment' => 'нет']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function managerCanManageAnyEmployeeButAccountantIsReadOnly(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $typeId = $this->typeIdByCode($I, 'sick_leave');
        $I->sendPOST('/absences', [
            'userId' => 3,
            'typeId' => $typeId,
            'startDate' => '2036-04-01',
            'endDate' => '2036-04-02',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $absenceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->absenceIds[] = $absenceId;

        $I->sendPATCH('/absences/' . $absenceId, ['comment' => 'Больничный подтверждён']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/absences?from=2036-04-01&to=2036-04-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/absences/calendar?from=2036-04-01&to=2036-04-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/absences/employees');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/absence-types');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/absences', [
            'userId' => 3,
            'typeId' => $typeId,
            'startDate' => '2036-04-05',
            'endDate' => '2036-04-06',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPATCH('/absences/' . $absenceId, ['comment' => 'Нельзя']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendDELETE('/absences/' . $absenceId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/absence-types', ['name' => 'Тип бухгалтера', 'code' => 'acc_' . bin2hex(random_bytes(3))]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Manager удаляет за собой (и за любым сотрудником).
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendDELETE('/absences/' . $absenceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->absenceIds = [];
    }

    public function employeesAndCalendarExposeEveryDay(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $typeId = $this->typeIdByCode($I, 'vacation');

        $I->sendPOST('/absences', [
            'userId' => 2,
            'typeId' => $typeId,
            'startDate' => '2036-05-10',
            'endDate' => '2036-05-12',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $absenceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->absenceIds[] = $absenceId;

        $I->sendGET('/absences/employees');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['userId' => 1, 'email' => 'admin@finik.local']]]);

        $I->sendGET('/absences/calendar?from=2036-05-01&to=2036-05-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.from');
        $I->seeResponseJsonMatchesJsonPath('$.data.to');
        $I->seeResponseJsonMatchesJsonPath('$.data.employees[0].userId');
        $I->seeResponseJsonMatchesJsonPath('$.data.days[0].absenceId');

        $decoded = json_decode($I->grabResponse(), true);
        $days = is_array($decoded) && is_array($decoded['data']['days'] ?? null) ? $decoded['data']['days'] : [];
        $own = array_values(array_filter(
            $days,
            static fn(array $day): bool => ($day['absenceId'] ?? 0) === $absenceId,
        ));

        Assert::assertSame(
            ['2036-05-10', '2036-05-11', '2036-05-12'],
            array_map(static fn(array $day): string => (string) $day['date'], $own),
        );
        Assert::assertTrue((bool) ($own[0]['isStart'] ?? false));
        Assert::assertTrue((bool) ($own[2]['isEnd'] ?? false));
    }

    public function typeCrudReorderAndUsedTypeConflict(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $suffix = bin2hex(random_bytes(3));
        $codeA = 'custom_a_' . $suffix;
        $codeB = 'custom_b_' . $suffix;

        $I->sendPOST('/absence-types', [
            'name' => 'Тип A ' . $suffix,
            'code' => $codeA,
            'color' => '#112233',
            'sortOrder' => 500,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['code' => $codeA, 'color' => '#112233', 'usageCount' => 0]]);
        $typeA = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->typeIds[] = $typeA;

        $I->sendPOST('/absence-types', ['name' => 'Тип B ' . $suffix, 'code' => $codeB, 'sortOrder' => 510]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $typeB = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->typeIds[] = $typeB;

        $I->sendPOST('/absence-types', ['name' => 'Дубль', 'code' => $codeA]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST('/absence-types', ['name' => 'Плохой код', 'code' => 'Bad Code']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/absence-types', ['name' => 'Плохой цвет', 'code' => 'bad_color_' . $suffix, 'color' => 'red']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/absence-types/' . $typeA, ['name' => 'Тип A (изменён)', 'isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'Тип A (изменён)', 'isActive' => false]]);

        $I->sendPOST('/absence-types/reorder', [
            ['id' => $typeB, 'sortOrder' => 5],
            ['id' => $typeA, 'sortOrder' => 6],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $typeB, 'sortOrder' => 5], ['id' => $typeA, 'sortOrder' => 6]]]);

        // Используемый тип: 409 + usageCount, но архивирование доступно.
        $I->sendPOST('/absences', [
            'userId' => 2,
            'typeId' => $typeB,
            'startDate' => '2036-06-01',
            'endDate' => '2036-06-02',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $absenceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->absenceIds[] = $absenceId;

        $I->sendDELETE('/absence-types/' . $typeB);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error' => ['code' => 'ABSENCE_TYPE_IN_USE', 'usageCount' => 1]]);

        $I->sendPATCH('/absence-types/' . $typeB, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/absence-types?active=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data[?(@.id == ' . $typeB . ')]');

        // Удаление неиспользуемого типа.
        $I->sendDELETE('/absence-types/' . $typeA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->typeIds = [$typeB];
    }

    private function typeIdByCode(ApiTester $I, string $code): int
    {
        $I->sendGET('/absence-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode($I->grabResponse(), true);
        $types = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        foreach ($types as $type) {
            if (($type['code'] ?? null) === $code) {
                return (int) $type['id'];
            }
        }

        Assert::fail('Absence type not found: ' . $code);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? ''));
    }
}
