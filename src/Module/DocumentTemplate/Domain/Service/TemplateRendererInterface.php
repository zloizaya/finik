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

namespace App\Module\DocumentTemplate\Domain\Service;

/**
 * Отрисовка документа по пользовательскому шаблону.
 *
 * Реализация подставляет значения в копию файла шаблона (исходник в хранилище
 * не меняется) и отдаёт HTML, который модуль `Pdf` конвертирует в PDF через
 * mPDF. Так модуль шаблонов ничего не знает про mPDF, а модуль `Pdf` —
 * про PhpWord/PhpSpreadsheet.
 */
interface TemplateRendererInterface
{
    /**
     * @param array<string, mixed> $values карта `ключ плейсхолдера → значение`
     *        (для HTML дополнительно поддерживается `TrustedHtml` и булевы условия)
     *
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException
     */
    public function renderToHtml(string $fileContents, string $mimeType, array $values): string;

    /**
     * Отрисовка DOCX-шаблона в готовый DOCX-файл.
     *
     * Принимается только
     * `application/vnd.openxmlformats-officedocument.wordprocessingml.document`.
     * Значения подставляются в копию пакета, исходник не меняется.
     *
     * @param array<string, mixed> $values карта `ключ плейсхолдера → значение`; `items` — строки таблицы
     *
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException
     */
    public function renderToDocx(string $fileContents, string $mimeType, array $values): string;
}