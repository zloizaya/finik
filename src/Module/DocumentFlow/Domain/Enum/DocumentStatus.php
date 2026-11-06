<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Enum;

enum DocumentStatus: string
{
    case Draft = 'draft';
    case Ready = 'ready';
    case Signed = 'signed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Черновик',
            self::Ready => 'Готов',
            self::Signed => 'Подписан',
            self::Archived => 'В архиве',
        };
    }
}
