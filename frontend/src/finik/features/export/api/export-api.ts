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

import { apiDownload } from '../../../shared/api/http-client';
import type { DownloadResult } from '../../../shared/api/http-client';

export type ExportFormat = 'csv' | 'json';

export interface ExportParams {
  from: string;
  to: string;
  format: ExportFormat;
}

/**
 * GET /export?from=&to=&format= — downloads a file (CSV `;` or JSON).
 * The filename comes from the Content-Disposition header.
 */
export function downloadExport({ from, to, format }: ExportParams): Promise<DownloadResult> {
  return apiDownload('/export', { from, to, format });
}
