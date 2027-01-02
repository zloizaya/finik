<?php

declare(strict_types=1);

namespace Tests\Unit\Pdf;

use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\ValueObject\PlaceholderDefinition;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Repository\InvoiceItemRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;
use App\Module\Pdf\Application\Service\DocumentPlaceholderCatalog;
use App\Module\Pdf\Application\Service\PartyRequisitesProviderInterface;
use App\Module\Pdf\Application\Service\PlaceholderValuesBuilder;
use App\Module\Pdf\Infrastructure\Qr\QrCodeGenerator;
use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Module\Vat\Domain\Enum\VatInvoiceKind;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use DateTimeImmutable;

use function array_diff;
use function array_keys;
use function array_unique;
use function array_values;
use function implode;

/**
 * Связка «справочник ↔ сборщик значений».
 *
 * Ключи объявлены в двух местах, и рассинхрон заметен только пользователю:
 * либо в шаблоне останется пустое место, либо справочник будет обещать ключ,
 * которого никогда не подставится. Тест сверяет оба списка для каждого типа
 * документа — это главный тест модуля шаблонов.
 */
final class DocumentPlaceholderCatalogTest extends Unit
{
    private DocumentPlaceholderCatalog $catalog;

    private PlaceholderValuesBuilder $builder;

    protected function _before(): void
    {
        $this->catalog = new DocumentPlaceholderCatalog();
        $this->builder = new PlaceholderValuesBuilder(
            new CatalogFakeContractRepository(),
            new CatalogFakeInvoiceRepository(),
            $this->createMock(InvoiceItemRepositoryInterface::class),
            new CatalogFakePartyRequisitesProvider(),
            $this->createMock(ProductRepositoryInterface::class),
            new QrCodeGenerator(),
        );
    }

    public function testInvoiceKeysMatchValues(): void
    {
        $this->assertKeysMatchValues(
            DocumentType::INVOICE,
            $this->builder->forInvoice(DocumentType::INVOICE, $this->invoice(), 'ООО «Ромашка»'),
        );
    }

    public function testActKeysMatchValues(): void
    {
        // У акта справочник без платёжных полей — и сборщик их тоже убирает.
        $this->assertKeysMatchValues(
            DocumentType::ACT,
            $this->builder->forInvoice(DocumentType::ACT, $this->invoice(), 'ООО «Ромашка»'),
        );
    }

    public function testVatInvoiceKeysMatchValues(): void
    {
        $this->assertKeysMatchValues(
            DocumentType::VAT_INVOICE,
            $this->builder->forVatInvoice($this->vatInvoice(), 'ООО «Ромашка»'),
        );
    }

    public function testContractKeysMatchValues(): void
    {
        $this->assertKeysMatchValues(
            DocumentType::CONTRACT,
            $this->builder->forContract($this->contract(), 'ООО «Ромашка»'),
        );
    }

    public function testActDoesNotOfferPaymentFields(): void
    {
        $keys = $this->catalog->keys(DocumentType::ACT);

        $this->assertNotContains('amount.paid', $keys);
        $this->assertNotContains('amount.outstanding', $keys);
        $this->assertContains('amount.total', $keys);
    }

    public function testInvoiceOffersPaymentFields(): void
    {
        $keys = $this->catalog->keys(DocumentType::INVOICE);

        $this->assertContains('amount.paid', $keys);
        $this->assertContains('amount.outstanding', $keys);
    }

    public function testEveryDocumentTypeHasPlaceholders(): void
    {
        foreach (DocumentType::values() as $documentType) {
            $this->assertNotEmpty(
                $this->catalog->keys(DocumentType::from($documentType)),
                "У типа $documentType нет плейсхолдеров.",
            );
        }
    }

    public function testKeysAreUniqueWithinType(): void
    {
        foreach (DocumentType::values() as $value) {
            $keys = $this->catalog->keys(DocumentType::from($value));

            $this->assertSame(
                $keys,
                array_values(array_unique($keys)),
                "В типе $value ключ повторяется.",
            );
        }
    }

    public function testKeysAreDottedAndWithoutBraces(): void
    {
        foreach (DocumentType::values() as $value) {
            foreach ($this->catalog->definitions(DocumentType::from($value)) as $definition) {
                $this->assertMatchesRegularExpression(
                    '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$/',
                    $definition->key,
                    "Ключ {$definition->key} должен быть точечным и без обрамляющих скобок.",
                );
            }
        }
    }

    public function testDefinitionsAreDescribed(): void
    {
        foreach (DocumentType::values() as $value) {
            foreach ($this->catalog->definitions(DocumentType::from($value)) as $definition) {
                $this->assertNotSame('', $definition->label, "У ключа {$definition->key} пустое название.");
                $this->assertNotSame('', $definition->description, "У ключа {$definition->key} пустое пояснение.");
                $this->assertNotSame('', $definition->example, "У ключа {$definition->key} нет примера значения.");
            }
        }
    }

    public function testDefinitionToArray(): void
    {
        $definition = new PlaceholderDefinition('document.number', 'Номер', 'Номер документа.', 'INV-1');

        $this->assertSame(
            [
                'key' => 'document.number',
                'label' => 'Номер',
                'description' => 'Номер документа.',
                'example' => 'INV-1',
            ],
            $definition->toArray(),
        );
    }

    public function testCommonPlaceholdersAreSharedByAllTypes(): void
    {
        $common = ['generated_at', 'counterparty.name'];

        foreach (DocumentType::values() as $value) {
            $keys = $this->catalog->keys(DocumentType::from($value));

            foreach ($common as $key) {
                // В решении о дивидендах контрагента нет — ключ осознанно исключён.
                if ($value === DocumentType::DIVIDEND_DECISION->value && $key === 'counterparty.name') {
                    $this->assertNotContains($key, $keys);

                    continue;
                }

                $this->assertContains($key, $keys, "В типе $value нет общего ключа $key.");
            }
        }
    }

    public function testKeysMatchDefinitions(): void
    {
        foreach (DocumentType::values() as $value) {
            $documentType = DocumentType::from($value);

            $this->assertSame(
                array_keys(array_map(
                    static fn(PlaceholderDefinition $definition): string => $definition->key,
                    $this->indexByKey($this->catalog->definitions($documentType)),
                )),
                $this->catalog->keys($documentType),
            );
        }
    }

    /**
     * Ни ключа без значения, ни значения без ключа: пользователь не должен ни
     * увидеть пустое место в документе, ни получить «документированный», но
     * неработающий плейсхолдер.
     *
     * @param array<string, string> $values
     */
    private function assertKeysMatchValues(DocumentType $documentType, array $values): void
    {
        $keys = $this->catalog->keys($documentType);
        $produced = array_keys($values);

        $missing = array_values(array_diff($keys, $produced));
        $extra = array_values(array_diff($produced, $keys));

        $this->assertSame([], $missing, 'Справочник обещает ключи без значений: ' . implode(', ', $missing));
        $this->assertSame([], $extra, 'Значения содержат необъявленные ключи: ' . implode(', ', $extra));
    }

    /**
     * @param list<PlaceholderDefinition> $definitions
     * @return array<string, PlaceholderDefinition>
     */
    private function indexByKey(array $definitions): array
    {
        $indexed = [];

        foreach ($definitions as $definition) {
            $indexed[$definition->key] = $definition;
        }

        return $indexed;
    }

    private function invoice(): Invoice
    {
        return new Invoice(
            'СЧ-2026-0142',
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-10-01'),
            123_456_00,
            new DateTimeImmutable('2026-10-15'),
            7,
            'RUB',
            'Оплата за март',
        );
    }

    private function vatInvoice(): VatInvoice
    {
        return new VatInvoice(
            'УПД-2026-0142',
            new DateTimeImmutable('2026-10-01'),
            VatInvoiceKind::SALE,
            1,
            100_000_00,
            22_000_00,
            122_000_00,
            22,
            7,
            9,
        );
    }

    private function contract(): Contract
    {
        return new Contract(
            'Д-2026-001',
            1,
            new DateTimeImmutable('2026-10-01'),
            new DateTimeImmutable('2026-10-01'),
            new DateTimeImmutable('2026-12-31'),
            1_200_000_00,
            'RUB',
            'Поставка товаров',
            'По спецификации №1',
        );
    }
}

/** Реквизиты сторон не нужны для проверки соответствия ключей — возвращаем пусто. */
final class CatalogFakePartyRequisitesProvider implements PartyRequisitesProviderInterface
{
    public function legalEntity(?int $id): ?LegalEntity
    {
        return null;
    }

    public function counterparty(?int $id): ?Counterparty
    {
        return null;
    }

    public function requisite(?int $legalEntityId, ?int $requisiteId = null): ?LegalEntityRequisite
    {
        return null;
    }

    public function counterpartyRequisite(?int $counterpartyId, ?int $requisiteId = null): ?CounterpartyRequisite
    {
        return null;
    }
}

/** Контрагент подставлен вручную, репозиторий договоров нужен только для номера. */
final class CatalogFakeContractRepository implements ContractRepositoryInterface
{
    public function findById(int $id): ?Contract
    {
        return new Contract(
            'Д-2026-001',
            1,
            new DateTimeImmutable('2026-10-01'),
            new DateTimeImmutable('2026-10-01'),
            null,
            null,
            'RUB',
            'Поставка товаров',
        );
    }

    public function findWithDeleted(int $id): ?Contract
    {
        return $this->findById($id);
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        return [];
    }

    public function findActive(?DateTimeImmutable $asOf = null): array
    {
        return [];
    }

    public function findExpiring(int $days): array
    {
        return [];
    }

    public function findAll(
        ?int $counterpartyId = null,
        ?string $status = null,
        ?int $expiringDays = null,
        bool $includeDeleted = false,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function findPage(
        PaginationParams $params,
        ?int $counterpartyId = null,
        ?string $status = null,
        ?int $expiringDays = null,
        bool $includeDeleted = false,
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): PaginatedResult {
        return PaginatedResult::empty($params->page, $params->perPage);
    }

    public function existsNumber(
        ?int $counterpartyId,
        ?int $contactId,
        string $number,
        ?int $exceptId = null,
    ): bool {
        return false;
    }

    public function save(Contract $contract): void
    {
    }

    public function delete(Contract $contract): void
    {
    }

    public function restore(Contract $contract): void
    {
    }
}

final class CatalogFakeInvoiceRepository implements InvoiceRepositoryInterface
{
    public function findById(int $id): ?Invoice
    {
        return new Invoice(
            'СЧ-2026-0009',
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-09-01'),
            100_00,
        );
    }

    public function findByIdForUpdate(int $id): ?Invoice
    {
        return $this->findById($id);
    }

    public function findWithDeleted(int $id): ?Invoice
    {
        return $this->findById($id);
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        return [];
    }

    public function findOverdue(DateTimeImmutable $asOf): array
    {
        return [];
    }

    public function findUnpaid(): array
    {
        return [];
    }

    public function findByContract(int $contractId): array
    {
        return [];
    }

    public function findByDealId(int $dealId): array
    {
        return [];
    }

    public function findAll(
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        ?int $departmentId = null,
        ?int $dealId = null,
    ): array {
        return [];
    }

    public function findPage(
        PaginationParams $params,
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
        ?string $q = null,
        array $counterpartyIds = [],
        array $contactIds = [],
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult {
        return PaginatedResult::empty($params->page, $params->perPage);
    }

    public function existsNumber(
        ?int $counterpartyId,
        string $number,
        ?int $exceptId = null,
        ?int $contactId = null,
    ): bool {
        return false;
    }

    public function save(Invoice $invoice): void
    {
    }

    public function delete(Invoice $invoice): void
    {
    }

    public function restore(Invoice $invoice): void
    {
    }

    public function aggregateOutstandingByCounterparty(DateTimeImmutable $asOf, string $kind, ?int $projectId = null, ?array $legalEntityFilter = null, ?int $departmentId = null): array
    {
        return [];
    }

    public function aggregateIssuedByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function aggregateOutstandingDueUpTo(DateTimeImmutable $dueUpTo, string $kind, ?array $legalEntityFilter = null): array
    {
        return [];
    }
}
