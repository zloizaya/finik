<?php

declare(strict_types=1);

namespace App\Module\LegalEntity\Migration;

use Cycle\Migrations\Migration;

/**
 * Дополнительные реквизиты юрлица для HTML-бланков документов:
 * корреспондентский счёт, руководитель (ФИО/должность/основание), логотип и
 * подпись (data URI). Колонки аддитивные и nullable.
 */
class OrmDefaultAddLegalEntityTemplateFields extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.legal_entities ADD COLUMN IF NOT EXISTS bank_correspondent_account character varying(34)',
            'ALTER TABLE public.legal_entities ADD COLUMN IF NOT EXISTS director_name character varying(255)',
            'ALTER TABLE public.legal_entities ADD COLUMN IF NOT EXISTS director_status character varying(255)',
            'ALTER TABLE public.legal_entities ADD COLUMN IF NOT EXISTS director_basis character varying(255)',
            'ALTER TABLE public.legal_entities ADD COLUMN IF NOT EXISTS logo text',
            'ALTER TABLE public.legal_entities ADD COLUMN IF NOT EXISTS signature text',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE public.legal_entities DROP COLUMN IF EXISTS bank_correspondent_account',
            'ALTER TABLE public.legal_entities DROP COLUMN IF EXISTS director_name',
            'ALTER TABLE public.legal_entities DROP COLUMN IF EXISTS director_status',
            'ALTER TABLE public.legal_entities DROP COLUMN IF EXISTS director_basis',
            'ALTER TABLE public.legal_entities DROP COLUMN IF EXISTS logo',
            'ALTER TABLE public.legal_entities DROP COLUMN IF EXISTS signature',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
