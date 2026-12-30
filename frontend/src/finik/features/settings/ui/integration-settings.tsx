'use client';

import { useId, useState, type ReactNode } from 'react';
import { Alert, Button, Icon, Label, Skeleton, Text, TextInput } from '@gravity-ui/uikit';
import { CircleCheck, CircleInfo, Eye, EyeSlash, TriangleExclamation } from '@gravity-ui/icons';
import { ContentCard, ErrorState } from '../../../shared/ui';
import clsx from 'clsx';
import styles from './integration-settings.module.css';

export type IntegrationStatusTheme = 'success' | 'warning' | 'danger' | 'info' | 'clear';

export interface IntegrationStatus {
  label: string;
  theme: IntegrationStatusTheme;
}

export function IntegrationSettingsHeader({
  title,
  subtitle,
  status,
  dirty = false,
  statusQa = 'integration-status-badge',
  dirtyQa = 'integration-unsaved-indicator',
}: {
  title: string;
  subtitle: string;
  status: IntegrationStatus;
  dirty?: boolean;
  statusQa?: string;
  dirtyQa?: string;
}) {
  return (
    <header className={styles.header}>
      <div className={styles.headerText}>
        <Text as="h2" variant="header-2">{title}</Text>
        <Text color="secondary" variant="body-2">{subtitle}</Text>
      </div>
      <div className={styles.headerBadges} role="status" aria-label={`Статус интеграции ${title}`}>
        <Label theme={status.theme} size="m" qa={statusQa}>{status.label}</Label>
        {dirty ? (
          <Label theme="info" size="m" qa={dirtyQa}>Есть несохранённые изменения</Label>
        ) : null}
      </div>
    </header>
  );
}

export function SettingsSectionCard({
  title,
  description,
  actions,
  children,
  qa,
  id,
  ariaLabel,
  className,
}: {
  title?: string;
  description?: string;
  actions?: ReactNode;
  children: ReactNode;
  qa?: string;
  id?: string;
  ariaLabel?: string;
  className?: string;
}) {
  const generatedId = useId();
  const headingId = id ? `${id}-title` : `${generatedId}-title`;
  return (
    <section
      className={clsx(styles.section, className)}
      data-qa={qa}
      aria-labelledby={title ? headingId : undefined}
      aria-label={title ? undefined : ariaLabel}
    >
      <ContentCard className={styles.card}>
        <div className={styles.cardBody}>
          {title || actions ? (
            <div className={styles.cardHead}>
              <div className={styles.cardHeadText}>
                {title ? (
                  <Text as="h3" id={headingId} variant="subheader-2">{title}</Text>
                ) : null}
                {description ? (
                  <Text color="secondary" variant="body-2">{description}</Text>
                ) : null}
              </div>
              {actions ? <div className={styles.cardActions}>{actions}</div> : null}
            </div>
          ) : null}
          {children}
        </div>
      </ContentCard>
    </section>
  );
}

export function SettingsFieldGrid({ children }: { children: ReactNode }) {
  return <div className={styles.fieldGrid}>{children}</div>;
}

export function SettingsField({
  label,
  htmlFor,
  helper,
  error,
  required,
  children,
}: {
  label: string;
  htmlFor?: string;
  helper?: ReactNode;
  error?: string | null;
  required?: boolean;
  children: ReactNode;
}) {
  return (
    <div className={styles.field}>
      <label className={styles.fieldLabel} htmlFor={htmlFor}>
        {label}
        {required ? <span className={styles.requiredMark} aria-hidden="true">*</span> : null}
      </label>
      {children}
      {error ? (
        <Text color="danger" variant="body-1" className={styles.fieldError} role="alert">{error}</Text>
      ) : helper ? (
        <Text color="secondary" variant="body-1" className={styles.fieldHelper}>{helper}</Text>
      ) : null}
    </div>
  );
}

export function SecretField({
  id,
  label,
  value,
  onUpdate,
  configured = false,
  placeholder,
  helper = 'Оставьте пустым, чтобы не менять сохранённое значение.',
  savedLabel = 'Ключ сохранён',
  error,
  qa,
  toggleQa,
  savedQa,
  disabled,
  required,
  autoFocus,
}: {
  id: string;
  label: string;
  value: string;
  onUpdate: (value: string) => void;
  configured?: boolean;
  placeholder?: string;
  helper?: ReactNode;
  savedLabel?: string;
  error?: string | null;
  qa?: string;
  toggleQa?: string;
  savedQa?: string;
  disabled?: boolean;
  required?: boolean;
  autoFocus?: boolean;
}) {
  const [visible, setVisible] = useState(false);
  const helperId = `${id}-helper`;
  return (
    <SettingsField label={label} htmlFor={id} error={error} required={required}>
      <div className={styles.secretRow}>
        <TextInput
          id={id}
          type={visible ? 'text' : 'password'}
          autoComplete="off"
          value={value}
          onUpdate={onUpdate}
          placeholder={placeholder ?? (configured ? 'Сохранено — введите новое значение' : 'Введите значение')}
          disabled={disabled}
          className={styles.secretInput}
          controlProps={{ 'aria-describedby': helperId, autoFocus }}
          qa={qa}
        />
        <Button
          view="flat"
          size="m"
          className={styles.secretToggle}
          aria-label={visible ? 'Скрыть секрет' : 'Показать секрет'}
          onClick={() => setVisible((current) => !current)}
          qa={toggleQa}
        >
          <Icon data={visible ? EyeSlash : Eye} size={16} aria-hidden="true" />
        </Button>
      </div>
      <div className={styles.fieldMeta} id={helperId}>
        {configured ? (
          <Label size="xs" theme="success" qa={savedQa}>{savedLabel}</Label>
        ) : (
          <Label size="xs" theme="warning">Не сохранён</Label>
        )}
        {helper ? <Text color="secondary" variant="caption-1">{helper}</Text> : null}
      </div>
    </SettingsField>
  );
}

export function SettingsCallout({
  theme = 'info',
  title,
  children,
  actionLabel,
  onAction,
  actionQa,
  qa,
}: {
  theme?: 'info' | 'warning' | 'danger' | 'success';
  title?: string;
  children: ReactNode;
  actionLabel?: string;
  onAction?: () => void;
  actionQa?: string;
  qa?: string;
}) {
  const icon = theme === 'success'
    ? CircleCheck
    : theme === 'warning' || theme === 'danger'
      ? TriangleExclamation
      : CircleInfo;
  return (
    <div data-qa={qa} className={styles.calloutWrap}>
      <Alert
        theme={theme}
        view="outlined"
        className={styles.callout}
        message={
          <div className={styles.calloutContent}>
            {title ? <Text variant="subheader-2" as="div">{title}</Text> : null}
            <div className={styles.calloutBody}>
              <Icon data={icon} size={16} aria-hidden="true" />
              <Text color="secondary" variant="body-1">{children}</Text>
            </div>
            {actionLabel && onAction ? (
              <div className={styles.calloutActions}>
                <Button view="outlined" size="s" onClick={onAction} qa={actionQa}>
                  {actionLabel}
                </Button>
              </div>
            ) : null}
          </div>
        }
      />
    </div>
  );
}

export function SettingsLoadingSkeleton({ cards = 2, qa }: { cards?: number; qa?: string }) {
  return (
    <div className={styles.root} data-qa={qa}>
      <Skeleton className={styles.headerSkeleton} width="40%" height={32} />
      {Array.from({ length: cards }, (_, index) => (
        <ContentCard key={index} className={styles.loadingCard}>
          <div className={styles.loadingRows}>
            <Skeleton width="30%" height={24} />
            <Skeleton width="100%" height={40} />
            <Skeleton width="90%" height={40} />
          </div>
        </ContentCard>
      ))}
    </div>
  );
}

export function IntegrationErrorState({
  message,
  onRetry,
}: {
  message: string;
  onRetry: () => void;
}) {
  return <ErrorState message={message} onRetry={onRetry} />;
}
