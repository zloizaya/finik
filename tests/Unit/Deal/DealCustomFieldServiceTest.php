<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Application\Service\DealCustomFieldService;
use App\Module\Deal\Domain\Enum\DealCustomFieldType;
use App\Module\Deal\Domain\Exception\DealCustomFieldConflictException;
use App\Module\Deal\Domain\Exception\DealCustomFieldValidationException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Tests\Unit\Deal\Support\InMemoryDealCustomFieldRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealCustomFieldValueRepository;
use App\Tests\Unit\Deal\Support\RecordingAuditService;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;

use function array_map;

final class DealCustomFieldServiceTest extends Unit
{
    private InMemoryDealCustomFieldRepository $fields;
    private InMemoryDealCustomFieldValueRepository $values;
    private RecordingAuditService $audit;
    private DealCustomFieldService $service;

    protected function _before(): void
    {
        $this->fields = new InMemoryDealCustomFieldRepository();
        $this->values = new InMemoryDealCustomFieldValueRepository();
        $this->audit = new RecordingAuditService();

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->willReturnCallback(
            static fn(int $id): ?User => $id === 1 ? new User('user@finik.local', 'hash') : null,
        );

        $counterparties = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterparties->method('findById')->willReturn(null);
        $projects = $this->createMock(ProjectRepositoryInterface::class);
        $projects->method('findById')->willReturn(null);
        $contracts = $this->createMock(ContractRepositoryInterface::class);
        $contracts->method('findById')->willReturn(null);
        $legalEntities = $this->createMock(LegalEntityRepositoryInterface::class);
        $legalEntities->method('findById')->willReturn(null);

        $database = $this->createMock(DatabaseInterface::class);
        $database->method('transaction')->willReturnCallback(
            static fn(callable $callback): mixed => $callback(),
        );

        $this->service = new DealCustomFieldService(
            $this->fields,
            $this->values,
            $users,
            $counterparties,
            $projects,
            $contracts,
            $legalEntities,
            $this->audit,
            $database,
        );
    }

    public function testCrudStableOrderingAndConflicts(): void
    {
        $first = $this->service->create(['code' => 'first', 'name' => 'Первый', 'type' => 'text'], 7);
        $second = $this->service->create(['code' => 'second', 'name' => 'Второй', 'type' => 'text'], 7);

        $this->assertSame(['first', 'second'], array_map(
            static fn($field): string => $field->getCode(),
            $this->service->definitions(),
        ));
        $this->assertSame($first->getId(), $this->service->findById((int) $first->getId())->getId());
        $this->assertCount(2, $this->audit->logs);

        try {
            $this->service->create(['code' => 'first', 'name' => 'Другой', 'type' => 'text']);
            $this->fail('Expected duplicate code rejection.');
        } catch (DealCustomFieldConflictException) {
        }

        try {
            $this->service->create(['code' => 'other', 'name' => 'второй', 'type' => 'text']);
            $this->fail('Expected duplicate name rejection.');
        } catch (DealCustomFieldConflictException) {
        }

        $updated = $this->service->update((int) $second->getId(), [
            'name' => 'Второй (изменён)',
            'type' => 'textarea',
            'isActive' => false,
        ], 7);
        $this->assertSame('Второй (изменён)', $updated->getName());
        $this->assertSame(DealCustomFieldType::Textarea, $updated->getType());
        $this->assertFalse($updated->isActive());

        $this->expectException(DealCustomFieldValidationException::class);
        $this->service->update((int) $second->getId(), ['code' => 'changed']);
    }

    public function testValidationDefaultsRequiredAndUpdateSemantics(): void
    {
        $this->service->create([
            'code' => 'lead',
            'name' => 'Лид',
            'type' => 'text',
            'isRequired' => true,
        ]);
        $this->service->create([
            'code' => 'budget',
            'name' => 'Бюджет',
            'type' => 'money',
            'defaultValue' => 100_00,
        ]);
        $this->service->create([
            'code' => 'source',
            'name' => 'Источник',
            'type' => 'select',
            'options' => [
                ['value' => 'web', 'label' => 'Сайт'],
                ['value' => 'call', 'label' => 'Звонок'],
            ],
            'defaultValue' => 'web',
        ]);

        try {
            $this->service->validateForCreate([]);
            $this->fail('Expected required custom field rejection.');
        } catch (DealCustomFieldValidationException $exception) {
            $this->assertArrayHasKey('customFields.lead', $exception->getErrors());
        }

        $created = $this->service->validateForCreate(['lead' => 'Иван']);
        $this->assertSame('Иван', $created['lead']);
        $this->assertSame(100_00, $created['budget']);
        $this->assertSame('web', $created['source']);

        $updated = $this->service->validateForUpdate([
            'budget' => '2500',
            'source' => 'call',
        ]);
        $this->assertSame(2500, $updated['budget']);
        $this->assertSame('call', $updated['source']);

        try {
            $this->service->validateForUpdate(['lead' => null]);
            $this->fail('Expected required field clearing rejection.');
        } catch (DealCustomFieldValidationException $exception) {
            $this->assertArrayHasKey('customFields.lead', $exception->getErrors());
        }

        try {
            $this->service->validateForCreate(['unknown' => 'x']);
            $this->fail('Expected unknown field rejection.');
        } catch (DealCustomFieldValidationException $exception) {
            $this->assertArrayHasKey('customFields.unknown', $exception->getErrors());
        }

        try {
            $this->service->validateForCreate(['lead' => 'Иван', 'budget' => 10.5]);
            $this->fail('Expected float money rejection.');
        } catch (DealCustomFieldValidationException $exception) {
            $this->assertArrayHasKey('customFields.budget', $exception->getErrors());
        }
    }

    public function testAllValueTypesAndReferenceWhitelist(): void
    {
        $definitions = [
            ['code' => 'text', 'name' => 'Текст', 'type' => 'text'],
            ['code' => 'textarea', 'name' => 'Описание', 'type' => 'textarea'],
            ['code' => 'integer', 'name' => 'Целое', 'type' => 'integer'],
            ['code' => 'money', 'name' => 'Сумма', 'type' => 'money'],
            ['code' => 'number', 'name' => 'Число', 'type' => 'number'],
            ['code' => 'boolean', 'name' => 'Флаг', 'type' => 'boolean'],
            ['code' => 'date', 'name' => 'Дата', 'type' => 'date'],
            ['code' => 'datetime', 'name' => 'Дата время', 'type' => 'datetime'],
            ['code' => 'select', 'name' => 'Выбор', 'type' => 'select', 'options' => ['a', 'b']],
            ['code' => 'multi', 'name' => 'Мультивыбор', 'type' => 'multiselect', 'options' => ['a', 'b']],
            ['code' => 'owner', 'name' => 'Владелец', 'type' => 'reference', 'options' => ['target' => 'user']],
        ];
        foreach ($definitions as $definition) {
            $this->service->create($definition);
        }

        $values = $this->service->validateForCreate([
            'text' => ' hello ',
            'textarea' => 'line 1',
            'integer' => '-12',
            'money' => 12_345,
            'number' => '123.456789',
            'boolean' => true,
            'date' => '2026-12-02',
            'datetime' => '2026-12-02T10:30:00+03:00',
            'select' => 'a',
            'multi' => ['a', 'b', 'a'],
            'owner' => 1,
        ]);

        $this->assertSame('hello', $values['text']);
        $this->assertSame(-12, $values['integer']);
        $this->assertSame(12_345, $values['money']);
        $this->assertSame('123.456789', $values['number']);
        $this->assertTrue($values['boolean']);
        $this->assertSame('2026-12-02', $values['date']);
        $this->assertSame(['a', 'b'], $values['multi']);
        $this->assertSame(1, $values['owner']);

        $this->service->saveValuesForDeal(10, $values);
        $read = $this->service->valuesForDeal(10);
        $this->assertSame('hello', $read['text']);
        $this->assertSame(12_345, $read['money']);
        $this->assertSame(123.456789, $read['number']);
        $this->assertSame(['a', 'b'], $read['multi']);

        $this->expectException(DealCustomFieldValidationException::class);
        $this->service->validateForCreate(['owner' => 99]);
    }

    public function testArchiveKeepsValuesAndUsageBlocksTypeChange(): void
    {
        $field = $this->service->create([
            'code' => 'manager_note',
            'name' => 'Заметка менеджера',
            'type' => 'text',
        ]);

        $this->service->setValue(10, 'manager_note', 'one', 7);
        $this->service->setValue(11, 'manager_note', 'two', 7);
        $this->assertSame(2, $this->values->countDistinctDeals((int) $field->getId()));

        try {
            $this->service->update((int) $field->getId(), ['type' => 'textarea']);
            $this->fail('Expected used field type change rejection.');
        } catch (DealCustomFieldConflictException $exception) {
            $this->assertStringContainsString('cannot change type', $exception->getMessage());
        }

        $result = $this->service->delete((int) $field->getId(), 7);
        $this->assertTrue($result['archived']);
        $this->assertSame(2, $result['usageCount']);
        $this->assertTrue($this->service->findById((int) $field->getId())->isArchived());
        $this->assertSame('one', $this->service->valuesForDeal(10)['manager_note']);

        $free = $this->service->create(['code' => 'free', 'name' => 'Свободное', 'type' => 'text']);
        $deleted = $this->service->delete((int) $free->getId(), 7);
        $this->assertFalse($deleted['archived']);
        $this->assertNull($this->fields->findById((int) $free->getId()));
    }

    public function testReorderAndSetValueValidation(): void
    {
        $a = $this->service->create(['code' => 'aaa', 'name' => 'A', 'type' => 'text']);
        $b = $this->service->create(['code' => 'bbb', 'name' => 'B', 'type' => 'text']);
        $c = $this->service->create(['code' => 'ccc', 'name' => 'C', 'type' => 'text']);

        $ordered = $this->service->reorder([
            (int) $c->getId(),
            (int) $a->getId(),
            (int) $b->getId(),
        ]);
        $this->assertSame(['ccc', 'aaa', 'bbb'], array_map(
            static fn($field): string => $field->getCode(),
            $ordered,
        ));
        $this->assertSame(0, $this->fields->findById((int) $c->getId())?->getSortOrder());

        try {
            $this->service->setValue(10, 'aaa', 123);
            $this->fail('Expected wrong value type rejection.');
        } catch (DealCustomFieldValidationException $exception) {
            $this->assertArrayHasKey('customFields.aaa', $exception->getErrors());
        }
    }
}
