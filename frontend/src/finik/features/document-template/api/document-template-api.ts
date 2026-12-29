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

'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiDownload, apiRequest, apiUpload } from '../../../shared/api/http-client';
import { fetchAllPages, withPagination } from '../../../shared/api/pagination';
import type { PaginatedResponse } from '../../../shared/api/pagination';
import type { PageParams } from '../../../shared/api/query-keys';
import { qk } from '../../../shared/api/query-keys';
import type {
  CreateDocumentTemplatePayload,
  DocumentTemplate,
  DocumentTemplateFilters,
  DocumentTemplateId,
  DocumentTemplateType,
  PlaceholdersCatalog,
  ReplaceDocumentTemplateFilePayload,
  TemplateUploadResult,
  UpdateDocumentTemplatePayload,
} from '../../../entities/document-template';

/**
 * Бэкенд отдаёт `id` строкой (совместимость с RBAC) — числовые id приводим
 * к number, а нечисловые (например, синтетические встроенные) сохраняем строкой.
 */
function documentTemplateFromApi(raw: DocumentTemplate & { id: string | number }): DocumentTemplate {
  if (typeof raw.id === 'number') return raw;
  const trimmed = raw.id.trim();
  if (/^-?\d+$/.test(trimmed)) {
    const numeric = Number(trimmed);
    if (Number.isSafeInteger(numeric)) {
      return { ...raw, id: numeric };
    }
  }
  return { ...raw, id: raw.id };
}

/** GET /document-templates — страница шаблонов с фильтрами по виду документа и активности. */
export function useDocumentTemplatesQuery(
  filters: DocumentTemplateFilters,
  page?: PageParams,
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.documentTemplates({ ...filters, ...(page ?? {}) }),
    queryFn: async () => {
      const result = await apiRequest<PaginatedResponse<DocumentTemplate & { id: string | number }>>(
        '/document-templates',
        {
          params: withPagination(
            {
              documentType: filters.documentType ?? undefined,
              isActive: filters.isActive ?? undefined,
            },
            page?.page,
            page?.perPage,
          ),
        },
      );
      return { ...result, items: result.items.map(documentTemplateFromApi) };
    },
    enabled: options.enabled ?? true,
  });
}

/**
 * GET /document-templates — все страницы для текущего вида/активности.
 *
 * Бэкенд не поддерживает поиск и сортировку, поэтому вкладка настроек грузит
 * полный отфильтрованный список (страницами по 200) и фильтрует/сортирует его
 * на клиенте. Ключ начинается с `document-templates`, поэтому существующие
 * мутации инвалидируют и этот запрос.
 */
export function useAllDocumentTemplatesQuery(
  filters: DocumentTemplateFilters,
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.documentTemplates({
      documentType: filters.documentType ?? null,
      isActive: filters.isActive ?? null,
      allPages: true,
    }),
    queryFn: async () => {
      const rows = await fetchAllPages<DocumentTemplate & { id: string | number }>(
        '/document-templates',
        {
          documentType: filters.documentType ?? undefined,
          isActive: filters.isActive ?? undefined,
        },
      );
      return rows.map(documentTemplateFromApi);
    },
    enabled: options.enabled ?? true,
  });
}

/** GET /document-templates/{id}. */
export function useDocumentTemplateQuery(id: DocumentTemplateId | null) {
  return useQuery({
    queryKey: qk.documentTemplate(id ?? 0),
    queryFn: async () =>
      documentTemplateFromApi(
        await apiRequest<DocumentTemplate & { id: string | number }>(`/document-templates/${id}`),
      ),
    enabled: id !== null,
  });
}

/**
 * GET /document-templates/placeholders — справочник ключей для формы шаблона.
 * Ответ сгруппирован по видам документов, без `documentType` — по всем сразу.
 */
export function useDocumentTemplatePlaceholdersQuery(documentType?: DocumentTemplateType | null) {
  return useQuery({
    queryKey: qk.documentTemplatePlaceholders(documentType ?? null),
    queryFn: () =>
      apiRequest<PlaceholdersCatalog>('/document-templates/placeholders', {
        params: { documentType: documentType ?? undefined },
      }),
    staleTime: 5 * 60_000,
  });
}

/** POST /document-templates — загрузка нового шаблона (multipart). */
export function useCreateDocumentTemplateMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: CreateDocumentTemplatePayload): Promise<TemplateUploadResult> => {
      const form = new FormData();
      form.append('file', payload.file);
      form.append('name', payload.name);
      form.append('documentType', payload.documentType);
      form.append('isActive', payload.isActive === false ? '0' : '1');
      const result = await apiUpload<TemplateUploadResult>('/document-templates', form);
      return { ...result, template: documentTemplateFromApi(result.template) };
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.documentTemplatesAll });
    },
  });
}

/** POST /document-templates/{id}/file — замена файла шаблона (multipart). */
export function useReplaceDocumentTemplateFileMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: ReplaceDocumentTemplateFilePayload): Promise<TemplateUploadResult> => {
      const form = new FormData();
      form.append('file', payload.file);
      if (payload.name !== undefined) form.append('name', payload.name);
      if (payload.isActive !== undefined) form.append('isActive', payload.isActive ? '1' : '0');
      const result = await apiUpload<TemplateUploadResult>(
        `/document-templates/${payload.id}/file`,
        form,
      );
      return { ...result, template: documentTemplateFromApi(result.template) };
    },
    onSuccess: (_result, payload) => {
      void queryClient.invalidateQueries({ queryKey: qk.documentTemplatesAll });
      void queryClient.invalidateQueries({ queryKey: qk.documentTemplate(payload.id) });
    },
  });
}

/** PATCH /document-templates/{id} — только метаданные (имя, вид документа, активность). */
export function useUpdateDocumentTemplateMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      id,
      payload,
    }: {
      id: DocumentTemplateId;
      payload: UpdateDocumentTemplatePayload;
    }): Promise<DocumentTemplate> =>
      documentTemplateFromApi(
        await apiRequest<DocumentTemplate & { id: string | number }>(`/document-templates/${id}`, {
          method: 'PATCH',
          body: payload,
        }),
      ),
    onSuccess: (_result, payload) => {
      void queryClient.invalidateQueries({ queryKey: qk.documentTemplatesAll });
      void queryClient.invalidateQueries({ queryKey: qk.documentTemplate(payload.id) });
    },
  });
}

/** DELETE /document-templates/{id}. */
export function useDeleteDocumentTemplateMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: DocumentTemplateId) =>
      apiRequest<{ deleted: boolean }>(`/document-templates/${id}`, { method: 'DELETE' }),
    onSuccess: (_result, id) => {
      void queryClient.invalidateQueries({ queryKey: qk.documentTemplatesAll });
      void queryClient.removeQueries({ queryKey: qk.documentTemplate(id) });
    },
  });
}

/** GET /document-templates/{id}/download — скачивание исходного файла шаблона. */
export function useDownloadDocumentTemplateMutation() {
  return useMutation({
    mutationFn: (template: DocumentTemplate) =>
      apiDownload(`/document-templates/${template.id}/download`, {}, {
        fallbackFilename: template.fileName,
      }),
  });
}