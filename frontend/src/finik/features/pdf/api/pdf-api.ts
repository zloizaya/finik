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
import { apiDownload } from '../../../shared/api/http-client';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';

export type PdfDocumentKind = 'invoice' | 'act' | 'contract' | 'vat-invoice' | 'dividend-decision';

interface PdfDownloadInput {
  kind: PdfDocumentKind;
  /** Document id; не нужен для `dividend-decision` (глобальный отчёт). */
  id?: number;
  /** Document number used for the fallback filename. */
  number?: string | null;
  /** Дата среза для `dividend-decision`. */
  asOf?: string;
}

function pdfPath(kind: PdfDocumentKind, id?: number): string {
  if (kind === 'dividend-decision') return '/reports/dividend-decision/pdf';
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

/** GET PDF endpoints (счёт, акт, договор, счёт-фактура, решение о дивидендах) + сохранение в браузере. */
export function useDownloadPdfMutation() {
  return useMutation({
    mutationFn: async ({ kind, id, number, asOf }: PdfDownloadInput) => {
      const { blob, filename } = await apiDownload(
        pdfPath(kind, id),
        asOf ? { asOf } : {},
        { fallbackFilename: fallbackName(kind, id, number, asOf) },
      );
      return triggerBlobDownload(blob, filename);
    },
    onSuccess: (_result, variables) => {
      const label =
        variables.kind === 'invoice'
          ? 'Счёт'
          : variables.kind === 'act'
            ? 'Акт'
            : variables.kind === 'contract'
              ? 'Договор'
              : variables.kind === 'dividend-decision'
                ? 'Решение о дивидендах'
                : 'Счёт-фактура';
      notifySuccess(`${label}: PDF скачан`);
    },
    onError: (error) => {
      notifyError(error instanceof Error ? error.message : 'Не удалось скачать PDF.');
    },
  });
}
