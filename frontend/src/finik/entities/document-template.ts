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

/** Вид документа, для которого предназначен шаблон (совпадает с `DocumentType` бэкенда). */
export type DocumentTemplateType =
  | 'invoice'
  | 'act'
  | 'contract'
  | 'vat-invoice'
  | 'dividend-decision'
  | 'reconciliation-statement'
  | 'upd'
  | 'torg12'
  | 'ttn'
  | 'other';

/** Идентификатор шаблона: числовой для пользовательских, строка — для синтетических встроенных. */
export type DocumentTemplateId = number | string;

/** Карточка шаблона документа (ответ `GET /document-templates`). */
export interface DocumentTemplate {
  id: DocumentTemplateId;
  name: string;
  documentType: DocumentTemplateType | string;
  /** Человекочитаемое название вида документа от бэкенда. */
  documentTypeLabel: string;
  fileName: string;
  /** Исходное имя файла встроенного шаблона (если бэкенд его отдаёт). */
  originalName?: string | null;
  /** MIME-тип файла: DOCX, XLSX или `text/html`. */
  mimeType: string;
  /** Размер файла в байтах. */
  size: number;
  isActive: boolean;
  /** Признак встроенного шаблона (поле может отсутствовать в старых ответах API). */
  isBuiltin?: boolean;
  /** Альтернативное имя признака встроенности в ответах API. */
  builtin?: boolean;
  uploadedBy: string;
  /** ISO 8601 (`DATE_ATOM`). */
  createdAt: string;
  updatedAt: string | null;
  downloadUrl: string;
}

/** MIME-тип HTML-шаблона (пользовательского или встроенного). */
export const HTML_TEMPLATE_MIME = 'text/html';

/**
 * Встроенный (системный) шаблон. Флаг может прийти под разными именами в
 * зависимости от версии бэкенда; при отсутствии поля шаблон считается
 * пользовательским (обратная совместимость).
 */
export function isBuiltinTemplate(template: DocumentTemplate): boolean {
  const raw = template as DocumentTemplate & Record<string, unknown>;
  return (
    template.isBuiltin === true ||
    template.builtin === true ||
    raw['is_builtin'] === true ||
    raw['isSystem'] === true ||
    raw['source'] === 'builtin' ||
    raw['source'] === 'system'
  );
}

/** HTML-шаблон определяется по MIME-типу, а при его отсутствии — по расширению. */
export function isHtmlTemplate(
  template: Pick<DocumentTemplate, 'mimeType' | 'fileName'> & {
    originalName?: string | null;
  },
): boolean {
  const mime = (template.mimeType ?? '').trim().toLowerCase();
  if (mime === HTML_TEMPLATE_MIME || mime.startsWith(`${HTML_TEMPLATE_MIME};`)) {
    return true;
  }

  return [template.fileName, template.originalName].some(
    (value) => typeof value === 'string' && /\.html?$/i.test(value.trim()),
  );
}

/** Отображаемое имя файла: `originalName` встроенного шаблона с откатом на `fileName`. */
export function templateFileName(template: DocumentTemplate): string {
  const originalName = template.originalName?.trim();
  if (originalName) return originalName;
  const fileName = template.fileName?.trim();
  return fileName || '—';
}

/** Описание плейсхолдера из справочника `GET /document-templates/placeholders`. */
export interface PlaceholderDefinition {
  /** Ключ без обрамляющих `{{ }}`. */
  key: string;
  label: string;
  description: string;
  example: string;
}

/** Справочник плейсхолдеров, сгруппированный по видам документов. */
export type PlaceholdersCatalog = Record<string, PlaceholderDefinition[]>;

export interface DocumentTemplateFilters {
  documentType?: DocumentTemplateType | null;
  isActive?: boolean | null;
}

/**
 * Ответ загрузки/замены файла шаблона: карточка + предупреждения инспектора.
 * Предупреждения не блокируют сохранение — они показываются пользователю.
 */
export interface TemplateUploadResult {
  template: DocumentTemplate;
  /** Ключи `{{…}}` из файла, которых нет в справочнике вида документа. */
  unknownPlaceholders: string[];
  /** В файле нет ни одного плейсхолдера. */
  withoutPlaceholders: boolean;
}

/** Тело POST /document-templates (multipart, кроме файла — поля). */
export interface CreateDocumentTemplatePayload {
  file: File;
  name: string;
  documentType: DocumentTemplateType;
  isActive?: boolean;
}

/** Тело POST /document-templates/{id}/file (multipart, опциональные поля). */
export interface ReplaceDocumentTemplateFilePayload {
  id: DocumentTemplateId;
  file: File;
  name?: string;
  isActive?: boolean;
}

/** Тело PATCH /document-templates/{id} — только метаданные (замена файла — отдельным POST). */
export interface UpdateDocumentTemplatePayload {
  name?: string;
  documentType?: DocumentTemplateType;
  isActive?: boolean;
}