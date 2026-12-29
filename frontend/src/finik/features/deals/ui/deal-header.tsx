'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useState, type ReactNode } from 'react';

import { Button, DropdownMenu, Label, TextInput, Tooltip } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import {
  ArrowUpFromLine,
  Copy,
  EllipsisVertical,
  FileText,
  Pencil,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import {
  DEAL_STATUS_LABELS,
  DEAL_STATUS_THEMES,
  type Deal,
} from '../../../entities/deal';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError } from '../../../shared/lib/toasts';
import styles from './deal-detail.module.css';

export type DealHeaderPrimaryAction = 'create-invoice' | null;

interface GuardedProps {
  disabledReason?: string | null;
  children: ReactNode;
}

function DisabledTooltip({ disabledReason, children }: GuardedProps) {
  if (!disabledReason) return <>{children}</>;
  return (
    <Tooltip content={disabledReason} disablePortal>
      <span className={styles.disabledWrap} tabIndex={0}>
        {children}
      </span>
    </Tooltip>
  );
}

export interface DealHeaderProps {
  deal: Deal;
  canManage: boolean;
  documentEnabled: boolean;
  counterpartyEnabled: boolean;
  uisEnabled: boolean;
  primaryAction: DealHeaderPrimaryAction;
  uploading?: boolean;
  onNavigateDeals: () => void;
  onSaveTitle: (title: string) => Promise<void>;
  onTitleDirtyChange: (dirty: boolean) => void;
  onOpenForm: () => void;
  onOpenDocumentModal: () => void;
  onUploadDocument: () => void;
  onOpenInvoiceForm: () => void;
  onRequestDelete: () => void;
  onCopyLink: () => void;
}

export function DealHeader({
  deal,
  canManage,
  documentEnabled,
  counterpartyEnabled,
  uisEnabled,
  primaryAction,
  uploading = false,
  onNavigateDeals,
  onSaveTitle,
  onTitleDirtyChange,
  onOpenForm,
  onOpenDocumentModal,
  onUploadDocument,
  onOpenInvoiceForm,
  onRequestDelete,
  onCopyLink,
}: DealHeaderProps) {
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState(deal.title);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const dirty = editing && draft !== deal.title;

  useEffect(() => {
    onTitleDirtyChange(dirty);
  }, [dirty, onTitleDirtyChange]);

  useEffect(() => {
    return () => onTitleDirtyChange(false);
  }, [onTitleDirtyChange]);

  const startEdit = () => {
    if (!canManage || saving) return;
    setDraft(deal.title);
    setError(null);
    setEditing(true);
  };

  const cancelEdit = () => {
    if (saving) return;
    setEditing(false);
    setDraft(deal.title);
    setError(null);
  };

  const saveTitle = async () => {
    if (!canManage || saving) return;
    const trimmed = draft.trim();
    if (trimmed === '') {
      setError('Введите название сделки');
      return;
    }
    if (trimmed.length > 255) {
      setError('Название не должно превышать 255 символов');
      return;
    }
    if (trimmed === deal.title) {
      setEditing(false);
      setDraft(deal.title);
      setError(null);
      return;
    }

    setSaving(true);
    setError(null);
    try {
      await onSaveTitle(trimmed);
      setEditing(false);
      setDraft(trimmed);
    } catch (caught) {
      const message = errorToMessage(caught);
      setError(message);
      notifyError('Не удалось сохранить название', message);
    } finally {
      setSaving(false);
    }
  };

  const readOnlyReason = !canManage ? 'Только просмотр: недостаточно прав' : null;
  const documentDisabledReason = !documentEnabled
    ? 'Модуль документов отключён'
    : readOnlyReason;

  const documentMenuItems: DropdownMenuItem[] = [
    {
      text: 'Сгенерировать документ',
      iconStart: <FileText width={16} height={16} aria-hidden />,
      action: onOpenDocumentModal,
      disabled: !canManage || uploading,
      title: documentDisabledReason ?? undefined,
      qa: 'deal-document-open',
    },
    {
      text: uploading ? 'Загрузка документа…' : 'Загрузить документ',
      iconStart: <ArrowUpFromLine width={16} height={16} aria-hidden />,
      action: onUploadDocument,
      disabled: !canManage || uploading,
      title: documentDisabledReason ?? undefined,
      qa: 'deal-document-upload-header',
    },
  ];

  const overflowItems: Array<DropdownMenuItem | DropdownMenuItem[]> = [
    {
      text: 'Копировать ссылку',
      iconStart: <Copy width={16} height={16} aria-hidden />,
      action: onCopyLink,
      qa: 'deal-copy-link',
    },
  ];

  const extraCounterpartyItems: DropdownMenuItem[] = [];
  if (counterpartyEnabled && deal.counterparty) {
    const counterparty = deal.counterparty;
    extraCounterpartyItems.push({
      text: 'Открыть контрагента',
      href: `#/counterparties/${counterparty.id}`,
      qa: 'deal-open-counterparty',
    });
    if (counterparty.email) {
      extraCounterpartyItems.push({
        text: 'Написать',
        href: `mailto:${counterparty.email}`,
        qa: 'deal-email-counterparty',
      });
    }
    if (counterparty.phone && !uisEnabled) {
      extraCounterpartyItems.push({
        text: 'Позвонить',
        href: `tel:${counterparty.phone}`,
        qa: 'deal-phone-counterparty',
      });
    }
  }
  if (extraCounterpartyItems.length > 0) {
    overflowItems.push(extraCounterpartyItems);
  }
  overflowItems.push({
    text: 'Удалить сделку',
    iconStart: <TrashBin width={16} height={16} aria-hidden />,
    theme: 'danger',
    disabled: !canManage,
    title: readOnlyReason ?? undefined,
    action: onRequestDelete,
    qa: 'deal-delete',
  } as DropdownMenuItem);

  const terminalStatus = deal.status === 'won' || deal.status === 'lost';

  return (
    <>
      <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
        <a
          href="#/deals"
          className={styles.crumbLink}
          onClick={(event) => {
            event.preventDefault();
            onNavigateDeals();
          }}
        >
          Сделки
        </a>
        <span className={styles.crumbSeparator} aria-hidden>
          →
        </span>
        <span className={styles.crumbCurrent} aria-current="page">
          Сделка #{deal.id}
        </span>
      </nav>

      <header className={styles.header}>
        <div className={styles.titleBlock}>
          {editing ? (
            <div className={styles.titleEditRow}>
              <div className={styles.titleEditField}>
                <TextInput
                  value={draft}
                  onUpdate={(value) => {
                    setDraft(value);
                    if (error) setError(null);
                  }}
                  onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                      event.preventDefault();
                      void saveTitle();
                    } else if (event.key === 'Escape') {
                      event.preventDefault();
                      cancelEdit();
                    }
                  }}
                  size="l"
                  autoFocus
                  disabled={saving}
                  placeholder="Название сделки"
                  aria-label="Название сделки"
                  validationState={error ? 'invalid' : undefined}
                  errorMessage={error ?? undefined}
                  qa="deal-title-input"
                  className={styles.titleInput}
                />
              </div>
              <Button
                view="outlined"
                size="m"
                loading={saving}
                disabled={saving || draft.trim() === ''}
                onClick={() => void saveTitle()}
                qa="deal-title-save"
              >
                Сохранить
              </Button>
              <Button
                view="flat"
                size="m"
                disabled={saving}
                onClick={cancelEdit}
                qa="deal-title-cancel"
              >
                Отмена
              </Button>
              {dirty ? (
                <Label size="s" theme="warning" qa="deal-title-dirty">
                  Не сохранено
                </Label>
              ) : null}
            </div>
          ) : (
            <div className={styles.titleRow}>
              <h1 className={styles.title}>
                {canManage ? (
                  <button
                    type="button"
                    className={styles.titleTrigger}
                    onClick={startEdit}
                    aria-label={`Редактировать название: ${deal.title}`}
                  >
                    {deal.title}
                  </button>
                ) : (
                  <span>{deal.title}</span>
                )}
              </h1>
              <DisabledTooltip disabledReason={readOnlyReason}>
                <Button
                  view="flat"
                  size="s"
                  disabled={!canManage}
                  onClick={startEdit}
                  aria-label="Редактировать название"
                  qa="deal-title-edit"
                >
                  <Pencil width={16} height={16} aria-hidden />
                </Button>
              </DisabledTooltip>
            </div>
          )}

          <div className={styles.meta}>
            {terminalStatus ? (
              <Label
                size="xs"
                theme={DEAL_STATUS_THEMES[deal.status]}
                qa="deal-status-badge"
              >
                {DEAL_STATUS_LABELS[deal.status]}
              </Label>
            ) : null}
            <span className={styles.metaText}>
              {deal.stage?.name ?? 'Без стадии'}
              {deal.pipeline ? ` · ${deal.pipeline.name}` : ''}
            </span>
          </div>
        </div>

        <div className={styles.actions} data-qa="deal-header-actions">
          <DisabledTooltip disabledReason={documentDisabledReason}>
            <DropdownMenu
              items={documentMenuItems}
              disabled={documentDisabledReason !== null}
              renderSwitcher={(props) => (
                <Button
                  {...props}
                  view="outlined"
                  aria-haspopup="menu"
                  disabled={documentDisabledReason !== null}
                  qa="deal-documents-menu"
                >
                  <FileText width={16} height={16} aria-hidden />
                  Документы
                </Button>
              )}
            />
          </DisabledTooltip>

          <DisabledTooltip disabledReason={readOnlyReason}>
            <Button
              view="outlined"
              disabled={!canManage}
              onClick={onOpenForm}
              qa="deal-edit"
            >
              <Pencil width={16} height={16} aria-hidden />
              Изменить
            </Button>
          </DisabledTooltip>

          {primaryAction === 'create-invoice' ? (
            <Button
              view="action"
              onClick={onOpenInvoiceForm}
              qa="deal-invoice-open"
            >
              <Plus width={16} height={16} aria-hidden />
              Создать счёт
            </Button>
          ) : null}

          <DropdownMenu
            items={overflowItems}
            renderSwitcher={(props) => (
              <Button
                {...props}
                view="flat"
                aria-haspopup="menu"
                aria-label="Дополнительные действия со сделкой"
                qa="deal-more-actions"
              >
                <EllipsisVertical width={16} height={16} aria-hidden />
              </Button>
            )}
          />
        </div>
      </header>
    </>
  );
}
