<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use Codeception\Test\Unit;

use function file_get_contents;
use function str_contains;

/**
 * Встроенные бланки должны сохранять структуру эталонных форм счёта с QR и
 * акта приёма-передачи услуг, но использовать плейсхолдеры проекта.
 */
final class BuiltInTemplateReferenceTest extends Unit
{
    private function read(string $file): string
    {
        return (string) file_get_contents(
            __DIR__ . '/../../../src/Module/DocumentTemplate/Resources/defaults/' . $file,
        );
    }

    public function testInvoiceMatchesReferenceFormAndUsesProjectPlaceholders(): void
    {
        $html = $this->read('invoice-qr.html');

        foreach ([
            'Образец заполнения платежного поручения',
            'Банк получателя',
            'Получатель',
            'Поставщик:',
            'Покупатель:',
            'Всего к оплате:',
            'расшифровка подписи',
            '{{invoice.qr_code}}',
            '{{invoice.items_table_extended}}',
            '{{document.number}}',
            '{{document.issued_at}}',
            '{{legal_entity.bank_name}}',
            '{{legal_entity.bank_bik}}',
            '{{legal_entity.bank_account}}',
            '{{legal_entity.bank_correspondent_account}}',
            '{{legal_entity.director_status}}',
            '{{document.signature}}',
            '{{document.stamp}}',
            '{{counterparty.inn}}',
            '{{counterparty.kpp}}',
            '{{amount.total_in_words}}',
            '{{tax.vat_label}}',
            '{{#forPDF}}',
            '{{#forPRINT}}',
        ] as $fragment) {
            $this->assertTrue(str_contains($html, $fragment), "В счёте нет фрагмента: {$fragment}");
        }

        foreach (['{{comp', '{{cast', '{{Invoice', '{{nalog', '{{speka', '{{#speka}}', '{{dopName}}', '{{suffix}}', '@import', 'http-equiv'] as $legacy) {
            $this->assertFalse(str_contains($html, $legacy), "В счёте остался legacy-фрагмент: {$legacy}");
        }
    }

    public function testActMatchesReferenceFormAndUsesProjectPlaceholders(): void
    {
        $html = $this->read('act.html');

        foreach ([
            'АКТ приема-передачи услуг',
            'Исполнитель',
            'Заказчик',
            'В соответствии с условиями',
            'не имеет к',
            'подписан в 2 (двух) подлинных экземплярах',
            'должность',
            'расшифровка подписи',
            '{{document.number}}',
            '{{document.issued_at}}',
            '{{document.description}}',
            '{{legal_entity.name}}',
            '{{legal_entity.director_name}}',
            '{{legal_entity.director_status}}',
            '{{legal_entity.director_basis}}',
            '{{document.signature}}',
            '{{document.stamp}}',
            '{{counterparty.name}}',
            '{{counterparty.director_name}}',
            '{{counterparty.director_status}}',
            '{{counterparty.director_basis}}',
            '{{tax.vat_label}}',
            '{{amount.total}}',
            '{{amount.vat}}',
            '{{#forPDF}}',
            '{{#forPRINT}}',
        ] as $fragment) {
            $this->assertTrue(str_contains($html, $fragment), "В акте нет фрагмента: {$fragment}");
        }

        foreach (['{{Akt', '{{comp', '{{cast', '{{nalog', '{{speka', '{{#speka}}', '{{#material}}', '{{dopName}}', '{{noSignature}}', '@import', 'http-equiv'] as $legacy) {
            $this->assertFalse(str_contains($html, $legacy), "В акте остался legacy-фрагмент: {$legacy}");
        }
        $this->assertFalse(str_contains($html, '{{suffix}}'));
    }
}
