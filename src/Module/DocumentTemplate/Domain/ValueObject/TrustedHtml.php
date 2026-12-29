<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\ValueObject;

/**
 * Доверенный HTML-фрагмент, подставляемый в HTML-шаблон без экранирования.
 *
 * Используется только серверным кодом для сгенерированных фрагментов
 * (таблица позиций и т. п.). Пользовательские значения должны оставаться
 * строками и экранируются рендерером.
 */
final readonly class TrustedHtml
{
    public function __construct(public string $html)
    {
    }
}
