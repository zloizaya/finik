<?php

declare(strict_types=1);

namespace App\Module\Employee\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Employee: признак основного контакта сотрудника.
 */
class OrmDefaultAddEmployeeContactPrimary extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.employee_contacts ADD COLUMN IF NOT EXISTS is_primary boolean DEFAULT false NOT NULL',
            'CREATE UNIQUE INDEX IF NOT EXISTS employee_contacts_primary_unique ON public.employee_contacts (employee_id) WHERE is_primary',
        ];
        foreach ($statements as $sql) {
            $this->database()->execute($sql);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.employee_contacts_primary_unique',
            'ALTER TABLE public.employee_contacts DROP COLUMN IF EXISTS is_primary',
        ];
        foreach ($statements as $sql) {
            $this->database()->execute($sql);
        }
    }
}
