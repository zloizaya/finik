<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Migration;

use Cycle\Migrations\Migration;

use function filesize;
use function sprintf;

/**
 * Встроенные HTML-шаблоны счёта (с QR) и акта как активные по умолчанию.
 *
 * Записи ссылаются на `builtin://…` (ресурсы `Resources/defaults`), повторный
 * запуск/установщик не создаёт дубликатов. Прежние активные пользовательские
 * шаблоны типов invoice/act не удаляются — только деактивируются.
 */
class OrmDefaultSeedHtmlDocumentTemplates extends Migration
{
    protected const DATABASE = 'default';

    private const INVOICE_PATH = 'builtin://invoice-qr.html';

    private const ACT_PATH = 'builtin://act.html';

    public function up(): void
    {
        $this->seedTemplate(
            'Счёт на оплату (встроенный, QR)',
            'invoice',
            'invoice-qr.html',
            self::INVOICE_PATH,
        );
        $this->seedTemplate(
            'Акт выполненных работ (встроенный)',
            'act',
            'act.html',
            self::ACT_PATH,
        );

        // Снимаем активность с прежних пользовательских шаблонов этих типов
        // (не удаляя их), затем гарантируем активность встроенных.
        $this->database()->execute(
            "UPDATE document_templates SET is_active = false, updated_at = NOW()"
            . " WHERE document_type IN ('invoice', 'act')"
            . " AND is_active = true"
            . " AND storage_path NOT IN ('" . self::INVOICE_PATH . "', '" . self::ACT_PATH . "')",
        );
        $this->database()->execute(
            "UPDATE document_templates SET is_active = true, updated_at = NOW()"
            . " WHERE storage_path IN ('" . self::INVOICE_PATH . "', '" . self::ACT_PATH . "')"
            . " AND is_active = false",
        );
    }

    public function down(): void
    {
        $this->database()->execute(
            "DELETE FROM document_templates"
            . " WHERE storage_path IN ('" . self::INVOICE_PATH . "', '" . self::ACT_PATH . "')",
        );
    }

    private function seedTemplate(string $name, string $documentType, string $fileName, string $storagePath): void
    {
        $resource = __DIR__ . '/../Resources/defaults/' . $fileName;
        $size = filesize($resource);
        $size = $size === false ? 0 : $size;

        $statement = sprintf(
            "INSERT INTO document_templates"
            . " (name, document_type, file_name, mime_type, size, storage_path, is_active, uploaded_by, created_at)"
            . " SELECT '%s', '%s', '%s', 'text/html', %d, '%s', true, 'system', NOW()"
            . " WHERE NOT EXISTS (SELECT 1 FROM document_templates WHERE storage_path = '%s')",
            $this->quote($name),
            $this->quote($documentType),
            $this->quote($fileName),
            $size,
            $this->quote($storagePath),
            $this->quote($storagePath),
        );

        $this->database()->execute($statement);
    }

    private function quote(string $value): string
    {
        return str_replace("'", "''", $value);
    }
}
