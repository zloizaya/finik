<?php

declare(strict_types=1);

namespace App\Module\Attachment\Migration;

use Cycle\Migrations\Migration;

/**
 * Метаданные вложения (например, meta.documentId для документов сотрудника).
 */
class OrmDefaultAddAttachmentMeta extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute('ALTER TABLE public.attachments ADD COLUMN meta jsonb');
    }

    public function down(): void
    {
        $this->database()->execute('ALTER TABLE public.attachments DROP COLUMN IF EXISTS meta');
    }
}
