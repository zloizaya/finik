'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Disclosure, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import {
  type AutomationActionResult,
  type AutomationLog,
  type AutomationLogDetail,
  type AutomationLogFilters,
  type AutomationLogStatus,
  type AutomationMeta,
  type AutomationRule,
  type AutomationWebhookDelivery,
  AUTOMATION_LOG_STATUS_LABELS,
  AUTOMATION_LOG_STATUS_THEME,
  AUTOMATION_TRIGGER_LABELS,
  automationActionLabel,
  automationActionResultStatusTheme,
  automationEntityLabel,
  automationEventLabel,
} from '@/finik/entities/crm-automation';
import { formatDateTimeRu } from '@/finik/shared/lib/date';
import { usePageState } from '@/finik/shared/lib/use-pagination';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  SectionLoader,
} from '@/finik/shared/ui';
import {
  useAutomationLogQuery,
  useAutomationLogsQuery,
} from '../api/crm-automation-api';
import styles from './crm-automation.module.css';

function isoDateTime(value: string): string {
  if (value === '') return '—';
  return formatDateTimeRu(value.replace('T', ' ').slice(0, 19));
}

function flattenActions(
  actions: AutomationActionResult[],
  prefix = '',
): Array<AutomationActionResult & { path: string }> {
  const result: Array<AutomationActionResult & { path: string }> = [];
  actions.forEach((action, index) => {
    const path = `${prefix}${index + 1}`;
    result.push({ ...action, path });
    if (action.nested && action.nested.length > 0) {
      result.push(...flattenActions(action.nested, `${path}.`));
    }
  });
  return result;
}

function JsonBlock({ value, label }: { value: unknown; label: string }) {
  return (
    <Disclosure summary={label}>
      <pre className={styles.jsonBlock}>{JSON.stringify(value, null, 2)}</pre>
    </Disclosure>
  );
}

function WebhookDeliveryDrawer({
  open,
  deliveries,
  onClose,
}: {
  open: boolean;
  deliveries: AutomationWebhookDelivery[];
  onClose: () => void;
}) {
  const columns: TableColumn<AutomationWebhookDelivery>[] = [
    { id: 'attempt', name: 'Попытка', width: 80, template: (delivery) => delivery.attempt },
    {
      id: 'status',
      name: 'Статус',
      template: (delivery) => (
        <Label
          size="xs"
          theme={
            delivery.status === 'success'
              ? 'success'
              : delivery.status === 'failed'
                ? 'danger'
                : 'utility'
          }
        >
          {delivery.status}
        </Label>
      ),
    },
    { id: 'method', name: 'Метод', template: (delivery) => delivery.method },
    {
      id: 'url',
      name: 'URL',
      template: (delivery) => <span className={styles.mono}>{delivery.url}</span>,
    },
    {
      id: 'response',
      name: 'Ответ',
      template: (delivery) =>
        delivery.responseStatus === null ? '—' : String(delivery.responseStatus),
    },
    {
      id: 'error',
      name: 'Ошибка',
      template: (delivery) => delivery.error ?? '—',
    },
    { id: 'createdAt', name: 'Дата', template: (delivery) => isoDateTime(delivery.createdAt) },
  ];

  return (
    <Drawer
      open={open}
      onOpenChange={(next) => {
        if (!next) onClose();
      }}
      placement="right"
      size={typeof window === 'undefined' ? 720 : Math.min(720, window.innerWidth)}
      contentOverflow="auto"
      aria-label="Webhook-доставки"
      qa="automation-webhook-drawer"
    >
      <div className={styles.drawerBody}>
        <div className={styles.drawerHeader}>
          <Text variant="header-1">Webhook-доставки</Text>
          <Button view="flat" onClick={onClose} aria-label="Закрыть">
            Закрыть
          </Button>
        </div>
        {deliveries.length === 0 ? (
          <EmptyState title="Доставок нет" description="У этого срабатывания не было webhook-действий." />
        ) : (
          <>
            <Table columns={columns} data={deliveries} width="max" qa="automation-webhook-table" />
            <div className={styles.deliveryDetails}>
              {deliveries.map((delivery) => (
                <div key={delivery.id} className={styles.deliveryCard}>
                  <Text variant="subheader-2">
                    Попытка {delivery.attempt} · {delivery.method} {delivery.url}
                  </Text>
                  <JsonBlock label="Заголовки запроса (секреты замаскированы)" value={delivery.requestHeaders} />
                  {delivery.requestBody ? <JsonBlock label="Тело запроса" value={delivery.requestBody} /> : null}
                  {delivery.responseBody ? <JsonBlock label="Тело ответа" value={delivery.responseBody} /> : null}
                </div>
              ))}
            </div>
          </>
        )}
      </div>
    </Drawer>
  );
}

function LogDetailDrawer({
  logId,
  meta,
  onClose,
}: {
  logId: number | null;
  meta: AutomationMeta | undefined;
  onClose: () => void;
}) {
  const query = useAutomationLogQuery(logId);
  const [deliveriesOpen, setDeliveriesOpen] = useState(false);
  const detail: AutomationLogDetail | undefined = query.data;

  const actionColumns: TableColumn<AutomationActionResult & { path: string }>[] = [
    { id: 'path', name: '#', width: 60, template: (action) => action.path },
    {
      id: 'type',
      name: 'Действие',
      template: (action) => automationActionLabel(meta, action.type),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (action) => (
        <Label size="xs" theme={automationActionResultStatusTheme(action.status)}>
          {action.status}
        </Label>
      ),
    },
    { id: 'duration', name: 'Время, мс', template: (action) => action.durationMs },
    {
      id: 'error',
      name: 'Ошибка',
      template: (action) => action.error ?? '—',
    },
    {
      id: 'output',
      name: 'Результат',
      template: (action) =>
        Object.keys(action.output).length === 0 ? (
          '—'
        ) : (
          <JsonBlock label="Показать" value={action.output} />
        ),
    },
  ];

  return (
    <Drawer
      open={logId !== null}
      onOpenChange={(next) => {
        if (!next) onClose();
      }}
      placement="right"
      size={typeof window === 'undefined' ? 760 : Math.min(760, window.innerWidth)}
      contentOverflow="auto"
      aria-label="Детали срабатывания"
      qa="automation-log-drawer"
    >
      <div className={styles.drawerBody}>
        <div className={styles.drawerHeader}>
          <Text variant="header-1">Срабатывание #{logId ?? ''}</Text>
          <Button view="flat" onClick={onClose} aria-label="Закрыть">
            Закрыть
          </Button>
        </div>
        {query.isLoading ? (
          <SectionLoader label="Загрузка срабатывания" />
        ) : query.isError ? (
          <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
        ) : detail ? (
          <>
            <div className={styles.logSummary}>
              <div>
                <Text variant="caption-2" color="secondary">
                  Правило
                </Text>
                <Text variant="body-1">#{detail.ruleId}</Text>
              </div>
              <div>
                <Text variant="caption-2" color="secondary">
                  Сущность
                </Text>
                <Text variant="body-1">
                  {automationEntityLabel(meta, detail.entity)} #{detail.entityId}
                </Text>
              </div>
              <div>
                <Text variant="caption-2" color="secondary">
                  Событие
                </Text>
                <Text variant="body-1">{automationEventLabel(meta, detail.event)}</Text>
              </div>
              <div>
                <Text variant="caption-2" color="secondary">
                  Статус
                </Text>
                <Label size="s" theme={AUTOMATION_LOG_STATUS_THEME[detail.status]}>
                  {AUTOMATION_LOG_STATUS_LABELS[detail.status]}
                </Label>
              </div>
              <div>
                <Text variant="caption-2" color="secondary">
                  Инициатор
                </Text>
                <Text variant="body-1">
                  {AUTOMATION_TRIGGER_LABELS[detail.triggeredByType]}
                  {detail.triggeredByUserId ? ` #${detail.triggeredByUserId}` : ''}
                </Text>
              </div>
              <div>
                <Text variant="caption-2" color="secondary">
                  Дата
                </Text>
                <Text variant="body-1">{isoDateTime(detail.createdAt)}</Text>
              </div>
            </div>

            <Text variant="body-1">
              Условия совпали: <strong>{detail.matchedConditions ? 'да' : 'нет'}</strong>
              {detail.causationChain.length > 0
                ? ` · цепочка: ${detail.causationChain.join(' → ')}`
                : ''}
            </Text>

            <div className={styles.sectionHeader}>
              <Text variant="subheader-1" as="h3">
                Действия
              </Text>
              {detail.webhookDeliveries.length > 0 ? (
                <Button
                  view="outlined"
                  size="s"
                  onClick={() => setDeliveriesOpen(true)}
                  qa="automation-open-webhook-deliveries"
                >
                  Webhook-доставки ({detail.webhookDeliveries.length})
                </Button>
              ) : null}
            </div>
            {detail.actionsResult.length === 0 ? (
              <Text variant="caption-2" color="secondary">
                Действия не выполнялись.
              </Text>
            ) : (
              <Table
                columns={actionColumns}
                data={flattenActions(detail.actionsResult)}
                width="max"
                qa="automation-log-actions"
              />
            )}

            {detail.actionsResult.some((action) => action.status === 'failed') ? (
              <Text variant="caption-2" color="danger">
                Часть действий завершилась ошибкой — итог partial.
              </Text>
            ) : null}

            <WebhookDeliveryDrawer
              open={deliveriesOpen}
              deliveries={detail.webhookDeliveries}
              onClose={() => setDeliveriesOpen(false)}
            />
          </>
        ) : null}
      </div>
    </Drawer>
  );
}

/** Журнал срабатываний правил с фильтрами и деталями. */
export function AutomationLogsTable({
  meta,
  rules,
}: {
  meta: AutomationMeta | undefined;
  rules: AutomationRule[];
}) {
  const [ruleId, setRuleId] = useState('');
  const [entity, setEntity] = useState('');
  const [entityId, setEntityId] = useState('');
  const [status, setStatus] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [selectedLogId, setSelectedLogId] = useState<number | null>(null);
  const page = usePageState();

  const filters: AutomationLogFilters = useMemo(
    () => ({
      ruleId: ruleId === '' ? null : Number(ruleId),
      entity: entity === '' ? null : entity,
      entityId: entityId === '' ? null : Number(entityId),
      status: status === '' ? null : (status as AutomationLogStatus),
      from: from === '' ? null : from,
      to: to === '' ? null : to,
      page: page.params.page,
      perPage: page.params.perPage,
    }),
    [ruleId, entity, entityId, status, from, to, page.params],
  );

  const query = useAutomationLogsQuery(filters);
  const hasFilters =
    ruleId !== '' || entity !== '' || entityId !== '' || status !== '' || from !== '' || to !== '';

  const ruleName = useMemo(() => {
    const map = new Map(rules.map((rule) => [rule.id, rule.name]));
    return (id: number): string => map.get(id) ?? `#${id}`;
  }, [rules]);

  const columns: TableColumn<AutomationLog>[] = [
    { id: 'createdAt', name: 'Дата', template: (log) => isoDateTime(log.createdAt) },
    { id: 'rule', name: 'Правило', template: (log) => ruleName(log.ruleId) },
    {
      id: 'entity',
      name: 'Сущность',
      template: (log) => `${automationEntityLabel(meta, log.entity)} #${log.entityId}`,
    },
    { id: 'event', name: 'Событие', template: (log) => automationEventLabel(meta, log.event) },
    {
      id: 'status',
      name: 'Статус',
      template: (log) => (
        <Label size="xs" theme={AUTOMATION_LOG_STATUS_THEME[log.status]}>
          {AUTOMATION_LOG_STATUS_LABELS[log.status]}
        </Label>
      ),
    },
    {
      id: 'triggeredBy',
      name: 'Инициатор',
      template: (log) =>
        `${AUTOMATION_TRIGGER_LABELS[log.triggeredByType]}${
          log.triggeredByUserId ? ` #${log.triggeredByUserId}` : ''
        }`,
    },
    {
      id: 'actions',
      name: 'Действия',
      template: (log) =>
        log.actionsResult.length === 0 ? '—' : String(log.actionsResult.length),
    },
    {
      id: 'open',
      name: '',
      align: 'end',
      template: (log) => (
        <Button
          view="flat"
          size="s"
          onClick={() => setSelectedLogId(log.id)}
          aria-label={`Открыть срабатывание ${log.id}`}
          qa={`automation-log-open-${log.id}`}
        >
          Детали
        </Button>
      ),
    },
  ];

  return (
    <div className={styles.page}>
      <FilterBar>
        <div className={styles.filterField}>
          <Select
            label="Правило" aria-label="Правило"
            value={ruleId === '' ? [''] : [ruleId]}
            options={[
              { value: '', content: 'Все правила' },
              ...rules.map((rule) => ({ value: String(rule.id), content: rule.name })),
            ]}
            onUpdate={(next) => {
              setRuleId(next[0] ?? '');
              page.reset();
            }}
            qa="automation-log-rule-filter"
          />
        </div>
        <div className={styles.filterField}>
          <Select
            label="Сущность" aria-label="Сущность"
            value={entity === '' ? [''] : [entity]}
            options={[
              { value: '', content: 'Все сущности' },
              ...(meta?.entities ?? []).map((item) => ({ value: item.code, content: item.label })),
            ]}
            onUpdate={(next) => {
              setEntity(next[0] ?? '');
              page.reset();
            }}
            qa="automation-log-entity-filter"
          />
        </div>
        <div className={styles.filterField}>
          <Select
            label="Статус" aria-label="Статус"
            value={status === '' ? [''] : [status]}
            options={[
              { value: '', content: 'Все статусы' },
              ...Object.entries(AUTOMATION_LOG_STATUS_LABELS).map(([value, content]) => ({
                value,
                content,
              })),
            ]}
            onUpdate={(next) => {
              setStatus(next[0] ?? '');
              page.reset();
            }}
            qa="automation-log-status-filter"
          />
        </div>
        <div className={styles.filterField}>
          <TextInput
            label="ID сущности"
            value={entityId}
            controlProps={{ inputMode: 'numeric' }}
            onUpdate={(next) => {
              setEntityId(next);
              page.reset();
            }}
            qa="automation-log-entity-id"
          />
        </div>
        <div className={styles.filterField}>
          <TextInput
            label="С даты"
            placeholder="ГГГГ-ММ-ДД"
            value={from}
            onUpdate={(next) => {
              setFrom(next);
              page.reset();
            }}
            qa="automation-log-from"
          />
        </div>
        <div className={styles.filterField}>
          <TextInput
            label="По дату"
            placeholder="ГГГГ-ММ-ДД"
            value={to}
            onUpdate={(next) => {
              setTo(next);
              page.reset();
            }}
            qa="automation-log-to"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Журнал срабатываний автоматизации">
        {query.isLoading ? (
          <SectionLoader label="Загрузка журнала" />
        ) : query.isError ? (
          <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
        ) : (query.data?.items.length ?? 0) === 0 ? (
          <EmptyState
            title={hasFilters ? 'Ничего не найдено' : 'Срабатываний пока нет'}
            description={
              hasFilters
                ? 'Измените фильтры журнала.'
                : 'Журнал заполнится после первого срабатывания правила.'
            }
          />
        ) : (
          <Table
            columns={columns}
            data={query.data?.items ?? []}
            width="max"
            qa="automation-logs-table"
          />
        )}
      </ContentCard>
      <DataPagination page={query.data} onPageChange={page.onPageChange} />
      <LogDetailDrawer logId={selectedLogId} meta={meta} onClose={() => setSelectedLogId(null)} />
    </div>
  );
}
