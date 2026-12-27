'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  createContext,
  useContext,
  useEffect,
  useId,
  useMemo,
  type ReactNode,
} from 'react';
import {
  Button,
  Card,
  Icon,
  Label,
  PasswordInput,
  Skeleton,
  Switch,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import {
  CircleCheck,
  CircleInfo,
  CircleXmark,
  Copy,
  TriangleExclamation,
} from '@gravity-ui/icons';
import { notifyError, notifySuccess } from '../../lib/toasts';
import styles from './integration-settings.module.css';

export type IntegrationStatus = 'connected' | 'not_configured' | 'error' | 'disabled';

const STATUS_META: Record<
  IntegrationStatus,
  { label: string; theme: 'success' | 'warning' | 'danger' | 'clear' }
> = {
  connected: { label: 'Подключено', theme: 'success' },
  not_configured: { label: 'Не настроено', theme: 'warning' },
  error: { label: 'Ошибка', theme: 'danger' },
  disabled: { label: 'Отключено', theme: 'clear' },
};

export function IntegrationStatusBadge({
  status,
  hint,
  qa = 'integration-status',
}: {
  status: IntegrationStatus;
  hint?: string;
  qa?: string;
}) {
  const meta = STATUS_META[status];
  const badge = (
    <span className={styles.badgeWrap}>
      <Label theme={meta.theme} size="s" qa={qa}>
        {meta.label}
      </Label>
    </span>
  );
  if (!hint) return badge;
  return (
    <Tooltip content={hint} placement="bottom-end">
      {badge}
    </Tooltip>
  );
}

export function IntegrationTabHeader({
  title,
  description,
  status,
  statusHint,
  qa = 'integration-tab-header',
}: {
  title: string;
  description: string;
  status: IntegrationStatus;
  statusHint?: string;
  qa?: string;
}) {
  return (
    <header className={styles.tabHeader} data-qa={qa}>
      <div className={styles.headerText}>
        <Text as="h2" variant="header-2" className={styles.title}>
          {title}
        </Text>
        <Text variant="body-2" color="secondary" className={styles.description}>
          {description}
        </Text>
      </div>
      <IntegrationStatusBadge status={status} hint={statusHint} />
    </header>
  );
}

export function IntegrationSettingsLayout({ children }: { children: ReactNode }) {
  return <div className={styles.layout}>{children}</div>;
}

export function SettingsCard({
  title,
  description,
  actions,
  footer,
  children,
  qa,
}: {
  title: string;
  description?: ReactNode;
  actions?: ReactNode;
  footer?: ReactNode;
  children: ReactNode;
  qa?: string;
}) {
  const titleId = useId();
  return (
    <Card
      view="raised"
      className={styles.card}
      role="region"
      aria-labelledby={titleId}
      qa={qa ?? 'settings-card'}
    >
      <div className={styles.cardHeader}>
        <div className={styles.cardHeading}>
          <Text as="h3" variant="subheader-2" id={titleId} className={styles.cardTitle}>
            {title}
          </Text>
          {description ? (
            <Text variant="body-1" color="secondary">
              {description}
            </Text>
          ) : null}
        </div>
        {actions ? <div className={styles.cardActions}>{actions}</div> : null}
      </div>
      <div className={styles.cardBody}>{children}</div>
      {footer ? <div className={styles.cardFooter}>{footer}</div> : null}
    </Card>
  );
}

export function SettingsGrid({ children }: { children: ReactNode }) {
  return <div className={styles.formGrid}>{children}</div>;
}

export function SettingsField({
  label,
  htmlFor,
  required,
  helper,
  error,
  fullWidth = false,
  children,
}: {
  label: ReactNode;
  htmlFor: string;
  required?: boolean;
  helper?: ReactNode;
  error?: string | null;
  fullWidth?: boolean;
  children: ReactNode;
}) {
  return (
    <div className={`${styles.field}${fullWidth ? ` ${styles.fieldFull}` : ''}`}>
      <label htmlFor={htmlFor} className={styles.fieldLabel}>
        {label}
        {required ? (
          <span className={styles.required} aria-hidden="true">
            *
          </span>
        ) : null}
      </label>
      {children}
      {error ? (
        <p className={styles.fieldError} role="alert" id={`${htmlFor}-error`}>
          {error}
        </p>
      ) : helper ? (
        <p className={styles.helper} id={`${htmlFor}-help`}>
          {helper}
        </p>
      ) : null}
    </div>
  );
}

export function SecretField({
  id,
  label,
  value,
  onUpdate,
  configured,
  configuredLabel = 'Ключ сохранён',
  notConfiguredLabel = 'Ключ не задан',
  placeholder,
  helper,
  error,
  disabled,
  qa,
}: {
  id: string;
  label: string;
  value: string;
  onUpdate: (value: string) => void;
  configured: boolean;
  configuredLabel?: string;
  notConfiguredLabel?: string;
  placeholder?: string;
  helper?: ReactNode;
  error?: string | null;
  disabled?: boolean;
  qa?: string;
}) {
  return (
    <SettingsField label={label} htmlFor={id} helper={helper} error={error} fullWidth>
      <PasswordInput
        id={id}
        value={value}
        onUpdate={onUpdate}
        placeholder={
          placeholder ??
          (configured ? 'Сохранён — оставьте пустым, чтобы не менять' : 'Введите значение')
        }
        disabled={disabled}
        hideCopyButton
        showRevealTooltip
        validationState={error ? 'invalid' : undefined}
        qa={qa}
      />
      <span className={styles.secretMeta}>
        <Label theme={configured ? 'success' : 'clear'} size="xs" qa={qa ? `${qa}-state` : undefined}>
          {configured ? configuredLabel : notConfiguredLabel}
        </Label>
      </span>
    </SettingsField>
  );
}

export function EnabledSwitch({
  checked,
  onUpdate,
  disabled = false,
  disabledReason,
  loading = false,
  label = 'Интеграция включена',
  description,
  qa,
}: {
  checked: boolean;
  onUpdate: (checked: boolean) => void;
  disabled?: boolean;
  disabledReason?: string;
  loading?: boolean;
  label?: string;
  description?: ReactNode;
  qa?: string;
}) {
  const control = (
    <span className={styles.switchWrap}>
      <Switch
        checked={checked}
        onUpdate={onUpdate}
        disabled={disabled}
        loading={loading}
        content={label}
        qa={qa}
      />
    </span>
  );
  return (
    <div className={styles.switchRow}>
      {disabled && disabledReason ? (
        <Tooltip content={disabledReason} placement="top">
          {control}
        </Tooltip>
      ) : (
        control
      )}
      {description ? (
        <Text variant="caption-2" color="secondary">
          {description}
        </Text>
      ) : null}
    </div>
  );
}

export type SettingsCalloutTone = 'info' | 'warning' | 'danger' | 'success';

export function SettingsCallout({
  tone = 'info',
  title,
  children,
  actionLabel,
  onAction,
  qa = 'settings-callout',
}: {
  tone?: SettingsCalloutTone;
  title?: string;
  children: ReactNode;
  actionLabel?: string;
  onAction?: () => void;
  qa?: string;
}) {
  const toneClass =
    tone === 'warning'
      ? styles.calloutWarning
      : tone === 'danger'
        ? styles.calloutDanger
        : tone === 'success'
          ? styles.calloutSuccess
          : styles.calloutInfo;
  const icon =
    tone === 'success' ? CircleCheck : tone === 'danger' ? CircleXmark : tone === 'warning' ? TriangleExclamation : CircleInfo;
  return (
    <div
      className={`${styles.callout} ${toneClass}`}
      role={tone === 'danger' ? 'alert' : tone === 'success' ? 'status' : undefined}
      data-qa={qa}
    >
      <Icon data={icon} size={18} className={styles.calloutIcon} aria-hidden />
      <div className={styles.calloutContent}>
        {title ? <Text variant="body-1" className={styles.calloutTitle}>{title}</Text> : null}
        <Text variant="body-1" color="secondary" className={styles.calloutText}>
          {children}
        </Text>
        {actionLabel && onAction ? (
          <Button
            view="outlined"
            size="s"
            onClick={onAction}
            className={styles.calloutAction}
            qa={qa ? `${qa}-action` : undefined}
          >
            {actionLabel}
          </Button>
        ) : null}
      </div>
    </div>
  );
}

export interface ConnectionTestState {
  status: 'success' | 'error';
  message: string;
}

export function ConnectionTestResult({
  result,
  qa = 'connection-test-result',
}: {
  result: ConnectionTestState | null;
  qa?: string;
}) {
  if (!result) return null;
  const success = result.status === 'success';
  return (
    <div
      className={`${styles.inlineResult} ${success ? styles.inlineResultSuccess : styles.inlineResultError}`}
      role={success ? 'status' : 'alert'}
      data-qa={qa}
    >
      <Icon data={success ? CircleCheck : CircleXmark} size={16} aria-hidden />
      <Text variant="body-1" color={success ? 'positive' : 'danger'} className={styles.inlineResultText}>
        {result.message}
      </Text>
    </div>
  );
}

export function CopyableValue({
  value,
  qa,
  copyLabel = 'Копировать',
  disabled = false,
}: {
  value: string;
  qa?: string;
  copyLabel?: string;
  disabled?: boolean;
}) {
  const copy = async (): Promise<void> => {
    if (!value) return;
    try {
      await navigator.clipboard.writeText(value);
      notifySuccess('Скопировано');
    } catch {
      notifyError('Не удалось скопировать', 'Буфер обмена недоступен');
    }
  };

  return (
    <div className={styles.copyRow}>
      <TextInput
        value={value}
        readOnly
        className={styles.copyInput}
        qa={qa}
        controlProps={{ 'aria-label': 'Значение для копирования' }}
      />
      <Button
        view="outlined"
        onClick={() => void copy()}
        disabled={disabled || !value}
        qa={qa ? `${qa}-copy` : undefined}
      >
        <Icon data={Copy} size={16} />
        {copyLabel}
      </Button>
    </div>
  );
}

export function IntegrationSettingsSkeleton({ cards = 2 }: { cards?: number }) {
  return (
    <div className={styles.skeleton} role="status" aria-label="Загрузка настроек">
      <div className={styles.skeletonHeader}>
        <Skeleton className={styles.skeletonTitle} />
        <Skeleton className={styles.skeletonSubtitle} />
      </div>
      {Array.from({ length: cards }).map((_, index) => (
        <Card key={index} view="raised" className={`${styles.card} ${styles.skeletonCard}`}>
          <Skeleton className={styles.skeletonLineShort} />
          <Skeleton className={styles.skeletonLine} />
          <Skeleton className={styles.skeletonLine} />
        </Card>
      ))}
      <Text variant="caption-2" color="secondary">Загрузка…</Text>
    </div>
  );
}

export function DirtyIndicator({ dirty }: { dirty: boolean }) {
  if (!dirty) return null;
  return (
    <span className={styles.dirty} role="status" data-qa="unsaved-indicator">
      <Icon data={CircleInfo} size={14} aria-hidden />
      Есть несохранённые изменения
    </span>
  );
}

export function IntegrationActions({ children }: { children: ReactNode }) {
  return <div className={styles.actions}>{children}</div>;
}

export function formatIntegrationDateTime(value: string | null | undefined): string {
  if (!value) return '—';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleString('ru-RU', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export interface SettingsDirtyContextValue {
  tab: string;
  reportDirty: (tab: string, dirty: boolean) => void;
}

export const SettingsDirtyContext = createContext<SettingsDirtyContextValue | null>(null);

/** Registers the current tab dirty state in the SettingsPage navigation guard. */
export function useReportSettingsDirty(dirty: boolean): void {
  const context = useContext(SettingsDirtyContext);
  const reportDirty = context?.reportDirty;
  const tab = context?.tab;
  useEffect(() => {
    if (!reportDirty || !tab) return undefined;
    reportDirty(tab, dirty);
    return () => reportDirty(tab, false);
  }, [dirty, reportDirty, tab]);
}

export function useSettingsDirtyContext(): SettingsDirtyContextValue | null {
  return useContext(SettingsDirtyContext);
}

export function useDirtyMemo<T>(value: T): boolean {
  return useMemo(() => Boolean(value), [value]);
}
