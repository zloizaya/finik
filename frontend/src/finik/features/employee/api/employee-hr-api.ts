import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';

export type ContractType = 'main' | 'part_time' | 'contractor';
export type ContractStatus = 'draft' | 'active' | 'terminated';
export type HrOrderType = 'hire' | 'transfer' | 'promotion' | 'termination' | 'vacation';
export type HrOrderStatus = 'draft' | 'signed' | 'cancelled';

export interface EmploymentContract {
  id: number;
  employeeId: number;
  number: string;
  type: ContractType;
  typeLabel: string;
  signedAt: string | null;
  startDate: string;
  endDate: string | null;
  position: string;
  salaryKopecks: number;
  probationMonths: number;
  status: ContractStatus;
  statusLabel: string;
  terminationDate: string | null;
  terminationReason: string | null;
  orderId: number | null;
}

export interface ContractAmendment {
  id: number;
  contractId: number;
  number: string;
  date: string;
  changes: Record<string, unknown>;
  reason: string | null;
  orderId: number | null;
}

export interface ContractPayload {
  number?: string;
  type?: ContractType;
  startDate?: string;
  signedAt?: string | null;
  endDate?: string | null;
  position?: string;
  salaryKopecks?: number;
  probationMonths?: number;
  status?: ContractStatus;
  orderId?: number | null;
}

export interface HrOrder {
  id: number;
  employeeId: number;
  employeeName?: string | null;
  type: HrOrderType;
  typeLabel: string;
  number: string;
  date: string;
  payload: Record<string, unknown>;
  status: HrOrderStatus;
  statusLabel: string;
  pdfAttachmentId: number | null;
}

export interface HrOrderPayload {
  type?: HrOrderType;
  number?: string;
  date?: string;
  employeeId?: number;
  payload?: Record<string, unknown>;
}

export interface EmployeeHistoryItem {
  id: number;
  employeeId: number;
  eventType: string;
  eventDate: string;
  fromValue: Record<string, unknown> | null;
  toValue: Record<string, unknown> | null;
  orderId: number | null;
  authorUserId: number | null;
  authorName: string | null;
  createdAt: string;
}

const KEYS = {
  contracts: (employeeId: number) => ['employee-contracts', employeeId] as const,
  amendments: (employeeId: number, contractId: number) => ['employee-contract-amendments', employeeId, contractId] as const,
  orders: (employeeId: number) => ['hr-orders', employeeId] as const,
  history: (employeeId: number) => ['employee-history', employeeId] as const,
};

export function useEmployeeContractsQuery(employeeId: number, enabled = true) {
  return useQuery({
    queryKey: KEYS.contracts(employeeId),
    queryFn: () => apiRequest<EmploymentContract[]>(`/employees/${employeeId}/contracts`),
    enabled: enabled && employeeId > 0,
  });
}

export function useCreateContractMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: ContractPayload) =>
      apiRequest<EmploymentContract>(`/employees/${employeeId}/contracts`, { method: 'POST', body: payload }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: KEYS.contracts(employeeId) });
      void client.invalidateQueries({ queryKey: KEYS.history(employeeId) });
    },
  });
}

export function useUpdateContractMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ contractId, payload }: { contractId: number; payload: ContractPayload }) =>
      apiRequest<EmploymentContract>(`/employees/${employeeId}/contracts/${contractId}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: KEYS.contracts(employeeId) });
    },
  });
}

export function useDeleteContractMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (contractId: number) =>
      apiRequest<{ deleted: boolean }>(`/employees/${employeeId}/contracts/${contractId}`, { method: 'DELETE' }),
    onSuccess: () => void client.invalidateQueries({ queryKey: KEYS.contracts(employeeId) }),
  });
}

export function useActivateContractMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (contractId: number) =>
      apiRequest<EmploymentContract>(`/employees/${employeeId}/contracts/${contractId}/activate`, { method: 'POST', body: {} }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: KEYS.contracts(employeeId) });
      void client.invalidateQueries({ queryKey: KEYS.history(employeeId) });
    },
  });
}

export function useTerminateContractMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ contractId, terminationDate, terminationReason, orderId }: {
      contractId: number; terminationDate: string; terminationReason: string; orderId: number;
    }) => apiRequest<EmploymentContract>(`/employees/${employeeId}/contracts/${contractId}/terminate`, {
      method: 'POST',
      body: { terminationDate, terminationReason, orderId },
    }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: KEYS.contracts(employeeId) });
      void client.invalidateQueries({ queryKey: KEYS.history(employeeId) });
    },
  });
}

export function useContractAmendmentsQuery(employeeId: number, contractId: number, enabled = true) {
  return useQuery({
    queryKey: KEYS.amendments(employeeId, contractId),
    queryFn: () => apiRequest<ContractAmendment[]>(`/employees/${employeeId}/contracts/${contractId}/amendments`),
    enabled: enabled && contractId > 0,
  });
}

export function useCreateAmendmentMutation(employeeId: number, contractId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: { number: string; date: string; changes: Record<string, unknown>; reason?: string | null; orderId?: number | null }) =>
      apiRequest<ContractAmendment>(`/employees/${employeeId}/contracts/${contractId}/amendments`, { method: 'POST', body: payload }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: KEYS.amendments(employeeId, contractId) });
      void client.invalidateQueries({ queryKey: KEYS.history(employeeId) });
    },
  });
}

export function useDeleteAmendmentMutation(employeeId: number, contractId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (amendmentId: number) =>
      apiRequest<{ deleted: boolean }>(`/employees/${employeeId}/contracts/${contractId}/amendments/${amendmentId}`, { method: 'DELETE' }),
    onSuccess: () => void client.invalidateQueries({ queryKey: KEYS.amendments(employeeId, contractId) }),
  });
}

export function useHrOrdersQuery(employeeId: number, enabled = true) {
  return useQuery({
    queryKey: KEYS.orders(employeeId),
    queryFn: async () => {
      const page = await apiRequest<{ items: HrOrder[] }>('/hr-orders', { params: { employeeId, perPage: 200 } });
      return page.items ?? [];
    },
    enabled: enabled && employeeId > 0,
  });
}

export function useCreateHrOrderMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: HrOrderPayload) =>
      apiRequest<HrOrder>('/hr-orders', { method: 'POST', body: { ...payload, employeeId } }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: KEYS.orders(employeeId) });
      void client.invalidateQueries({ queryKey: KEYS.history(employeeId) });
    },
  });
}

export function useSignHrOrderMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (orderId: number) => apiRequest<HrOrder>(`/hr-orders/${orderId}/sign`, { method: 'POST', body: {} }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: KEYS.orders(employeeId) });
      void client.invalidateQueries({ queryKey: KEYS.history(employeeId) });
    },
  });
}

export function useDeleteHrOrderMutation(employeeId: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (orderId: number) => apiRequest<{ deleted: boolean }>(`/hr-orders/${orderId}`, { method: 'DELETE' }),
    onSuccess: () => void client.invalidateQueries({ queryKey: KEYS.orders(employeeId) }),
  });
}

export function useEmployeeHistoryQuery(employeeId: number, enabled = true) {
  return useQuery({
    queryKey: KEYS.history(employeeId),
    queryFn: () => apiRequest<EmployeeHistoryItem[]>(`/employees/${employeeId}/history`),
    enabled: enabled && employeeId > 0,
  });
}
