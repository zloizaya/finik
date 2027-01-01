<?php

declare(strict_types=1);

namespace App\Module\LegalEntity\Migration;

use Cycle\Migrations\Migration;

/**
 * Печать юридического лица (data URI) для HTML-бланков документов.
 */
class OrmDefaultAddLegalEntityStamp extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(
            'ALTER TABLE public.legal_entities ADD COLUMN IF NOT EXISTS stamp text',
        );
    }

    public function down(): void
    {
        $this->database()->execute(
            'ALTER TABLE public.legal_entities DROP COLUMN IF EXISTS stamp',
        );
    }
}
