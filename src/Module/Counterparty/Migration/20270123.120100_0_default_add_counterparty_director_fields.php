<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Migration;

use Cycle\Migrations\Migration;

/**
 * Должность и основание руководителя контрагента для HTML-бланков документов.
 */
class OrmDefaultAddCounterpartyDirectorFields extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.counterparties ADD COLUMN IF NOT EXISTS director_status character varying(255)',
            'ALTER TABLE public.counterparties ADD COLUMN IF NOT EXISTS director_basis character varying(255)',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE public.counterparties DROP COLUMN IF EXISTS director_status',
            'ALTER TABLE public.counterparties DROP COLUMN IF EXISTS director_basis',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
