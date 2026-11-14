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
import { notifyError, notifySuccess, notifyTemplateRequired } from '../../../shared/lib/toasts';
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
  /** Дата среза для `dividend-decision`. */
  asOf?: string;
}

type PdfDownloadResult = 'downloaded' | 'cancelled' | 'template-required';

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

function fallbackName(kind: PdfDocumentKind, id?: number, number?: string | null, asOf?: string): string {
  if (kind === 'dividend-decision') {
    return `dividend_decision${asOf ? `_${asOf}` : ''}.pdf`;
  }
  const label = number ? number : String(id);
  return `${kind === 'act' ? 'act' : kind}_${label}.pdf`;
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
  asOf: string | undefined,
  templateId?: number,
): Promise<void> {
  const params: Record<string, string> = {};
  if (asOf) params.asOf = asOf;
  if (templateId) params.templateId = String(templateId);

  const { blob, filename } = await apiDownload(pdfPath(kind, id), params, {
    fallbackFilename: fallbackName(kind, id, number, asOf),
  });
  triggerBlobDownload(blob, filename);
}

/** GET PDF endpoints + выбор шаблона при структурированном ответе 422. */
export function useDownloadPdfMutation() {
  const requestSelection = usePdfTemplateDialogStore((state) => state.requestSelection);

  return useMutation({
    mutationFn: async ({ kind, id, number, asOf }: PdfDownloadInput): Promise<PdfDownloadResult> => {
      try {
        await downloadPdf(kind, id, number, asOf);
        return 'downloaded';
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
          return 'template-required';
        }

        const templateId = await requestSelection(details);
        if (templateId === null) return 'cancelled';

        await downloadPdf(kind, id, number, asOf, templateId);
        return 'downloaded';
      }
    },
    onSuccess: (result, variables) => {
      if (result === 'downloaded') notifySuccess(`${label(variables.kind)}: PDF скачан`);
    },
    onError: (error) => {
      notifyError(error instanceof Error ? error.message : 'Не удалось скачать PDF.');
    },
  });
}
