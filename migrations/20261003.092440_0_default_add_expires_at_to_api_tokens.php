<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultE7147eb58615ebf6b98e1087ac045333 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('api_tokens')
            ->addColumn('expires_at', 'datetime', ['nullable' => true])
            ->update();
    }

    public function down(): void
    {
        $this->table('api_tokens')
            ->dropColumn('expires_at')
            ->update();
    }
}
