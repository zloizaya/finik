<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Загруженные документы могут не иметь номера: номер генерируется только
 * для документов, созданных через шаблон. Уникальность номера проверяем
 * только для непустых значений.
 */
class OrmDefault20261111120000ChangeDocumentsNumberOptional extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute('DROP INDEX documents_kind_number_counterparty_unique');
        $this->database()->execute(
            "CREATE UNIQUE INDEX documents_kind_number_counterparty_unique"
            . " ON documents (kind, number, COALESCE(counterparty_id, 0))"
            . " WHERE number <> ''",
        );
    }

    public function down(): void
    {
        $this->database()->execute('DROP INDEX documents_kind_number_counterparty_unique');
        $this->database()->execute(
            'CREATE UNIQUE INDEX documents_kind_number_counterparty_unique'
            . ' ON documents (kind, number, COALESCE(counterparty_id, 0))',
        );
    }
}
