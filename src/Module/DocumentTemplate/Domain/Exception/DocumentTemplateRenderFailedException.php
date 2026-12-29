<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\DocumentTemplate\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Активный пользовательский шаблон не удалось превратить в документ.
 *
 * Ошибка не «проглатывается» откатом на встроенный шаблон: молчаливая подмена
 * формы опаснее явной ошибки — документ был бы выдан в чужом бланке. Сообщение
 * содержит название шаблона и причину, чтобы пользователь поправил файл.
 */
#[UserException]
final class DocumentTemplateRenderFailedException extends RuntimeException
{
    public static function forTemplate(string $templateName, string $reason): self
    {
        return new self("Failed to render document from template '{$templateName}': {$reason}");
    }

    /**
     * Низкоуровневая ошибка рендера (битый OOXML, не открылся пакет и т. п.).
     * Название шаблона добавляет вызывающий код — `forTemplate()`.
     */
    public static function fromThrowable(\Throwable $exception): self
    {
        return new self(
            'Failed to render document from custom template: ' . $exception->getMessage(),
            0,
            $exception,
        );
    }

    public static function malformedTemplate(string $reason): self
    {
        return new self('Failed to render document from template: ' . $reason);
    }
}