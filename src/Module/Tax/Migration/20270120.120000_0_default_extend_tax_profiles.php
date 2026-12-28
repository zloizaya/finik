<?php

declare(strict_types=1);

namespace App\Module\Tax\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultExtendTaxProfiles extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.tax_profiles ADD COLUMN name character varying(255)',
            'ALTER TABLE public.tax_profiles ADD COLUMN period_start date',
            'ALTER TABLE public.tax_profiles ADD COLUMN period_end date',
            'ALTER TABLE public.tax_profiles ADD COLUMN archived_at timestamp(0) without time zone',
            'ALTER TABLE public.tax_profiles ADD COLUMN note text',
            'ALTER TABLE public.tax_calendar_rules ADD COLUMN profile_id bigint',
            'ALTER TABLE public.tax_calendar_rules ADD CONSTRAINT tax_calendar_rules_fk_profile FOREIGN KEY (profile_id) REFERENCES public.tax_profiles(id) ON UPDATE CASCADE ON DELETE SET NULL',
            'CREATE INDEX tax_calendar_rules_index_profile_id ON public.tax_calendar_rules USING btree (profile_id)',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.tax_calendar_rules_index_profile_id',
            'ALTER TABLE public.tax_calendar_rules DROP CONSTRAINT IF EXISTS tax_calendar_rules_fk_profile',
            'ALTER TABLE public.tax_calendar_rules DROP COLUMN IF EXISTS profile_id',
            'ALTER TABLE public.tax_profiles DROP COLUMN IF EXISTS note',
            'ALTER TABLE public.tax_profiles DROP COLUMN IF EXISTS archived_at',
            'ALTER TABLE public.tax_profiles DROP COLUMN IF EXISTS period_end',
            'ALTER TABLE public.tax_profiles DROP COLUMN IF EXISTS period_start',
            'ALTER TABLE public.tax_profiles DROP COLUMN IF EXISTS name',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
