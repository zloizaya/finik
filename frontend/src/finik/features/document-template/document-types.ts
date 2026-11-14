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

import type { DocumentTemplateType } from '../../entities/document-template';

/**
 * Виды документов в порядке отображения. Подписи используются фильтром таблицы,
 * формой шаблона и справочником плейсхолдеров — список один на все три места.
 */
export const DOCUMENT_TYPES: { value: DocumentTemplateType; content: string }[] = [
  { value: 'invoice', content: 'Счёт' },
  { value: 'act', content: 'Акт' },
  { value: 'contract', content: 'Договор' },
  { value: 'vat-invoice', content: 'Счёт-фактура' },
  { value: 'dividend-decision', content: 'Решение о дивидендах' },
  { value: 'reconciliation-statement', content: 'Акт сверки' },
  { value: 'upd', content: 'УПД' },
  { value: 'torg12', content: 'ТОРГ-12' },
  { value: 'ttn', content: 'ТТН' },
  { value: 'other', content: 'Прочий документ' },
];
