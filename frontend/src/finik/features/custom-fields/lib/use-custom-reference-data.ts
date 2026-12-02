/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo } from 'react';
import type {
  CustomField,
  CustomFieldReferenceTarget,
} from '../../../entities/custom-field';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { useContractsQuery } from '../../contracts/api/contracts-api';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { useProjectNameMap, useProjectsQuery } from '../../projects/api/projects-api';
import { useLegalEntitiesQuery } from '../../legal-entity/api/legal-entity-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import type { User } from '../../../entities/user';

export interface ReferenceOption {
  value: string;
  label: string;
}

export interface CustomReferenceData {
  optionsFor: (target: CustomFieldReferenceTarget | null) => ReferenceOption[];
  resolveReference: (
    target: CustomFieldReferenceTarget,
    id: number,
  ) => string | null;
  loading: boolean;
}

function userName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => typeof part === 'string' && part.trim() !== '')
    .join(' ')
    .trim();
  return name === '' ? user.email : name;
}

/**
 * Справочники для reference-полей пользовательских полей.
 *
 * Набор запросов зависит только от целей, реально используемых определениями.
 * Недоступные по модулю/правам справочники не запрашиваются, а выбранный id
 * показывается безопасным фолбэком `#id`.
 */
export function useCustomReferenceData(
  fields: readonly CustomField[],
  values?: Record<string, unknown> | null,
): CustomReferenceData {
  const targets = useMemo(
    () =>
      new Set(
        fields
          .filter((field) => field.type === 'reference' && field.referenceTarget !== null)
          .map((field) => field.referenceTarget as CustomFieldReferenceTarget),
      ),
    [fields],
  );

  const canPickUsers = useAuthStore((state) => state.grants.users === true);
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const projectEnabled = useModuleEnabled('project');
  const contractEnabled = useModuleEnabled('contract');
  const legalEntityEnabled = useModuleEnabled('legal-entity');

  const usersQuery = useUsersQuery(canPickUsers && targets.has('user'));
  const counterpartiesQuery = useCounterpartiesQuery(
    { perPage: 200 },
    counterpartyEnabled && targets.has('counterparty'),
  );
  const projectsQuery = useProjectsQuery(
    { perPage: 200 },
    { enabled: projectEnabled && targets.has('project') },
  );
  const contractsQuery = useContractsQuery(
    {
      status: null,
      expiringDays: null,
      perPage: 200,
    },
    contractEnabled && targets.has('contract'),
  );
  const legalEntitiesQuery = useLegalEntitiesQuery(
    { perPage: 200 },
    { enabled: legalEntityEnabled && targets.has('legal_entity') },
  );

  const projectIds = useMemo(() => {
    const ids = new Set((projectsQuery.data?.items ?? []).map((project) => project.id));
    for (const field of fields) {
      if (field.type !== 'reference' || field.referenceTarget !== 'project') continue;
      const id = Number(values?.[field.code]);
      if (Number.isInteger(id) && id > 0) ids.add(id);
    }
    return [...ids];
  }, [projectsQuery.data, fields, values]);
  const projectNames = useProjectNameMap(projectIds, projectEnabled && targets.has('project'));

  return useMemo(() => {
    const userOptions: ReferenceOption[] = (usersQuery.data ?? [])
      .map((user) => {
        const id = Number(user.userId);
        return Number.isInteger(id) && id > 0
          ? { value: String(id), label: userName(user) }
          : null;
      })
      .filter((option): option is ReferenceOption => option !== null);

    const counterpartyOptions: ReferenceOption[] = (counterpartiesQuery.data?.items ?? []).map(
      (counterparty) => ({ value: String(counterparty.id), label: counterparty.name }),
    );
    const projectOptions: ReferenceOption[] = (projectsQuery.data?.items ?? []).map((project) => ({
      value: String(project.id),
      label: project.name,
    }));
    const contractOptions: ReferenceOption[] = (contractsQuery.data?.items ?? []).map(
      (contract) => ({ value: String(contract.id), label: `№ ${contract.number}` }),
    );
    const legalEntityOptions: ReferenceOption[] = (legalEntitiesQuery.data?.items ?? []).map(
      (entity) => ({ value: String(entity.id), label: entity.name }),
    );

    const optionsByTarget: Record<CustomFieldReferenceTarget, ReferenceOption[]> = {
      user: userOptions,
      counterparty: counterpartyOptions,
      project: projectOptions,
      contract: contractOptions,
      legal_entity: legalEntityOptions,
    };

    const resolveReference = (
      target: CustomFieldReferenceTarget,
      id: number,
    ): string | null => {
      if (target === 'project') {
        return projectNames.get(id) ?? null;
      }
      return optionsByTarget[target].find((option) => option.value === String(id))?.label ?? null;
    };

    return {
      optionsFor: (target) => (target ? optionsByTarget[target] : []),
      resolveReference,
      loading:
        usersQuery.isLoading ||
        counterpartiesQuery.isLoading ||
        projectsQuery.isLoading ||
        contractsQuery.isLoading ||
        legalEntitiesQuery.isLoading,
    };
  }, [
    usersQuery.data,
    usersQuery.isLoading,
    counterpartiesQuery.data,
    counterpartiesQuery.isLoading,
    projectsQuery.data,
    projectsQuery.isLoading,
    contractsQuery.data,
    contractsQuery.isLoading,
    legalEntitiesQuery.data,
    legalEntitiesQuery.isLoading,
    projectNames,
  ]);
}
