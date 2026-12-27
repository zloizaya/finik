import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';

export interface EducationItem { id: number; employeeId: number; level: string; institution: string; faculty: string | null; specialty: string | null; graduationYear: number; documentNumber: string | null; fileAttachmentId: number | null; }
export interface CertificationItem { id: number; employeeId: number; name: string; issuer: string; issuedAt: string; expiresAt: string | null; number: string | null; fileAttachmentId: number | null; }
export interface MilitaryItem { id?: number; employeeId?: number; rank: string | null; category: string | null; vus: string | null; registrationType: string | null; commissionDate: string | null; unfitReason: string | null; fileAttachmentId: number | null; }
export interface ConsentItem { id: number; employeeId: number; type: string; signedAt: string; expiresAt: string | null; revokedAt: string | null; fileAttachmentId: number | null; }
export interface ContactItem { id: number; employeeId: number; type: string; name: string; relation: string | null; phone: string; email: string | null; isPrimary: boolean; }

const keys = {
  education: (id: number) => ['employee-education', id] as const,
  certifications: (id: number) => ['employee-certifications', id] as const,
  military: (id: number) => ['employee-military', id] as const,
  consents: (id: number) => ['employee-consents', id] as const,
  contacts: (id: number) => ['employee-contacts', id] as const,
};

export function useEmployeeEducationQuery(employeeId: number, enabled = true) {
  return useQuery({ queryKey: keys.education(employeeId), queryFn: () => apiRequest<EducationItem[]>(`/employees/${employeeId}/education`), enabled: enabled && employeeId > 0 });
}
export function useCreateEducationMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (body: Record<string, unknown>) => apiRequest<EducationItem>(`/employees/${employeeId}/education`, { method: 'POST', body }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.education(employeeId) }) });
}
export function useDeleteEducationMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (id: number) => apiRequest(`/employees/${employeeId}/education/${id}`, { method: 'DELETE' }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.education(employeeId) }) });
}
export function useEmployeeCertificationsQuery(employeeId: number, enabled = true) {
  return useQuery({ queryKey: keys.certifications(employeeId), queryFn: () => apiRequest<CertificationItem[]>(`/employees/${employeeId}/certifications`), enabled: enabled && employeeId > 0 });
}
export function useCreateCertificationMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (body: Record<string, unknown>) => apiRequest<CertificationItem>(`/employees/${employeeId}/certifications`, { method: 'POST', body }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.certifications(employeeId) }) });
}
export function useDeleteCertificationMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (id: number) => apiRequest(`/employees/${employeeId}/certifications/${id}`, { method: 'DELETE' }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.certifications(employeeId) }) });
}
export function useEmployeeMilitaryQuery(employeeId: number, enabled = true) {
  return useQuery({ queryKey: keys.military(employeeId), queryFn: () => apiRequest<MilitaryItem | null>(`/employees/${employeeId}/military`), enabled: enabled && employeeId > 0 });
}
export function useSaveMilitaryMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (body: Record<string, unknown>) => apiRequest<MilitaryItem>(`/employees/${employeeId}/military`, { method: 'PUT', body }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.military(employeeId) }) });
}
export function useEmployeeConsentsQuery(employeeId: number, enabled = true) {
  return useQuery({ queryKey: keys.consents(employeeId), queryFn: () => apiRequest<ConsentItem[]>(`/employees/${employeeId}/consents`), enabled: enabled && employeeId > 0 });
}
export function useCreateConsentMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (body: Record<string, unknown>) => apiRequest<ConsentItem>(`/employees/${employeeId}/consents`, { method: 'POST', body }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.consents(employeeId) }) });
}
export function useRevokeConsentMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (id: number) => apiRequest<ConsentItem>(`/employees/${employeeId}/consents/${id}/revoke`, { method: 'POST', body: {} }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.consents(employeeId) }) });
}
export function useEmployeeContactsQuery(employeeId: number, enabled = true) {
  return useQuery({ queryKey: keys.contacts(employeeId), queryFn: () => apiRequest<ContactItem[]>(`/employees/${employeeId}/contacts`), enabled: enabled && employeeId > 0 });
}
export function useCreateContactMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (body: Record<string, unknown>) => apiRequest<ContactItem>(`/employees/${employeeId}/contacts`, { method: 'POST', body }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.contacts(employeeId) }) });
}
export function useDeleteContactMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: (id: number) => apiRequest(`/employees/${employeeId}/contacts/${id}`, { method: 'DELETE' }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.contacts(employeeId) }) });
}
export function useUpdateContactMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({ mutationFn: ({ id, body }: { id: number; body: Record<string, unknown> }) => apiRequest<ContactItem>(`/employees/${employeeId}/contacts/${id}`, { method: 'PATCH', body }), onSuccess: () => void client.invalidateQueries({ queryKey: keys.contacts(employeeId) }) });
}
