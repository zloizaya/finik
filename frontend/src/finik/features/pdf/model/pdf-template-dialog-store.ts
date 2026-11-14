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

import { create } from 'zustand';

export interface PdfTemplateOption {
  id: number;
  name: string;
  documentType: string;
  documentTypeLabel?: string;
  isActive: boolean;
}

export interface PdfTemplateDetails {
  documentType: string;
  message: string;
  templates: PdfTemplateOption[];
  templatesUrl: string;
}

interface PendingSelection extends PdfTemplateDetails {
  resolve: (templateId: number | null) => void;
}

interface PdfTemplateDialogState {
  pending: PendingSelection | null;
  requestSelection: (details: PdfTemplateDetails) => Promise<number | null>;
  chooseTemplate: (templateId: number) => void;
  cancelSelection: () => void;
}

/**
 * A single global template picker shared by all PDF download buttons.
 * `requestSelection` returns the chosen template id or null when cancelled.
 */
export const usePdfTemplateDialogStore = create<PdfTemplateDialogState>((set, get) => ({
  pending: null,
  requestSelection: (details) =>
    new Promise((resolve) => {
      const previous = get().pending;
      if (previous) previous.resolve(null);
      set({ pending: { ...details, resolve } });
    }),
  chooseTemplate: (templateId) => {
    const pending = get().pending;
    if (pending) pending.resolve(templateId);
    set({ pending: null });
  },
  cancelSelection: () => {
    const pending = get().pending;
    if (pending) pending.resolve(null);
    set({ pending: null });
  },
}));
