<?php

declare(strict_types=1);

namespace Tests\Unit\Pdf;

use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Entity\InvoiceItem;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Repository\InvoiceItemRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\ValueObject\InvoiceTotals;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;
use App\Module\Pdf\Application\Service\PartyRequisitesProviderInterface;
use App\Module\Pdf\Application\Service\PlaceholderValuesBuilder;
use App\Module\Pdf\Infrastructure\Qr\QrCodeGenerator;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Domain\Money\MoneyFormatter;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

use function base64_decode;
use function str_starts_with;
use function substr;

final class PlaceholderValuesBuilderTest extends Unit
{
    private PlaceholderValuesBuilder $builder;

    private Invoice $invoice;

    private LegalEntity $legalEntity;

    private Counterparty $counterparty;

    private string $stampSetting = '1';

    protected function _before(): void
    {
        $this->legalEntity = new LegalEntity(
            name: 'ООО «Финик»',
            inn: '7701234567',
            kpp: '770101001',
            ogrn: '1027700000001',
            bankAccount: '40702810900000000000',
            bankBik: '044525225',
            bankName: 'ПАО «Сбербанк»',
            bankCorrespondentAccount: '30101810400000000225',
            directorName: 'Иванов И.И.',
            directorStatus: 'Генеральный директор',
            directorBasis: 'Устава',
            logo: 'data:image/png;base64,iVBORw0KGgo=',
            signature: 'data:image/png;base64,iVBORw0KGgo=',
            stamp: 'data:image/png;base64,iVBORw0KGgo=',
        );
        $this->counterparty = new Counterparty(
            null,
            'ООО «Ромашка»',
            '7709876543',
            '770901001',
            directorName: 'Петров П.П.',
            directorStatus: 'Директор',
            directorBasis: 'Устава',
        );

        $this->invoice = new Invoice(
            'СЧ-2026-0142',
            5,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-10-01'),
            122000_00,
            new DateTimeImmutable('2026-10-15'),
            null,
            'RUB',
            'Оплата по договору',
            legalEntityId: 7,
        );
        $this->invoice->applyCalculatedTotals(new InvoiceTotals(
            subtotal: 122000_00,
            lineDiscountAmount: 0,
            invoiceDiscountAmount: 0,
            amount: 122000_00,
            vatAmount: 22000_00,
        ));
        (new ReflectionProperty($this->invoice, 'id'))->setValue($this->invoice, 42);

        $items = [
            new InvoiceItem(42, 'Товар A', '2', 100000, productId: 11, unit: 'шт', vatRate: 20),
            new InvoiceItem(42, '<B>Услуга</B>', '1', 50000, unit: 'усл'),
        ];

        $contracts = $this->createMock(ContractRepositoryInterface::class);
        $invoices = $this->createMock(InvoiceRepositoryInterface::class);
        $invoiceItems = $this->createMock(InvoiceItemRepositoryInterface::class);
        $invoiceItems->method('findByInvoice')->with(42)->willReturn($items);

        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->method('findById')->willReturnCallback(
            static fn(int $id): ?Product => $id === 11 ? new Product('SKU-001', 'Товар A', 'шт') : null,
        );

        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('get')->willReturnCallback(function (string $key): string {
            return $key === 'documents.stamp_signature' ? $this->stampSetting : '';
        });

        $this->builder = new PlaceholderValuesBuilder(
            $contracts,
            $invoices,
            $invoiceItems,
            new TestPartyRequisitesProvider($this->legalEntity, $this->counterparty),
            $products,
            new QrCodeGenerator(),
            $settings,
        );
    }

    public function testInvoiceValuesIncludeLegalEntityCounterpartyVatAndQr(): void
    {
        $values = $this->builder->forInvoice(DocumentType::INVOICE, $this->invoice, 'ООО «Ромашка»');

        $this->assertSame('ООО «Ромашка»', $values['counterparty.name']);
        $this->assertSame('7709876543', $values['counterparty.inn']);
        $this->assertSame('770901001', $values['counterparty.kpp']);
        $this->assertSame('Петров П.П.', $values['counterparty.director_name']);
        $this->assertSame('Директор', $values['counterparty.director_status']);
        $this->assertSame('Устава', $values['counterparty.director_basis']);

        $this->assertSame('ООО «Финик»', $values['legal_entity.name']);
        $this->assertSame('7701234567', $values['legal_entity.inn']);
        $this->assertSame('770101001', $values['legal_entity.kpp']);
        $this->assertSame('1027700000001', $values['legal_entity.ogrn']);
        $this->assertSame('ПАО «Сбербанк»', $values['legal_entity.bank_name']);
        $this->assertSame('044525225', $values['legal_entity.bank_bik']);
        $this->assertSame('40702810900000000000', $values['legal_entity.bank_account']);
        $this->assertSame('30101810400000000225', $values['legal_entity.bank_correspondent_account']);
        $this->assertSame('Иванов И.И.', $values['legal_entity.director_name']);
        $this->assertSame('Генеральный директор', $values['legal_entity.director_status']);
        $this->assertSame('Устава', $values['legal_entity.director_basis']);
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $values['legal_entity.logo']);
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $values['legal_entity.signature']);
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $values['legal_entity.stamp']);
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $values['document.signature']);
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $values['document.stamp']);

        $this->assertSame('Дата счёта', $values['document.issued_at_label']);
        $this->assertSame(MoneyFormatter::format(22000_00, 'RUB'), $values['amount.vat']);
        $this->assertSame(MoneyFormatter::format(22000_00, 'RUB', false), $values['amount.vat_raw']);
        $this->assertSame('НДС', $values['tax.vat_title']);
        $this->assertSame('В том числе НДС', $values['tax.vat_label']);

        $expectedPayload = "Счёт № СЧ-2026-0142 от 01.10.2026\n"
            . "Поставщик: ООО «Финик», ИНН 7701234567, КПП 770101001\n"
            . "Покупатель: ООО «Ромашка», ИНН 7709876543, КПП 770901001\n"
            . 'Итого: ' . MoneyFormatter::format(122000_00, 'RUB', false) . " RUB\n"
            . "Банк: ПАО «Сбербанк»\n"
            . 'БИК 044525225, Р/с 40702810900000000000, К/с 30101810400000000225';
        $expectedQr = (new QrCodeGenerator())->pngDataUri($expectedPayload, 3, 4);

        $this->assertSame($expectedQr, $values['invoice.qr_code']);
        $this->assertStringStartsWith('data:image/png;base64,', $values['invoice.qr_code']);
        $png = base64_decode(substr($values['invoice.qr_code'], 22), true);
        $this->assertIsString($png);
        $this->assertTrue(str_starts_with($png, "\x89PNG"));
    }

    public function testCounterpartyRequisiteOverridesLegacyBankAndKeepsSupplierQr(): void
    {
        $legacyCounterparty = new Counterparty(
            null,
            'ООО «Ромашка»',
            '7709876543',
            '770901001',
            accountNumber: '40702810000000000001',
            bankName: 'Старый банк',
            bik: '044525111',
            correspondentAccount: '30101810000000000111',
            directorName: 'Петров П.П.',
            directorStatus: 'Директор',
            directorBasis: 'Устава',
        );
        (new ReflectionProperty(Counterparty::class, 'id'))->setValue($legacyCounterparty, 5);
        $requisite = new CounterpartyRequisite(
            5,
            'Дополнительный',
            'Новый банк',
            '044525222',
            '40702810000000000002',
            '30101810000000000222',
            true,
        );

        $builder = new PlaceholderValuesBuilder(
            $this->createMock(ContractRepositoryInterface::class),
            $this->createMock(InvoiceRepositoryInterface::class),
            $this->createMock(InvoiceItemRepositoryInterface::class),
            new TestPartyRequisitesProvider(
                $this->legalEntity,
                $legacyCounterparty,
                null,
                $requisite,
            ),
            $this->createMock(ProductRepositoryInterface::class),
            new QrCodeGenerator(),
            $this->createMock(SettingsServiceInterface::class),
        );

        $values = $builder->forInvoice(DocumentType::INVOICE, $this->invoice, 'ООО «Ромашка»');

        $this->assertSame('Новый банк', $values['counterparty.bank_name']);
        $this->assertSame('044525222', $values['counterparty.bank_bik']);
        $this->assertSame('40702810000000000002', $values['counterparty.bank_account']);
        $this->assertSame('30101810000000000222', $values['counterparty.bank_correspondent_account']);

        $expectedPayload = "Счёт № СЧ-2026-0142 от 01.10.2026\n"
            . "Поставщик: ООО «Финик», ИНН 7701234567, КПП 770101001\n"
            . "Покупатель: ООО «Ромашка», ИНН 7709876543, КПП 770901001\n"
            . 'Итого: ' . MoneyFormatter::format(122000_00, 'RUB', false) . " RUB\n"
            . "Банк: ПАО «Сбербанк»\n"
            . 'БИК 044525225, Р/с 40702810900000000000, К/с 30101810400000000225';
        $this->assertSame(
            (new QrCodeGenerator())->pngDataUri($expectedPayload, 3, 4),
            $values['invoice.qr_code'],
        );

        $valuesWithoutRequisite = $this->builder->forInvoice(
            DocumentType::INVOICE,
            $this->invoice,
            'ООО «Ромашка»',
        );
        $this->assertSame('', $valuesWithoutRequisite['counterparty.bank_name']);
    }

    public function testDocumentValuesUseStoredDocumentDateInsteadOfGenerationMoment(): void
    {
        $document = new Document(
            number: 'UPD-42',
            kind: DocumentKind::Upd,
            issuedAt: new DateTimeImmutable('2027-01-01'),
            amount: 123400,
            title: 'УПД по счёту',
        );

        $values = $this->builder->forDocument($document, 'ООО «Ромашка»');

        $this->assertSame('UPD-42', $values['document.number']);
        $this->assertSame('01.01.2027', $values['document.issued_at']);
        $this->assertSame('upd', $values['document.kind']);
        $this->assertSame('УПД по счёту', $values['document.title']);
        $this->assertStringStartsWith(date('d.m.Y'), $values['generated_at']);
    }

    public function testDocumentValuesOverrideNumberDateAndQrForLinkedDocuments(): void
    {
        $storedDate = new DateTimeImmutable('2026-12-31');
        $invoiceValues = $this->builder->forInvoice(
            DocumentType::INVOICE,
            $this->invoice,
            'ООО «Ромашка»',
            'СЧ-2026-0142',
            $storedDate,
        );
        $this->assertSame('СЧ-2026-0142', $invoiceValues['document.number']);
        $this->assertSame('31.12.2026', $invoiceValues['document.issued_at']);
        $this->assertSame('Дата счёта', $invoiceValues['document.issued_at_label']);
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $invoiceValues['document.signature']);
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $invoiceValues['document.stamp']);

        $expectedPayload = "Счёт № СЧ-2026-0142 от 31.12.2026\n"
            . "Поставщик: ООО «Финик», ИНН 7701234567, КПП 770101001\n"
            . "Покупатель: ООО «Ромашка», ИНН 7709876543, КПП 770901001\n"
            . 'Итого: ' . MoneyFormatter::format(122000_00, 'RUB', false) . " RUB\n"
            . "Банк: ПАО «Сбербанк»\n"
            . 'БИК 044525225, Р/с 40702810900000000000, К/с 30101810400000000225';
        $expectedQr = (new QrCodeGenerator())->pngDataUri($expectedPayload, 3, 4);
        $this->assertSame($expectedQr, $invoiceValues['invoice.qr_code']);

        $actValues = $this->builder->forInvoice(
            DocumentType::ACT,
            $this->invoice,
            'ООО «Ромашка»',
            '110',
            $storedDate,
        );
        $this->assertSame('110', $actValues['document.number']);
        $this->assertSame('31.12.2026', $actValues['document.issued_at']);
        $this->assertSame('Дата акта', $actValues['document.issued_at_label']);
        $this->assertArrayNotHasKey('invoice.qr_code', $actValues);
    }

    public function testActValuesHaveNoQrAndNoPaymentFields(): void
    {
        $values = $this->builder->forInvoice(DocumentType::ACT, $this->invoice, 'ООО «Ромашка»');

        $this->assertSame('Дата акта', $values['document.issued_at_label']);
        $this->assertArrayNotHasKey('invoice.qr_code', $values);
        $this->assertArrayNotHasKey('amount.paid', $values);
        $this->assertArrayNotHasKey('amount.outstanding', $values);
        $this->assertArrayHasKey('amount.vat', $values);
        $this->assertArrayHasKey('legal_entity.name', $values);
        $this->assertArrayHasKey('invoice.items_table_extended', $values);
    }

    public function testExtendedItemsTableHasRequiredColumnsAndNoLegacyColumns(): void
    {
        $table = $this->builder->invoiceItemsTableExtended($this->invoice);

        foreach (['№', 'Товары (работы, услуги)', 'Кол.', 'Ед.', 'Цена', 'НДС', 'Сумма'] as $header) {
            $this->assertStringContainsString('>' . $header . '</th>', $table);
        }

        $this->assertStringNotContainsString('Комментарий', $table);
        $this->assertStringNotContainsString('Артикул', $table);
        $this->assertStringNotContainsString('Количество', $table);
        $this->assertStringContainsString('[SKU-001]', $table);
        $this->assertStringContainsString('Товар A', $table);
        $this->assertStringContainsString('&lt;B&gt;Услуга&lt;/B&gt;', $table);
        $this->assertStringContainsString('20%', $table);
        $this->assertStringContainsString('>—</td>', $table);
        $this->assertSame(7, substr_count($table, '<th '));
        $this->assertSame(2, substr_count($table, '<tr class="small">'));
    }

    public function testSelectedRequisiteOverridesBankFieldsAndQr(): void
    {
        $requisite = new LegalEntityRequisite(
            7,
            'Дополнительные реквизиты',
            'Банк Доп',
            '044525226',
            '40702810900000000002',
            '30101810400000000226',
            true,
        );
        (new ReflectionProperty(LegalEntityRequisite::class, 'id'))->setValue($requisite, 123);
        $this->invoice->changeLegalEntityRequisiteId(123);

        $builder = new PlaceholderValuesBuilder(
            $this->createMock(ContractRepositoryInterface::class),
            $this->createMock(InvoiceRepositoryInterface::class),
            $this->createMock(InvoiceItemRepositoryInterface::class),
            new TestPartyRequisitesProvider($this->legalEntity, $this->counterparty, $requisite),
            null,
            new QrCodeGenerator(),
        );

        $values = $builder->forInvoice(DocumentType::INVOICE, $this->invoice, 'ООО «Ромашка»');

        $this->assertSame('Банк Доп', $values['legal_entity.bank_name']);
        $this->assertSame('044525226', $values['legal_entity.bank_bik']);
        $this->assertSame('40702810900000000002', $values['legal_entity.bank_account']);
        $this->assertSame('30101810400000000226', $values['legal_entity.bank_correspondent_account']);

        $expectedPayload = "Счёт № СЧ-2026-0142 от 01.10.2026\n"
            . "Поставщик: ООО «Финик», ИНН 7701234567, КПП 770101001\n"
            . "Покупатель: ООО «Ромашка», ИНН 7709876543, КПП 770901001\n"
            . 'Итого: ' . MoneyFormatter::format(122000_00, 'RUB', false) . " RUB\n"
            . "Банк: Банк Доп\n"
            . 'БИК 044525226, Р/с 40702810900000000002, К/с 30101810400000000226';
        $this->assertSame(
            (new QrCodeGenerator())->pngDataUri($expectedPayload, 3, 4),
            $values['invoice.qr_code'],
        );
    }

    public function testNonDataUriDocumentImagesAreNotSubstituted(): void
    {
        $this->legalEntity->changeSignature('https://evil.test/signature.png');
        $this->legalEntity->changeStamp('javascript:alert(1)');

        $values = $this->builder->forInvoice(DocumentType::INVOICE, $this->invoice, 'ООО «Ромашка»');

        $this->assertSame('', $values['legal_entity.signature']);
        $this->assertSame('', $values['legal_entity.stamp']);
        $this->assertSame('', $values['document.signature']);
        $this->assertSame('', $values['document.stamp']);
    }

    public function testDocumentStampAndSignatureFollowSetting(): void
    {
        $this->stampSetting = '0';
        $disabled = $this->builder->forInvoice(DocumentType::INVOICE, $this->invoice, 'ООО «Ромашка»');
        $this->assertSame('', $disabled['legal_entity.signature']);
        $this->assertSame('', $disabled['legal_entity.stamp']);
        $this->assertSame('', $disabled['document.signature']);
        $this->assertSame('', $disabled['document.stamp']);

        $this->stampSetting = '1';
        $enabled = $this->builder->forInvoice(DocumentType::INVOICE, $this->invoice, 'ООО «Ромашка»');
        foreach (['legal_entity.signature', 'legal_entity.stamp', 'document.signature', 'document.stamp'] as $key) {
            $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $enabled[$key]);
        }
    }

    public function testMissingUploadedDocumentImagesProduceEmptyPlaceholders(): void
    {
        $this->legalEntity->changeSignature(null);
        $this->legalEntity->changeStamp(null);

        $values = $this->builder->forInvoice(DocumentType::ACT, $this->invoice, 'ООО «Ромашка»');

        $this->assertSame('', $values['legal_entity.signature']);
        $this->assertSame('', $values['legal_entity.stamp']);
        $this->assertSame('', $values['document.signature']);
        $this->assertSame('', $values['document.stamp']);
    }
}

final readonly class TestPartyRequisitesProvider implements PartyRequisitesProviderInterface
{
    public function __construct(
        private ?LegalEntity $legalEntity,
        private ?Counterparty $counterparty,
        private ?LegalEntityRequisite $requisite = null,
        private ?CounterpartyRequisite $counterpartyRequisite = null,
    ) {
    }

    public function legalEntity(?int $id): ?LegalEntity
    {
        return $this->legalEntity;
    }

    public function counterparty(?int $id): ?Counterparty
    {
        return $this->counterparty;
    }

    public function requisite(?int $legalEntityId, ?int $requisiteId = null): ?LegalEntityRequisite
    {
        return $requisiteId !== null ? $this->requisite : null;
    }

    public function counterpartyRequisite(?int $counterpartyId, ?int $requisiteId = null): ?CounterpartyRequisite
    {
        return $this->counterpartyRequisite;
    }
}
