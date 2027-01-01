<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\DocumentTemplate\Migration;

use Cycle\Migrations\Migration;

use function filesize;

/**
 * Обновляет метаданные размера встроенных HTML-бланков счёта и акта после
 * приведения их к эталонным формам. Содержимое читается из `builtin://…`
 * напрямую, поэтому миграция нужна только для согласованности `size`.
 */
class OrmDefaultRefreshHtmlDocumentTemplateSizes extends Migration
{
    protected const DATABASE = 'default';

    /** @var array<string, string> */
    private const BUILTINS = [
        'builtin://invoice-qr.html' => 'invoice-qr.html',
        'builtin://act.html' => 'act.html',
    ];

    public function up(): void
    {
        foreach (self::BUILTINS as $storagePath => $fileName) {
            $resource = __DIR__ . '/../Resources/defaults/' . $fileName;
            $size = filesize($resource);
            if ($size === false) {
                continue;
            }

            $this->database()->execute(
                <<<'SQL'
                    UPDATE public.document_templates
                    SET size = :size, updated_at = NOW()
                    WHERE storage_path = :storagePath
                SQL,
                [
                    'size' => $size,
                    'storagePath' => $storagePath,
                ],
            );
        }
    }

    public function down(): void
    {
        // Размер — производное метаданные; откат не требуется.
    }
}
