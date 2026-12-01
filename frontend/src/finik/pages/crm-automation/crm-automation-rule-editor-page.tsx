'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Alert,
  Button,
  Checkbox,
  Dialog,
  Icon,
  Label,
  Select,
  Text,
  TextInput,
} from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import { ArrowLeft, Copy, TrashBin } from '@gravity-ui/icons';
import { ApiError } from '../../shared/api/http-client';
import {
  type AutomationConditionGroup,
  type AutomationMeta,
  type AutomationRule,
  type AutomationRulePayload,
  type AutomationTemplate,
  AUTOMATION_DRAFT_TTL_DAYS,
  automationActionsFromApi,
  automationEntityLabel,
  automationEventsForEntity,
} from '../../entities/crm-automation';
import {
  currentAutomationRuleId,
  hashSearchParams,
  navigate,
  navigateToAutomationRule,
} from '../../app/router';
import { formatDateTimeRu } from '../../shared/lib/date';
import { errorToMessage } from '../../shared/lib/form';
import { hasPermission, PERMISSIONS } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { useAuthStore } from '../../features/auth/model/auth-store';
import {
  useAutomationActionTypesQuery,
  useAutomationDraftQuery,
  useAutomationMetaQuery,
  useAutomationRuleQuery,
  useAutomationRulesQuery,
  useAutomationTemplatesQuery,
  useCreateAutomationRuleMutation,
  useDeleteAutomationDraftMutation,
  useDeleteAutomationRuleMutation,
  useDuplicateAutomationRuleMutation,
  useSetAutomationRuleActiveMutation,
  useUpdateAutomationRuleMutation,
  deleteAutomationDraft,
  saveAutomationDraft,
} from '../../features/crm-automation/api/crm-automation-api';
import {
  conditionsToApi,
  conditionsToEditor,
  createConditionGroup,
  type ConditionValidationError,
  validateConditions,
} from '../../features/crm-automation/lib/conditions';
import { validateActions, validationErrorMap } from '../../features/crm-automation/lib/validation';
import { ActionList } from '../../features/crm-automation/ui/action-list';
import { ConditionBuilder } from '../../features/crm-automation/ui/condition-builder';
import { DryRunPanel } from '../../features/crm-automation/ui/dry-run-panel';
import { ConfirmDialog } from '../../shared/ui';
import styles from '../../features/crm-automation/ui/crm-automation.module.css';

const AUTOSAVE_INTERVAL_MS = 30_000;

interface RuleEditorState {
  name: string;
  description: string;
  entity: string;
  event: string;
  conditions: AutomationConditionGroup;
  actions: ReturnType<typeof automationActionsFromApi>;
  isActive: boolean;
  priority: number;
  stopOnMatch: boolean;
  runOnce: boolean;
  legalEntityId: number | null;
  version: number;
}

interface DraftPayload {
  ruleId: number | null;
  name?: string;
  description?: string;
  entity?: string;
  event?: string;
  conditions?: unknown;
  actions?: unknown;
  isActive?: boolean;
  priority?: number;
  stopOnMatch?: boolean;
  runOnce?: boolean;
  legalEntityId?: number | null;
  version?: number;
  savedAt?: string;
}

function emptyState(meta: AutomationMeta | undefined): RuleEditorState {
  const entity = meta?.entities[0]?.code ?? 'deal';
  const event = automationEventsForEntity(meta, entity)[0]?.code ?? 'deal.created';
  return {
    name: '',
    description: '',
    entity,
    event,
    conditions: createConditionGroup(),
    actions: [],
    isActive: true,
    priority: 100,
    stopOnMatch: false,
    runOnce: false,
    legalEntityId: null,
    version: 1,
  };
}

function fromRule(rule: AutomationRule): RuleEditorState {
  return {
    name: rule.name,
    description: rule.description ?? '',
    entity: rule.entity,
    event: rule.event,
    conditions: conditionsToEditor(rule.conditions),
    actions: rule.actions,
    isActive: rule.isActive,
    priority: rule.priority,
    stopOnMatch: rule.stopOnMatch,
    runOnce: rule.runOnce,
    legalEntityId: rule.legalEntityId,
    version: rule.version,
  };
}

function fromTemplate(template: AutomationTemplate): RuleEditorState {
  return {
    name: template.title,
    description: template.description,
    entity: template.entity,
    event: template.event,
    conditions: conditionsToEditor(template.conditions),
    actions: template.actions,
    isActive: false,
    priority: 100,
    stopOnMatch: false,
    runOnce: false,
    legalEntityId: null,
    version: 1,
  };
}

function fromDraft(payload: DraftPayload, fallback: RuleEditorState): RuleEditorState {
  return {
    name: typeof payload.name === 'string' ? payload.name : fallback.name,
    description: typeof payload.description === 'string' ? payload.description : fallback.description,
    entity: typeof payload.entity === 'string' ? payload.entity : fallback.entity,
    event: typeof payload.event === 'string' ? payload.event : fallback.event,
    conditions:
      payload.conditions === undefined
        ? fallback.conditions
        : conditionsToEditor(payload.conditions as never),
    actions: payload.actions === undefined ? fallback.actions : automationActionsFromApi(payload.actions),
    isActive: typeof payload.isActive === 'boolean' ? payload.isActive : fallback.isActive,
    priority: typeof payload.priority === 'number' ? payload.priority : fallback.priority,
    stopOnMatch:
      typeof payload.stopOnMatch === 'boolean' ? payload.stopOnMatch : fallback.stopOnMatch,
    runOnce: typeof payload.runOnce === 'boolean' ? payload.runOnce : fallback.runOnce,
    legalEntityId:
      payload.legalEntityId === null || payload.legalEntityId === undefined
        ? fallback.legalEntityId
        : payload.legalEntityId,
    version: typeof payload.version === 'number' ? payload.version : fallback.version,
  };
}

function draftToPayload(state: RuleEditorState, ruleId: number | null): Record<string, unknown> {
  return {
    ruleId,
    name: state.name,
    description: state.description,
    entity: state.entity,
    event: state.event,
    conditions: conditionsToApi(state.conditions),
    actions: state.actions,
    isActive: state.isActive,
    priority: state.priority,
    stopOnMatch: state.stopOnMatch,
    runOnce: state.runOnce,
    legalEntityId: state.legalEntityId,
    version: state.version,
    savedAt: new Date().toISOString(),
  };
}

function normalizeServerErrors(data: Record<string, unknown> | undefined): Map<string, string> {
  const map = new Map<string, string>();
  for (const [path, value] of Object.entries(data ?? {})) {
    if (typeof value === 'string') {
      map.set(path, value);
    } else if (Array.isArray(value) && value.length > 0) {
      map.set(path, String(value[0]));
    }
  }
  return map;
}

function isoDateTime(value: string | null | undefined): string {
  if (!value) return '—';
  return formatDateTimeRu(value.replace('T', ' ').slice(0, 19));
}

function draftExpiry(updatedAt: string | null): string {
  if (!updatedAt) return '—';
  const date = new Date(updatedAt);
  if (Number.isNaN(date.getTime())) return '—';
  date.setDate(date.getDate() + AUTOMATION_DRAFT_TTL_DAYS);
  return isoDateTime(date.toISOString());
}

/** Конструктор правила автоматизации CRM (роут-обёртка с key по ruleId). */
export function CrmAutomationRuleEditorPage() {
  const [ruleId, setRuleId] = useState<number | null>(() => currentAutomationRuleId());
  const [templateCode, setTemplateCode] = useState<string | null>(() =>
    hashSearchParams(typeof window === 'undefined' ? '' : window.location.hash).get('template'),
  );

  useEffect(() => {
    const onHashChange = () => {
      setRuleId(currentAutomationRuleId());
      setTemplateCode(
        hashSearchParams(window.location.hash).get('template'),
      );
    };
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  return (
    <RuleEditor
      key={`${ruleId ?? 'new'}:${templateCode ?? ''}`}
      ruleId={ruleId}
      templateCode={templateCode}
    />
  );
}

function RuleEditor({
  ruleId,
  templateCode,
}: {
  ruleId: number | null;
  templateCode: string | null;
}) {
  const metaQuery = useAutomationMetaQuery();
  const actionTypesQuery = useAutomationActionTypesQuery();
  const ruleQuery = useAutomationRuleQuery(ruleId);
  const templatesQuery = useAutomationTemplatesQuery(ruleId === null && templateCode !== null);
  const draftQuery = useAutomationDraftQuery();
  const allRulesQuery = useAutomationRulesQuery({ perPage: 200 });

  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  const canManage =
    roles.includes('admin') ||
    hasPermission({ roles, permissions }, PERMISSIONS.crmAutomationRuleCreate) ||
    hasPermission({ roles, permissions }, PERMISSIONS.crmAutomationRuleUpdate);
  const canTest = hasPermission({ roles, permissions }, PERMISSIONS.crmAutomationRuleTest) || canManage;
  const canRun = hasPermission({ roles, permissions }, PERMISSIONS.crmAutomationRuleRun) || canManage;

  const createMutation = useCreateAutomationRuleMutation();
  const updateMutation = useUpdateAutomationRuleMutation();
  const deleteMutation = useDeleteAutomationRuleMutation();
  const duplicateMutation = useDuplicateAutomationRuleMutation();
  const activeMutation = useSetAutomationRuleActiveMutation();
  const draftDeleteMutation = useDeleteAutomationDraftMutation();

  const [state, setState] = useState<RuleEditorState>(() => emptyState(undefined));
  const [hydrated, setHydrated] = useState(false);
  const [dirty, setDirty] = useState(false);
  const [lastSavedAt, setLastSavedAt] = useState<string | null>(null);
  const [serverErrors, setServerErrors] = useState<Map<string, string>>(new Map());
  const [showValidation, setShowValidation] = useState(false);
  const [draftBanner, setDraftBanner] = useState<{ payload: DraftPayload; updatedAt: string | null } | null>(null);
  const [conflictOpen, setConflictOpen] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [activeTab, setActiveTab] = useState<'editor' | 'preview'>('editor');

  const stateRef = useRef(state);
  const dirtyRef = useRef(dirty);
  const publishedRef = useRef(false);
  const initializedRef = useRef(false);

  useEffect(() => {
    stateRef.current = state;
  }, [state]);

  useEffect(() => {
    dirtyRef.current = dirty;
  }, [dirty]);

  const effectiveMeta = useMemo<AutomationMeta | undefined>(() => {
    const meta = metaQuery.data;
    if (!meta) return undefined;
    const actions = actionTypesQuery.data && actionTypesQuery.data.length > 0
      ? actionTypesQuery.data
      : meta.actions;
    return { ...meta, actions };
  }, [metaQuery.data, actionTypesQuery.data]);

  const template = useMemo(
    () => templatesQuery.data?.find((item) => item.code === templateCode) ?? null,
    [templatesQuery.data, templateCode],
  );

  // Первичное заполнение формы: правило / шаблон / пустое состояние.
  useEffect(() => {
    if (initializedRef.current) return;
    if (ruleId !== null && !ruleQuery.data) return;
    if (ruleId === null && templateCode !== null && templatesQuery.isLoading) return;

    const base = ruleId !== null && ruleQuery.data
      ? fromRule(ruleQuery.data)
      : template
        ? fromTemplate(template)
        : emptyState(effectiveMeta);

    // eslint-disable-next-line react-hooks/set-state-in-effect -- первичная гидратация формы из правила/шаблона
    setState(base);
    stateRef.current = base;
    setHydrated(true);
    initializedRef.current = true;
    setDirty(template !== null);
  }, [ruleId, ruleQuery.data, template, templateCode, templatesQuery.isLoading, effectiveMeta]);

  // Черновик показываем только для текущего правила/нового правила.
  useEffect(() => {
    const draft = draftQuery.data;
    if (!draft || draft.id === null || Object.keys(draft.payload).length === 0) return;
    const payload = draft.payload as unknown as DraftPayload;
    const payloadRuleId = payload.ruleId === undefined ? null : payload.ruleId;
    if (payloadRuleId !== ruleId) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- баннер появляется после загрузки черновика с сервера
    setDraftBanner({ payload, updatedAt: draft.updatedAt });
  }, [draftQuery.data, ruleId]);

  const conditionErrors = useMemo<ConditionValidationError[]>(
    () =>
      hydrated && effectiveMeta
        ? validateConditions(state.conditions, { meta: effectiveMeta, entity: state.entity })
        : [],
    [hydrated, effectiveMeta, state.conditions, state.entity],
  );

  const actionErrors = useMemo<ConditionValidationError[]>(
    () =>
      hydrated && effectiveMeta
        ? validateActions(state.actions, {
            meta: effectiveMeta,
            entity: state.entity,
            currentRuleId: ruleId,
          })
        : [],
    [hydrated, effectiveMeta, state.actions, state.entity, ruleId],
  );

  const localErrors = useMemo(() => {
    const map = validationErrorMap([...conditionErrors, ...actionErrors]);
    if (state.name.trim() === '') map.set('name', 'Введите название правила.');
    if (state.name.length > 255) map.set('name', 'Не больше 255 символов.');
    if (state.entity === '') map.set('entity', 'Выберите сущность.');
    if (state.event === '') map.set('event', 'Выберите событие.');
    return map;
  }, [conditionErrors, actionErrors, state.name, state.entity, state.event]);

  const errors = useMemo(() => {
    const map = new Map(localErrors);
    for (const [path, message] of serverErrors) map.set(path, message);
    return map;
  }, [localErrors, serverErrors]);

  const errorList = useMemo(() => [...errors.entries()], [errors]);

  const buildPayload = (overrides: Partial<AutomationRulePayload> = {}): AutomationRulePayload => ({
    name: state.name.trim(),
    description: state.description.trim() === '' ? null : state.description.trim(),
    entity: state.entity,
    event: state.event,
    conditions: conditionsToApi(state.conditions),
    actions: state.actions,
    isActive: state.isActive,
    priority: state.priority,
    stopOnMatch: state.stopOnMatch,
    runOnce: state.runOnce,
    legalEntityId: state.legalEntityId,
    version: ruleId !== null ? state.version : undefined,
    ...overrides,
  });

  const updateState = useCallback((patch: Partial<RuleEditorState>) => {
    setState((previous) => {
      const next = { ...previous, ...patch };
      stateRef.current = next;
      return next;
    });
    setDirty(true);
    setServerErrors(new Map());
  }, []);

  const saveDraftNow = useCallback(
    (options: { keepalive?: boolean } = {}) => {
      if (!hydrated || publishedRef.current) return Promise.resolve();
      const payload = draftToPayload(stateRef.current, ruleId);
      return saveAutomationDraft(payload, {
        legalEntityId: stateRef.current.legalEntityId,
        keepalive: options.keepalive,
      })
        .then((draft) => {
          setLastSavedAt(draft.updatedAt ?? new Date().toISOString());
          setDirty(false);
        })
        .catch(() => {
          // Черновик не критичен для сохранения правила: не блокируем UX.
        });
    },
    [hydrated, ruleId],
  );

  // Автосохранение каждые 30 секунд.
  useEffect(() => {
    if (!hydrated || !canManage) return;
    const timer = window.setInterval(() => {
      if (dirtyRef.current) void saveDraftNow();
    }, AUTOSAVE_INTERVAL_MS);
    return () => window.clearInterval(timer);
  }, [hydrated, canManage, saveDraftNow]);

  // Сохранение при уходе со страницы (SPA-навигация и закрытие вкладки).
  useEffect(() => {
    if (!hydrated || !canManage) return;
    const onBeforeUnload = () => {
      if (!dirtyRef.current || publishedRef.current) return;
      void saveDraftNow({ keepalive: true });
    };
    window.addEventListener('beforeunload', onBeforeUnload);
    return () => {
      window.removeEventListener('beforeunload', onBeforeUnload);
      if (dirtyRef.current && !publishedRef.current) {
        void saveDraftNow({ keepalive: true });
      }
    };
  }, [hydrated, canManage, saveDraftNow]);

  const applyRule = (rule: AutomationRule) => {
    const next = fromRule(rule);
    setState(next);
    stateRef.current = next;
    setDirty(false);
    setServerErrors(new Map());
    setShowValidation(false);
  };

  const handleSave = async () => {
    if (!canManage) return;
    setServerErrors(new Map());
    if (localErrors.size > 0) {
      setShowValidation(true);
      notifyError('Проверьте форму', 'В правиле есть ошибки, выделенные красным.');
      return;
    }

    try {
      if (ruleId === null) {
        const created = await createMutation.mutateAsync(buildPayload());
        publishedRef.current = true;
        await deleteAutomationDraft().catch(() => undefined);
        notifySuccess('Правило создано', created.name);
        navigateToAutomationRule(created.id);
        return;
      }

      const updated = await updateMutation.mutateAsync({ id: ruleId, payload: buildPayload() });
      publishedRef.current = true;
      await deleteAutomationDraft().catch(() => undefined);
      publishedRef.current = false;
      applyRule(updated);
      setDraftBanner(null);
      setLastSavedAt(new Date().toISOString());
      notifySuccess('Правило сохранено', updated.name);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        if (/version/i.test(error.message)) {
          setConflictOpen(true);
        } else {
          setServerErrors(new Map([['name', error.message]]));
          notifyError('Конфликт имени', error.message);
        }
        return;
      }
      if (error instanceof ApiError && error.status === 422) {
        setServerErrors(normalizeServerErrors(error.errorData));
        setShowValidation(true);
        notifyError('Сервер отклонил правило', error.message);
        return;
      }
      notifyError('Не удалось сохранить правило', errorToMessage(error));
    }
  };

  const handleReloadConflict = async () => {
    setConflictOpen(false);
    if (ruleId === null) return;
    const result = await ruleQuery.refetch();
    if (result.data) {
      applyRule(result.data);
      notifySuccess('Загружена актуальная версия', result.data.name);
    }
  };

  const handleCopyConflict = async () => {
    setConflictOpen(false);
    try {
      const copy = await createMutation.mutateAsync(
        buildPayload({
          name: `${state.name} (копия)`.slice(0, 255),
          isActive: false,
          version: undefined,
        }),
      );
      publishedRef.current = true;
      await deleteAutomationDraft().catch(() => undefined);
      notifySuccess('Создана копия правила', copy.name);
      navigateToAutomationRule(copy.id);
    } catch (error) {
      notifyError('Не удалось создать копию', errorToMessage(error));
    }
  };

  const handleDelete = () => {
    if (ruleId === null) return;
    deleteMutation.mutate(ruleId, {
      onSuccess: () => {
        publishedRef.current = true;
        setDeleting(false);
        notifySuccess('Правило удалено');
        navigate('crm-automation');
      },
      onError: (error) => {
        notifyError('Не удалось удалить правило', errorToMessage(error));
        setDeleting(false);
      },
    });
  };

  const handleDuplicate = () => {
    if (ruleId === null) return;
    duplicateMutation.mutate(ruleId, {
      onSuccess: (copy) => {
        notifySuccess('Правило скопировано', copy.name);
        navigateToAutomationRule(copy.id);
      },
      onError: (error) => notifyError('Не удалось скопировать правило', errorToMessage(error)),
    });
  };

  const handleToggleActive = () => {
    if (ruleId === null) return;
    activeMutation.mutate(
      { id: ruleId, active: !state.isActive },
      {
        onSuccess: (rule) => {
          setState((previous) => ({ ...previous, isActive: rule.isActive, version: rule.version }));
          notifySuccess(rule.isActive ? 'Правило включено' : 'Правило выключено');
        },
        onError: (error) => notifyError('Не удалось изменить статус', errorToMessage(error)),
      },
    );
  };

  const applyDraft = () => {
    if (!draftBanner) return;
    const next = fromDraft(draftBanner.payload, stateRef.current);
    setState(next);
    stateRef.current = next;
    setDirty(true);
    setDraftBanner(null);
    notifySuccess('Черновик восстановлен');
  };

  const discardDraft = () => {
    draftDeleteMutation.mutate(undefined, {
      onSuccess: () => {
        setDraftBanner(null);
        notifySuccess('Черновик удалён');
      },
      onError: (error) => notifyError('Не удалось удалить черновик', errorToMessage(error)),
    });
  };

  const eventOptions = useMemo(() => {
    if (!effectiveMeta) return [];
    const entityEvents = automationEventsForEntity(effectiveMeta, state.entity);
    const schedule = effectiveMeta.scheduleEvents;
    return [
      ...entityEvents.map((item) => ({ value: item.code, content: item.label })),
      ...schedule.map((item) => ({
        value: item.code,
        content: `По расписанию: ${item.label}`,
      })),
    ];
  }, [effectiveMeta, state.entity]);

  if (metaQuery.isError) {
    return (
      <Alert
        theme="danger"
        title="Не удалось загрузить метаданные"
        message={metaQuery.error.message}
      />
    );
  }

  if (ruleId !== null && ruleQuery.isError) {
    return (
      <Alert
        theme="danger"
        title="Не удалось загрузить правило"
        message={ruleQuery.error.message}
      />
    );
  }

  if (ruleId === null && !canManage) {
    return (
      <div className={styles.page}>
        <Alert
          theme="warning"
          title="Недостаточно прав"
          message="Создавать правила автоматизации может только администратор."
          qa="automation-forbidden"
          actions={
            <Button view="outlined" onClick={() => navigate('crm-automation')}>
              К списку правил
            </Button>
          }
        />
      </div>
    );
  }

  if (metaQuery.isLoading || (ruleId !== null && ruleQuery.isLoading) || !hydrated) {
    return (
      <div className={styles.page} role="status" aria-live="polite">
        <Text variant="body-2">Загрузка конструктора…</Text>
      </div>
    );
  }

  const readonly = !canManage;
  const allRules = allRulesQuery.data?.items ?? [];

  return (
    <div className={styles.editorPage}>
      <div className={styles.editorTopbar}>
        <Button view="flat" onClick={() => navigate('crm-automation')} qa="automation-back">
          <Icon data={ArrowLeft} size={16} aria-hidden />
          К списку правил
        </Button>
        <div className={styles.editorTitle}>
          <Text variant="header-1" as="h1">
            {ruleId === null ? 'Новое правило' : state.name || 'Правило'}
          </Text>
          <Label size="s" theme={state.isActive ? 'success' : 'normal'}>
            {state.isActive ? 'Активно' : 'Выключено'}
          </Label>
          {readonly ? (
            <Label size="s" theme="warning">
              Только просмотр
            </Label>
          ) : null}
        </div>
        <div className={styles.editorActions}>
          {!readonly ? (
            <Button
              view="action"
              loading={createMutation.isPending || updateMutation.isPending}
              onClick={() => void handleSave()}
              qa="automation-save"
            >
              {ruleId === null ? 'Создать правило' : 'Сохранить'}
            </Button>
          ) : null}
          {ruleId !== null && !readonly ? (
            <>
              <Button
                view="outlined"
                loading={activeMutation.isPending}
                onClick={handleToggleActive}
                qa="automation-toggle-active"
              >
                {state.isActive ? 'Выключить' : 'Включить'}
              </Button>
              <Button
                view="outlined"
                loading={duplicateMutation.isPending}
                onClick={handleDuplicate}
                qa="automation-duplicate"
              >
                <Icon data={Copy} size={16} aria-hidden />
                Дублировать
              </Button>
              <Button
                view="outlined"
                onClick={() => setDeleting(true)}
                qa="automation-delete"
              >
                <Icon data={TrashBin} size={16} aria-hidden />
                Удалить
              </Button>
            </>
          ) : null}
        </div>
      </div>

      {draftBanner ? (
        <Alert
          theme="info"
          title="Найден несохранённый черновик"
          qa="automation-draft-banner"
          actions={
            <div className={styles.draftActions}>
              <Button view="action" size="s" onClick={applyDraft} qa="automation-draft-restore">
                Восстановить
              </Button>
              <Button view="outlined" size="s" onClick={discardDraft} qa="automation-draft-discard">
                Удалить черновик
              </Button>
            </div>
          }
          message={
            <>
              Сохранён {isoDateTime(draftBanner.updatedAt)}. Хранится до{' '}
              {draftExpiry(draftBanner.updatedAt)} (TTL {AUTOMATION_DRAFT_TTL_DAYS} дней).
            </>
          }
        />
      ) : null}

      {showValidation && errorList.length > 0 ? (
        <Alert
          theme="danger"
          title="Проверьте поля правила"
          qa="automation-validation-summary"
          message={
            <ul className={styles.errorList}>
              {errorList.slice(0, 8).map(([path, message]) => (
                <li key={path}>
                  <Text variant="caption-2">
                    {path}: {message}
                  </Text>
                </li>
              ))}
            </ul>
          }
        />
      ) : null}

      <div className={styles.editorLayout}>
        <div className={styles.editorMain}>
          <section className={styles.editorSection} aria-labelledby="automation-when-title">
            <div className={styles.sectionHeader}>
              <Text variant="subheader-1" as="h2" id="automation-when-title">
                Когда
              </Text>
              <Text variant="caption-2" color="secondary">
                Событие, которое запускает правило
              </Text>
            </div>
            <div className={styles.formGrid}>
              <TextInput
                label="Название *"
                value={state.name}
                disabled={readonly}
                onUpdate={(name) => updateState({ name })}
                validationState={errorAt(errors, 'name') ? 'invalid' : undefined}
                errorMessage={errorAt(errors, 'name')}
                qa="automation-name"
              />
              <TextInput
                label="Описание"
                value={state.description}
                disabled={readonly}
                onUpdate={(description) => updateState({ description })}
                qa="automation-description"
              />
              <Select
                label="Сущность *" aria-label="Сущность *"
                value={state.entity === '' ? [] : [state.entity]}
                options={(effectiveMeta?.entities ?? []).map((item) => ({
                  value: item.code,
                  content: item.label,
                }))}
                disabled={readonly}
                validationState={errorAt(errors, 'entity') ? 'invalid' : undefined}
                errorMessage={errorAt(errors, 'entity')}
                onUpdate={(next) => {
                  const entity = next[0] ?? '';
                  const nextEvent = automationEventsForEntity(effectiveMeta, entity)[0]?.code ?? state.event;
                  updateState({ entity, event: nextEvent });
                }}
                qa="automation-entity"
              />
              <Select
                label="Событие *" aria-label="Событие *"
                value={state.event === '' ? [] : [state.event]}
                options={eventOptions}
                disabled={readonly}
                validationState={errorAt(errors, 'event') ? 'invalid' : undefined}
                errorMessage={errorAt(errors, 'event')}
                onUpdate={(next) => updateState({ event: next[0] ?? '' })}
                qa="automation-event"
              />
            </div>
            {effectiveMeta?.scheduleEvents.some((item) => item.code === state.event) ? (
              <Text variant="caption-2" color="secondary">
                Периодическое правило: сущность «{automationEntityLabel(effectiveMeta, state.entity)}»
                сканируется планировщиком.
              </Text>
            ) : null}
          </section>

          <section className={styles.editorSection} aria-labelledby="automation-if-title">
            <div className={styles.sectionHeader}>
              <Text variant="subheader-1" as="h2" id="automation-if-title">
                Если
              </Text>
              <Text variant="caption-2" color="secondary">
                Группы И/ИЛИ, вложенность до 5 уровней. Пустое условие = всегда.
              </Text>
            </div>
            <ConditionBuilder
              group={state.conditions}
              onChange={(conditions) => updateState({ conditions })}
              meta={effectiveMeta}
              entity={state.entity}
              errors={errors}
              disabled={readonly}
            />
          </section>

          <section className={styles.editorSection} aria-labelledby="automation-then-title">
            <div className={styles.sectionHeader}>
              <Text variant="subheader-1" as="h2" id="automation-then-title">
                Тогда
              </Text>
              <Text variant="caption-2" color="secondary">
                Действия выполняются по порядку; branch/delay/run_rule поддерживают вложенность.
              </Text>
            </div>
            <ActionList
              actions={state.actions}
              onChange={(actions) => updateState({ actions })}
              meta={effectiveMeta}
              entity={state.entity}
              errors={errors}
              disabled={readonly}
              currentRuleId={ruleId}
              allRules={allRules.map((rule) => ({
                id: rule.id,
                name: rule.name,
                isActive: rule.isActive,
              }))}
              rulesLoading={allRulesQuery.isLoading}
            />
          </section>

          <section className={styles.editorSection} aria-labelledby="automation-preview-title">
            <div className={styles.sectionHeader}>
              <Text variant="subheader-1" as="h2" id="automation-preview-title">
                Проверка
              </Text>
              <Tabs
                activeTab={activeTab}
                items={[
                  { id: 'editor', title: 'Dry-run' },
                  { id: 'preview', title: 'Правило JSON' },
                ]}
                onSelectTab={(id) => setActiveTab(id === 'preview' ? 'preview' : 'editor')}
                qa="automation-preview-tabs"
              />
            </div>
            {activeTab === 'preview' ? (
              <pre className={styles.jsonBlock}>{JSON.stringify(buildPayload(), null, 2)}</pre>
            ) : (
              <DryRunPanel
                ruleId={ruleId}
                meta={effectiveMeta}
                canRun={canRun || canTest}
              />
            )}
          </section>
        </div>

        <aside className={styles.editorSidebar} aria-label="Настройки правила">
          <section className={styles.editorSection}>
            <Text variant="subheader-2" as="h2">
              Параметры
            </Text>
            <div className={styles.sidebarFields}>
              <Checkbox
                checked={state.isActive}
                disabled={readonly}
                onUpdate={(isActive) => updateState({ isActive })}
                content="Правило активно"
                qa="automation-is-active"
              />
              <Checkbox
                checked={state.stopOnMatch}
                disabled={readonly}
                onUpdate={(stopOnMatch) => updateState({ stopOnMatch })}
                content="Остановить следующие правила"
                qa="automation-stop-on-match"
              />
              <Checkbox
                checked={state.runOnce}
                disabled={readonly}
                onUpdate={(runOnce) => updateState({ runOnce })}
                content="Срабатывать один раз на сущность"
                qa="automation-run-once"
              />
              <TextInput
                label="Приоритет"
                type="number"
                value={String(state.priority)}
                disabled={readonly}
                onUpdate={(next) => updateState({ priority: Math.max(0, Math.trunc(Number(next) || 0)) })}
                qa="automation-priority"
              />
            </div>
          </section>

          <section className={styles.editorSection} aria-live="polite">
            <Text variant="subheader-2" as="h2">
              Черновик
            </Text>
            <Text variant="caption-2" color={dirty ? 'warning' : 'secondary'}>
              {dirty ? 'Есть несохранённые изменения' : lastSavedAt ? `Сохранён ${isoDateTime(lastSavedAt)}` : 'Изменений нет'}
            </Text>
            <Text variant="caption-2" color="secondary">
              Автосохранение каждые 30 секунд и при уходе со страницы.
            </Text>
            {!readonly ? (
              <Button
                view="outlined"
                size="s"
                onClick={() => void saveDraftNow()}
                qa="automation-save-draft"
              >
                Сохранить черновик
              </Button>
            ) : null}
          </section>

          <section className={styles.editorSection}>
            <Text variant="subheader-2" as="h2">
              Подсказки
            </Text>
            <ul className={styles.hintList}>
              <li>Суммы вводятся в рублях, в API уходят копейки.</li>
              <li>field_ref сравнивает поле с другим полем той же сущности.</li>
              <li>branch/delay/run_rule можно вкладывать до 5 уровней.</li>
              <li>Dry-run не выполняет действия и не пишет в БД.</li>
            </ul>
          </section>
        </aside>
      </div>

      <Dialog open={conflictOpen} onClose={() => setConflictOpen(false)} size="s" qa="automation-conflict-dialog">
        <Dialog.Header caption="Конфликт версий" />
        <Dialog.Body>
          <Text variant="body-1">
            Правило изменено другим пользователем. Загрузите актуальную версию или сохраните свои
            изменения как новую копию.
          </Text>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setConflictOpen(false)}
          textButtonCancel="Отмена"
          renderButtons={(_apply, cancel) => (
            <div className={styles.conflictActions}>
              {cancel}
              <Button view="outlined" onClick={() => void handleReloadConflict()} qa="automation-conflict-reload">
                Загрузить актуальную
              </Button>
              <Button view="action" onClick={() => void handleCopyConflict()} qa="automation-conflict-copy">
                Сохранить как копию
              </Button>
            </div>
          )}
        />
      </Dialog>

      <ConfirmDialog
        open={deleting}
        title="Удалить правило?"
        message={`Правило «${state.name}» будет удалено. История срабатываний сохранится.`}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(false)}
      />
    </div>
  );
}

/** Первое сообщение об ошибке по пути (включая вложенные). */
function errorAt(errors: ReadonlyMap<string, string>, path: string): string | undefined {
  const exact = errors.get(path);
  if (exact) return exact;
  for (const [key, message] of errors) {
    if (key.startsWith(`${path}.`)) return message;
  }
  return undefined;
}
