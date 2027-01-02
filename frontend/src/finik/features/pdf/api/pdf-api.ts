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

import { useMutation } from '@tanstack/react-query';
import { ApiError, apiDownload } from '../../../shared/api/http-client';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { formatDateRu } from '../../../shared/lib/date';
import { notifyError, notifySuccess, notifySuccessLink, notifyTemplateRequired } from '../../../shared/lib/toasts';
import {
  usePdfTemplateDialogStore,
  type PdfTemplateDetails,
  type PdfTemplateOption,
} from '../model/pdf-template-dialog-store';

export type PdfDocumentKind =
  | 'invoice'
  | 'act'
  | 'contract'
  | 'vat-invoice'
  | 'dividend-decision'
  | 'document';

interface PdfDownloadInput {
  kind: PdfDocumentKind;
  /** Document id; не нужен для `dividend-decision` (глобальный отчёт). */
  id?: number;
  /** Document number used for the fallback filename. */
  number?: string | null;
  /** Document date (`Y-m-d`) used for the fallback filename. */
  date?: string | null;
  /** Optional display name for the fallback filename (e.g. document kind). */
  name?: string | null;
  /** Дата среза для `dividend-decision`. */
  asOf?: string;
  /** Ссылка на связанные документы в успешном тосте. */
  successLink?: { label: string; href: string };
  /** Человекочитаемое название вида для тоста; по умолчанию — по kind. */
  successLabel?: string;
}

type PdfDownloadResult = 'downloaded' | 'cancelled' | 'template-required';

interface PdfDownloadOutcome {
  result: PdfDownloadResult;
  filename?: string;
}

function pdfPath(kind: PdfDocumentKind, id?: number): string {
  if (kind === 'dividend-decision') return '/reports/dividend-decision/pdf';
  if (kind === 'document') return `/documents/${id}/pdf`;
  return kind === 'invoice'
    ? `/invoices/${id}/pdf`
    : kind === 'act'
      ? `/invoices/${id}/act/pdf`
      : kind === 'contract'
        ? `/contracts/${id}/pdf`
        : `/vat-invoices/${id}/pdf`;
}

export function fallbackName(
  kind: PdfDocumentKind,
  id?: number,
  number?: string | null,
  date?: string | null,
  name?: string | null,
  asOf?: string,
): string {
  const documentName =
    name?.trim() ||
    (kind === 'invoice'
      ? 'Счет'
      : kind === 'act'
        ? 'Акт'
        : kind === 'contract'
          ? 'Договор'
          : kind === 'document'
            ? 'Документ'
            : kind === 'dividend-decision'
              ? 'Решение о дивидендах'
              : 'Счет-фактура');
  const parts = [documentName];
  const normalizedNumber = number?.trim();
  if (normalizedNumber) parts.push(normalizedNumber);
  if (kind === 'dividend-decision') {
    if (asOf) parts.push('от', formatDateRu(asOf));
  } else if (date) {
    parts.push('от', formatDateRu(date));
  }
  const raw = Array.from(parts.join(' '))
    .map((char) => {
      const code = char.charCodeAt(0);
      return code < 32 || code === 127 || '\\/:*?"<>|'.includes(char) ? '-' : char;
    })
    .join('')
    .replace(/\s+/g, ' ')
    .trim();
  return `${raw || documentName}.pdf`;
}

function label(kind: PdfDocumentKind): string {
  return kind === 'invoice'
    ? 'Счёт'
    : kind === 'act'
      ? 'Акт'
      : kind === 'contract'
        ? 'Договор'
        : kind === 'dividend-decision'
          ? 'Решение о дивидендах'
          : kind === 'document'
            ? 'Документ'
            : 'Счёт-фактура';
}

function parseTemplateDetails(error: ApiError): PdfTemplateDetails | null {
  const raw = error.details.availableTemplates;
  if (!Array.isArray(raw)) return null;

  const templates: PdfTemplateOption[] = [];
  for (const item of raw) {
    if (!item || typeof item !== 'object') continue;
    const record = item as Record<string, unknown>;
    const id = Number(record.id);
    if (!Number.isInteger(id) || id <= 0) continue;
    templates.push({
      id,
      name: typeof record.name === 'string' ? record.name : `Шаблон #${id}`,
      documentType: typeof record.documentType === 'string' ? record.documentType : '',
      documentTypeLabel:
        typeof record.documentTypeLabel === 'string' ? record.documentTypeLabel : undefined,
      isActive: record.isActive === true,
    });
  }

  return {
    documentType: typeof error.details.documentType === 'string' ? error.details.documentType : '',
    message: error.message,
    templates,
    templatesUrl:
      typeof error.details.templatesUrl === 'string'
        ? error.details.templatesUrl
        : '#/settings?tab=templates',
  };
}

async function downloadPdf(
  kind: PdfDocumentKind,
  id: number | undefined,
  number: string | null | undefined,
  date: string | null | undefined,
  name: string | null | undefined,
  asOf: string | undefined,
  templateId?: number,
): Promise<string> {
  const params: Record<string, string> = {};
  if (asOf) params.asOf = asOf;
  if (templateId) params.templateId = String(templateId);

  const { blob, filename } = await apiDownload(pdfPath(kind, id), params, {
    fallbackFilename: fallbackName(kind, id, number, date, name, asOf),
  });
  triggerBlobDownload(blob, filename);
  return filename;
}

/** GET PDF endpoints + выбор шаблона при структурированном ответе 422. */
export function useDownloadPdfMutation() {
  const requestSelection = usePdfTemplateDialogStore((state) => state.requestSelection);

  return useMutation({
    mutationFn: async ({
      kind,
      id,
      number,
      date,
      name,
      asOf,
    }: PdfDownloadInput): Promise<PdfDownloadOutcome> => {
      try {
        const filename = await downloadPdf(kind, id, number, date, name, asOf);
        return { result: 'downloaded', filename };
      } catch (error) {
        if (!(error instanceof ApiError) || error.status !== 422) throw error;

        const details = parseTemplateDetails(error);
        if (!details || details.templates.length === 0) {
          notifyTemplateRequired(
            'Шаблон документа не выбран',
            error.message,
            () => {
              window.location.hash = details?.templatesUrl ?? '#/settings?tab=templates';
            },
          );
          return { result: 'template-required' };
        }

        const templateId = await requestSelection(details);
        if (templateId === null) return { result: 'cancelled' };

        const filename = await downloadPdf(kind, id, number, date, name, asOf, templateId);
        return { result: 'downloaded', filename };
      }
    },
    onSuccess: (outcome, variables) => {
      if (outcome.result !== 'downloaded') return;
      const title = `${variables.successLabel ?? label(variables.kind)}: PDF скачан`;
      if (variables.successLink) {
        notifySuccessLink(title, outcome.filename, variables.successLink);
        return;
      }
      notifySuccess(title, outcome.filename);
    },
    onError: (error) => {
      notifyError(error instanceof Error ? error.message : 'Не удалось скачать PDF.');
    },
  });
}
