<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\Service;

use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\ValueObject\BuiltinTemplateDefinition;

/**
 * Реестр встроенных HTML-бланков, поставляемых в
 * `Resources/defaults`. Пути `builtin://…` резолвит хранилище шаблонов.
 */
final class BuiltinTemplateRegistry
{
    public const INVOICE_PATH = 'builtin://invoice-qr.html';

    public const ACT_PATH = 'builtin://act.html';

    /**
     * @return list<BuiltinTemplateDefinition>
     */
    public static function all(): array
    {
        return [
            new BuiltinTemplateDefinition(
                DocumentType::INVOICE,
                'Счёт на оплату (встроенный, QR)',
                'invoice-qr.html',
                self::INVOICE_PATH,
                'text/html',
            ),
            new BuiltinTemplateDefinition(
                DocumentType::ACT,
                'Акт выполненных работ (встроенный)',
                'act.html',
                self::ACT_PATH,
                'text/html',
            ),
        ];
    }
}
