import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';

export interface EmployeeDocumentKind {
  id: number;
  code: string;
  name: string;
  requiresExpiry: boolean;
  sort: number;
  isActive: boolean;
}

export interface EmployeeDocument {
  id: number;
  employeeId: number;
  employeeName?: string;
  kindId: number;
  kindCode?: string;
  kindName?: string;
  series: string | null;
  number: string;
  issuedAt: string | null;
  issuedBy: string | null;
  expiresAt: string | null;
  fileAttachmentId: number | null;
  status: 'active' | 'archived';
  comment: string | null;
  daysLeft?: number | null;
}

export interface EmployeeDocumentPayload {
  kindId: number;
  number: string;
  series?: string | null;
  issuedAt?: string | null;
  issuedBy?: string | null;
  expiresAt?: string | null;
  fileAttachmentId?: number | null;
  status?: 'active' | 'archived';
  comment?: string | null;
}

const KEYS = {
  kinds: ['employee-document-kinds'] as const,
  documents: (employeeId: number) => ['employee-documents', employeeId] as const,
  expiring: (days: number) => ['employee-documents-expiring', days] as const,
};

export function useEmployeeDocumentKindsQuery() {
  return useQuery({
    queryKey: KEYS.kinds,
    queryFn: async () => {
      const raw = await apiRequest<Array<Partial<EmployeeDocumentKind> & { sort?: number; sortOrder?: number }>>('/employee-document-kinds');
      return raw.map((item) => ({
        ...item,
        sort: item.sort ?? item.sortOrder ?? 0,
        requiresExpiry: Boolean(item.requiresExpiry),
        isActive: item.isActive !== false,
      })) as EmployeeDocumentKind[];
    },
  });
}

export function useEmployeeDocumentsQuery(employeeId: number) {
  return useQuery({
    queryKey: KEYS.documents(employeeId),
    queryFn: async () => {
      const raw = await apiRequest<Array<Partial<EmployeeDocument> & { sortOrder?: number }>>(`/employees/${employeeId}/documents`);
      return raw as EmployeeDocument[];
    },
    enabled: employeeId > 0,
  });
}

export function useExpiringDocumentsQuery(days = 30) {
  return useQuery({
    queryKey: KEYS.expiring(days),
    queryFn: async () => apiRequest<EmployeeDocument[]>('/employees/documents/expiring', { params: { days } }),
  });
}

export function useCreateEmployeeDocumentMutation(employeeId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: EmployeeDocumentPayload) =>
      apiRequest<EmployeeDocument>(`/employees/${employeeId}/documents`, { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: KEYS.documents(employeeId) });
      void queryClient.invalidateQueries({ queryKey: ['employee-documents-expiring'] });
    },
  });
}

export function useUpdateEmployeeDocumentMutation(employeeId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ docId, payload }: { docId: number; payload: Partial<EmployeeDocumentPayload> }) =>
      apiRequest<EmployeeDocument>(`/employees/${employeeId}/documents/${docId}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: KEYS.documents(employeeId) });
      void queryClient.invalidateQueries({ queryKey: ['employee-documents-expiring'] });
    },
  });
}

export function useDeleteEmployeeDocumentMutation(employeeId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (docId: number) =>
      apiRequest<{ deleted: boolean }>(`/employees/${employeeId}/documents/${docId}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: KEYS.documents(employeeId) });
      void queryClient.invalidateQueries({ queryKey: ['employee-documents-expiring'] });
    },
  });
}
