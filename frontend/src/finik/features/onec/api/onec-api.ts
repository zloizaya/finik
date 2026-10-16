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

export type OnecExportFormat = 'enterprise-data' | 'client-bank';

export interface OnecExportParams {
  from: string;
  to: string;
  /** Типы данных для EnterpriseData, через запятую (counterparties,invoices,payments). */
  types?: string;
}

export interface OnecExportResult {
  filename: string;
  format: OnecExportFormat;
}

/**
 * GET /1c/export/enterprise-data | /1c/export/client-bank — скачивание файла выгрузки в 1С.
 * Ответ — «сырой» файл (XML или текст) с Content-Disposition; тело сохраняется в браузере.
 */
export function useOnecExportMutation() {
  return useMutation({
    mutationFn: async ({
      format,
      params,
    }: {
      format: OnecExportFormat;
      params: OnecExportParams;
    }): Promise<OnecExportResult> => {
      const path =
        format === 'enterprise-data' ? '/1c/export/enterprise-data' : '/1c/export/client-bank';
      const query: Record<string, string> = { from: params.from, to: params.to };
      if (format === 'enterprise-data' && params.types) {
        query.types = params.types;
      }
      const { blob, filename } = await apiDownload(path, query, {
        fallbackFilename:
          format === 'enterprise-data' ? 'enterprise-data.xml' : 'client-bank.txt',
      });
      triggerBlobDownload(blob, filename);
      return { filename, format };
    },
    onSuccess: ({ filename }) => {
      notifySuccess('Файл выгрузки скачан', filename);
    },
    onError: (error) => {
      notifyError('Не удалось выполнить выгрузку', error.message);
    },
  });
}
