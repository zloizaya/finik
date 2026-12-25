import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';

export interface StaffPosition {
  id: number;
  name: string;
  code: string;
  departmentId: number | null;
  departmentName: string | null;
  salaryMinKopecks: number;
  salaryMaxKopecks: number;
  rate: string;
  status: 'active' | 'archived';
  statusLabel: string;
  sortOrder: number;
}

export interface StaffPositionPayload {
  name?: string;
  code?: string;
  departmentId?: number | null;
  salaryMinKopecks?: number;
  salaryMaxKopecks?: number;
  rate?: string;
  status?: 'active' | 'archived';
  sortOrder?: number;
}

export interface StaffUnit {
  id: number;
  positionId: number;
  positionName: string | null;
  departmentId: number | null;
  employeeId: number | null;
  employeeName: string | null;
  rate: string;
  salaryKopecks: number;
  startDate: string;
  endDate: string | null;
  isActive: boolean;
}

export interface StaffUnitPayload {
  positionId?: number;
  employeeId?: number | null;
  rate?: string;
  salaryKopecks?: number;
  startDate?: string;
  endDate?: string | null;
}

export interface StaffingCoverageRow {
  positionId: number;
  name: string;
  code: string;
  departmentId: number | null;
  departmentName: string | null;
  units: number;
  occupied: number;
  vacant: number;
  occupiedRate: string;
  vacantRate: string;
}

export interface StaffingCoverage {
  asOf: string;
  departmentId: number | null;
  positions: StaffingCoverageRow[];
  totals: { units: number; occupied: number; vacant: number; occupiedRate: string; vacantRate: string };
}

const KEYS = {
  positions: ['staff-positions'] as const,
  units: ['staff-units'] as const,
  coverage: ['staffing-coverage'] as const,
};

function invalidate(client: ReturnType<typeof useQueryClient>) {
  void client.invalidateQueries({ queryKey: KEYS.positions });
  void client.invalidateQueries({ queryKey: KEYS.units });
  void client.invalidateQueries({ queryKey: KEYS.coverage });
}

export function useStaffPositionsQuery(enabled = true) {
  return useQuery({
    queryKey: KEYS.positions,
    queryFn: () => apiRequest<StaffPosition[]>('/staff-positions'),
    enabled,
  });
}

export function useStaffUnitsQuery(filters: { employeeId?: number; positionId?: number } = {}, enabled = true) {
  return useQuery({
    queryKey: [...KEYS.units, filters.employeeId ?? null, filters.positionId ?? null] as const,
    queryFn: () => apiRequest<StaffUnit[]>('/staff-units', { params: filters }),
    enabled,
  });
}

export function useStaffingCoverageQuery(departmentId?: number | null, enabled = true) {
  return useQuery({
    queryKey: [...KEYS.coverage, departmentId ?? null] as const,
    queryFn: () => apiRequest<StaffingCoverage>('/staffing/coverage', { params: departmentId ? { departmentId } : {} }),
    enabled,
  });
}

export function useCreateStaffPositionMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: StaffPositionPayload) => apiRequest<StaffPosition>('/staff-positions', { method: 'POST', body: payload }),
    onSuccess: () => invalidate(client),
  });
}

export function useUpdateStaffPositionMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: StaffPositionPayload }) =>
      apiRequest<StaffPosition>(`/staff-positions/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidate(client),
  });
}

export function useDeleteStaffPositionMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<{ deleted: boolean }>(`/staff-positions/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate(client),
  });
}

export function useCreateStaffUnitMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: StaffUnitPayload) => apiRequest<StaffUnit>('/staff-units', { method: 'POST', body: payload }),
    onSuccess: () => invalidate(client),
  });
}

export function useUpdateStaffUnitMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: StaffUnitPayload }) =>
      apiRequest<StaffUnit>(`/staff-units/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidate(client),
  });
}

export function useDeleteStaffUnitMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<{ deleted: boolean }>(`/staff-units/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidate(client),
  });
}

export function useReleaseStaffUnitMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, endDate }: { id: number; endDate?: string }) =>
      apiRequest<StaffUnit>(`/staff-units/${id}/release`, { method: 'POST', body: endDate ? { endDate } : {} }),
    onSuccess: () => invalidate(client),
  });
}
