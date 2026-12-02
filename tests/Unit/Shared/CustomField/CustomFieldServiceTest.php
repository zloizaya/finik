<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\CustomField;

use App\Shared\CustomField\Application\Service\CustomFieldService;
use App\Shared\CustomField\Application\Service\CustomFieldValueRepositoryRegistry;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Enum\CustomFieldReferenceTarget;
use App\Shared\CustomField\Domain\Exception\CustomFieldConflictException;
use App\Shared\CustomField\Domain\Exception\CustomFieldNotFoundException;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use App\Tests\Unit\Deal\Support\RecordingAuditService;
use App\Tests\Unit\Shared\CustomField\Support\InMemoryCustomFieldDefinitionRepository;
use App\Tests\Unit\Shared\CustomField\Support\InMemoryCustomFieldReferenceValidator;
use App\Tests\Unit\Shared\CustomField\Support\InMemoryCustomFieldValueRepository;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;

/**
 * Общий сервис пользовательских полей: изоляция типов сущностей,
 * архивирование/usage и проверка reference-целей.
 */
final class CustomFieldServiceTest extends Unit
{
    private InMemoryCustomFieldDefinitionRepository $fields;
    private InMemoryCustomFieldValueRepository $dealValues;
    private InMemoryCustomFieldValueRepository $contactValues;
    private InMemoryCustomFieldValueRepository $counterpartyValues;
    private InMemoryCustomFieldReferenceValidator $references;
    private CustomFieldService $service;

    protected function _before(): void
    {
        $this->fields = new InMemoryCustomFieldDefinitionRepository();
        $this->dealValues = new InMemoryCustomFieldValueRepository(CustomFieldEntityType::Deal);
        $this->contactValues = new InMemoryCustomFieldValueRepository(CustomFieldEntityType::Contact);
        $this->counterpartyValues = new InMemoryCustomFieldValueRepository(CustomFieldEntityType::Counterparty);
        $this->references = new InMemoryCustomFieldReferenceValidator();

        $database = $this->createMock(DatabaseInterface::class);
        $database->method('transaction')->willReturnCallback(
            static fn(callable $callback): mixed => $callback(),
        );

        $this->service = new CustomFieldService(
            $this->fields,
            new CustomFieldValueRepositoryRegistry(
                $this->dealValues,
                $this->contactValues,
                $this->counterpartyValues,
            ),
            $this->references,
            new RecordingAuditService(),
            $database,
        );
    }

    public function testSameCodeAndNameAreIsolatedPerEntityType(): void
    {
        $deal = $this->service->create(CustomFieldEntityType::Deal, [
            'code' => 'source',
            'name' => 'Источник',
            'type' => 'text',
        ]);
        $contact = $this->service->create(CustomFieldEntityType::Contact, [
            'code' => 'source',
            'name' => 'Источник',
            'type' => 'text',
        ]);
        $counterparty = $this->service->create(CustomFieldEntityType::Counterparty, [
            'code' => 'source',
            'name' => 'Источник',
            'type' => 'text',
        ]);

        $this->assertSame(CustomFieldEntityType::Deal, $deal->getEntityType());
        $this->assertSame(CustomFieldEntityType::Contact, $contact->getEntityType());
        $this->assertSame(CustomFieldEntityType::Counterparty, $counterparty->getEntityType());

        $this->assertCount(1, $this->service->definitions(CustomFieldEntityType::Deal));
        $this->assertCount(1, $this->service->definitions(CustomFieldEntityType::Contact));
        $this->assertCount(1, $this->service->definitions(CustomFieldEntityType::Counterparty));

        $this->expectException(CustomFieldConflictException::class);
        $this->service->create(CustomFieldEntityType::Contact, [
            'code' => 'source',
            'name' => 'Другое имя',
            'type' => 'text',
        ]);
    }

    public function testValuesAreIsolatedAndUsageIsPerEntityType(): void
    {
        $dealField = $this->service->create(CustomFieldEntityType::Deal, [
            'code' => 'code',
            'name' => 'Код сделки',
            'type' => 'text',
        ]);
        $contactField = $this->service->create(CustomFieldEntityType::Contact, [
            'code' => 'code',
            'name' => 'Код контакта',
            'type' => 'text',
        ]);

        $this->service->saveValues(CustomFieldEntityType::Deal, 10, ['code' => 'deal-value']);
        $this->service->saveValues(CustomFieldEntityType::Contact, 10, ['code' => 'contact-value']);

        $this->assertSame('deal-value', $this->service->valuesForEntity(CustomFieldEntityType::Deal, 10)['code']);
        $this->assertSame('contact-value', $this->service->valuesForEntity(CustomFieldEntityType::Contact, 10)['code']);
        $this->assertSame(1, $this->service->usageCount(CustomFieldEntityType::Deal, (int) $dealField->getId()));
        $this->assertSame(1, $this->service->usageCount(CustomFieldEntityType::Contact, (int) $contactField->getId()));

        $this->assertSame(
            [],
            $this->service->valuesForEntity(CustomFieldEntityType::Counterparty, 10),
        );
    }

    public function testArchiveKeepsValuesAndCrossTypeAccessIsNotFound(): void
    {
        $dealField = $this->service->create(CustomFieldEntityType::Deal, [
            'code' => 'note',
            'name' => 'Заметка',
            'type' => 'text',
        ]);
        $contactField = $this->service->create(CustomFieldEntityType::Contact, [
            'code' => 'note',
            'name' => 'Заметка контакта',
            'type' => 'text',
        ]);

        $this->service->saveValues(CustomFieldEntityType::Deal, 5, ['note' => 'kept']);
        $result = $this->service->delete(CustomFieldEntityType::Deal, (int) $dealField->getId());

        $this->assertSame(['archived' => true, 'usageCount' => 1], $result);
        $this->assertTrue($this->service->findById(CustomFieldEntityType::Deal, (int) $dealField->getId())->isArchived());
        $this->assertSame('kept', $this->service->valuesForEntity(CustomFieldEntityType::Deal, 5)['note']);
        $this->assertCount(0, $this->service->definitions(CustomFieldEntityType::Deal));
        $this->assertCount(1, $this->service->definitions(CustomFieldEntityType::Deal, true));

        $this->expectException(CustomFieldNotFoundException::class);
        $this->service->findById(CustomFieldEntityType::Contact, (int) $dealField->getId());
    }

    public function testReferenceTargetsIncludeContactAndCounterparty(): void
    {
        $this->references->add(CustomFieldReferenceTarget::Contact, 11);
        $this->references->add(CustomFieldReferenceTarget::Counterparty, 22);

        $this->service->create(CustomFieldEntityType::Contact, [
            'code' => 'linked_contact',
            'name' => 'Связанный контакт',
            'type' => 'reference',
            'options' => ['target' => 'contact'],
        ]);
        $this->service->create(CustomFieldEntityType::Counterparty, [
            'code' => 'linked_counterparty',
            'name' => 'Связанный контрагент',
            'type' => 'reference',
            'options' => ['target' => 'counterparty'],
        ]);

        $values = $this->service->validateForCreate(CustomFieldEntityType::Contact, [
            'linked_contact' => 11,
        ]);
        $this->assertSame(11, $values['linked_contact']);

        $this->expectException(CustomFieldValidationException::class);
        $this->service->validateForCreate(CustomFieldEntityType::Contact, [
            'linked_contact' => 999,
        ]);
    }
}
