'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useId, useMemo, useState } from 'react';
import {
  Button,
  Card,
  Checkbox,
  Icon,
  Label,
  Select,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Xmark } from '@gravity-ui/icons';
import { useAuthStore } from '../../../features/auth/model/auth-store';
import { hasRole } from '../../../shared/lib/permissions';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { errorToMessage } from '../../../shared/lib/form';
import { ConfirmDialog } from '../../../shared/ui';
import { AppDrawer as Drawer } from '../../../shared/ui/app-dialog';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { EmptyState, ErrorState } from '../../../shared/ui';
import type {
  DocumentNumberingResetPeriod,
  DocumentNumberingSavePayload,
  DocumentNumberingSetting,
} from '../../../entities/document-numbering';
import {
  useDocumentNumberingQuery,
  useResetDocumentNumberingMutation,
  useSaveDocumentNumberingMutation,
} from '../api/document-numbering-api';
import {
  NUMBERING_PLACEHOLDERS,
  RESET_PERIOD_LABELS,
  RESET_PERIOD_OPTIONS,
  SEPARATOR_OPTIONS,
  isPayloadDirty,
  payloadFromSetting,
  previewDocumentNumber,
  validateNumberingPayload,
  type NumberingValidation,
} from '../model/document-numbering-model';
import styles from './document-numbering.module.css';

function useRoutePermission(route: string): boolean {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  return hasRole({ roles }, 'admin') || permissions.includes(route);
}

export function DocumentNumberingTab({ onDirtyChange }: { onDirtyChange?: (dirty: boolean) => void } = {}) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const query = useDocumentNumberingQuery();
  const saveMutation = useSaveDocumentNumberingMutation();
  const resetMutation = useResetDocumentNumberingMutation();
  const canEdit = useRoutePermission('document-numbering/update');
  const canReset = useRoutePermission('document-numbering/reset');

  const [search, setSearch] = useState('');
  const [selected, setSelected] = useState<DocumentNumberingSetting | null>(null);
  const [draft, setDraft] = useState<DocumentNumberingSavePayload | null>(null);
  const [errors, setErrors] = useState<NumberingValidation>({});
  const [discardOpen, setDiscardOpen] = useState(false);
  const [resetTarget, setResetTarget] = useState<DocumentNumberingSetting | null>(null);
  const titleId = useId();

  const dirty = selected !== null && draft !== null && isPayloadDirty(selected, draft);

  useEffect(() => {
    onDirtyChange?.(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(() => {
    if (!dirty) return;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [dirty]);

  useEffect(() => () => onDirtyChange?.(false), [onDirtyChange]);

  const items = useMemo(() => query.data ?? [], [query.data]);
  const filtered = useMemo(() => {
    const term = search.trim().toLowerCase();
    if (term === '') return items;
    return items.filter(
      (item) =>
        item.label.toLowerCase().includes(term) ||
        item.documentType.toLowerCase().includes(term) ||
        item.template.toLowerCase().includes(term) ||
        item.example.toLowerCase().includes(term),
    );
  }, [items, search]);

  const openEdit = (setting: DocumentNumberingSetting) => {
    if (!canEdit) return;
    setSelected(setting);
    setDraft(payloadFromSetting(setting));
    setErrors({});
  };

  const closeDrawer = () => {
    setSelected(null);
    setDraft(null);
    setErrors({});
    setDiscardOpen(false);
  };

  const requestClose = () => {
    if (dirty) {
      setDiscardOpen(true);
      return;
    }
    closeDrawer();
  };

  const patchDraft = (patch: Partial<DocumentNumberingSavePayload>) => {
    setDraft((current) => (current === null ? current : { ...current, ...patch }));
    setErrors({});
  };

  const handleSave = async () => {
    if (!selected || !draft) return;
    const validation = validateNumberingPayload(draft);
    setErrors(validation);
    if (Object.keys(validation).length > 0) return;
    try {
      await saveMutation.mutateAsync({ documentType: selected.documentType, payload: draft });
      notifySuccess('Настройки нумерации сохранены', selected.label);
      closeDrawer();
    } catch (error) {
      notifyError('Не удалось сохранить нумерацию', errorToMessage(error));
    }
  };

  const handleReset = async () => {
    if (!resetTarget) return;
    try {
      await resetMutation.mutateAsync(resetTarget.documentType);
      notifySuccess('Нумерация сброшена к значениям по умолчанию', resetTarget.label);
      if (selected?.documentType === resetTarget.documentType) closeDrawer();
      setResetTarget(null);
    } catch (error) {
      notifyError('Не удалось сбросить нумерацию', errorToMessage(error));
      setResetTarget(null);
    }
  };

  const preview = draft ? previewDocumentNumber(draft) : '';
  const periodWarning =
    draft && selected && (draft.resetPeriod !== selected.resetPeriod || draft.startNumber !== selected.startNumber);

  const columns: TableColumnConfig<DocumentNumberingSetting>[] = [
    {
      id: 'document',
      name: 'Документ',
      template: (item) => (
        <div className={styles.docCell}>
          <span className={styles.docName}>{item.label}</span>
          <span className={styles.docMeta}>{item.documentType}</span>
        </div>
      ),
    },
    {
      id: 'template',
      name: 'Шаблон',
      template: (item) => <code className={styles.code}>{item.template}</code>,
    },
    {
      id: 'example',
      name: 'Пример номера',
      template: (item) => <span className={styles.example}>{item.example}</span>,
    },
    {
      id: 'resetPeriod',
      name: 'Период сброса',
      template: (item) => RESET_PERIOD_LABELS[item.resetPeriod] ?? item.resetPeriod,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (item) => (
        <div className={styles.statusBadges}>
          <Label theme={item.customized ? 'info' : 'normal'} size="s" qa={`numbering-status-${item.documentType}`}>
            {item.customized ? 'Кастомная' : 'По умолчанию'}
          </Label>
          <Label
            theme={item.enabled ? 'success' : 'warning'}
            size="s"
            qa={`numbering-enabled-status-${item.documentType}`}
          >
            {item.enabled ? 'Автонумерация включена' : 'Автонумерация выключена'}
          </Label>
        </div>
      ),
    },
    {
      id: 'actions',
      name: 'Действия',
      align: 'end',
      sticky: 'end',
      template: (item) => (
        <div className={styles.actions}>
          {canEdit ? (
            <Button view="outlined" size="s" onClick={() => openEdit(item)} qa={`numbering-edit-${item.documentType}`}>
              Настроить
            </Button>
          ) : (
            <Tooltip content="Недостаточно прав для изменения нумерации документов">
              <span tabIndex={0}>
                <Button view="outlined" size="s" disabled qa={`numbering-edit-${item.documentType}`}>
                  Настроить
                </Button>
              </span>
            </Tooltip>
          )}
        </div>
      ),
    },
  ];

  let content: React.ReactNode;
  if (query.isLoading) {
    content = <TableSkeleton rows={6} columns={5} label="Загрузка настроек нумерации" />;
  } else if (query.isError) {
    content = <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;
  } else if (items.length === 0) {
    content = <EmptyState title="Типы документов не найдены" description="Список видов документов пуст." />;
  } else if (filtered.length === 0) {
    content = (
      <EmptyState
        title="Ничего не найдено"
        description="Попробуйте изменить поисковый запрос."
        action={
          <Button view="outlined" onClick={() => setSearch('')}>
            Сбросить поиск
          </Button>
        }
      />
    );
  } else if (isMobile) {
    content = (
      <div className={styles.cards} data-qa="numbering-cards">
        {filtered.map((item) => (
          <Card key={item.documentType} view="raised" className={styles.mobileCard}>
            <div className={styles.mobileHead}>
              <div className={styles.docCell}>
                <span className={styles.docName}>{item.label}</span>
                <span className={styles.docMeta}>{item.documentType}</span>
              </div>
              <div className={styles.statusBadges}>
                <Label theme={item.customized ? 'info' : 'normal'} size="s">
                  {item.customized ? 'Кастомная' : 'По умолчанию'}
                </Label>
                <Label
                  theme={item.enabled ? 'success' : 'warning'}
                  size="s"
                  qa={`numbering-enabled-status-mobile-${item.documentType}`}
                >
                  {item.enabled ? 'Автонумерация включена' : 'Автонумерация выключена'}
                </Label>
              </div>
            </div>
            <div className={styles.mobileRow}><span>Шаблон</span><code className={styles.code}>{item.template}</code></div>
            <div className={styles.mobileRow}><span>Пример</span><span className={styles.example}>{item.example}</span></div>
            <div className={styles.mobileRow}><span>Сброс</span><span>{RESET_PERIOD_LABELS[item.resetPeriod]}</span></div>
            <div className={styles.mobileActions}>
              {canEdit ? (
                <Button view="outlined" size="m" onClick={() => openEdit(item)} qa={`numbering-edit-mobile-${item.documentType}`}>
                  Настроить
                </Button>
              ) : (
                <Tooltip content="Недостаточно прав для изменения нумерации документов">
                  <span tabIndex={0}>
                    <Button view="outlined" size="m" disabled>Настроить</Button>
                  </span>
                </Tooltip>
              )}
            </div>
          </Card>
        ))}
      </div>
    );
  } else {
    content = (
      <div className={styles.tableScroll}>
        <Table columns={columns} data={filtered} width="max" qa="numbering-table" />
      </div>
    );
  }

  return (
    <div className={styles.root} data-qa="document-numbering-tab">
      <Card view="raised" className={styles.toolbarCard}>
        <div className={styles.toolbar}>
          <div className={styles.toolbarText}>
            <Text as="h2" variant="subheader-2">Нумерация документов</Text>
            <Text color="secondary" variant="body-2">
              Шаблоны номеров для новых документов. Уже созданные документы не перенумеровываются.
            </Text>
          </div>
          <TextInput
            placeholder="Поиск по документу, шаблону или примеру"
            value={search}
            onUpdate={setSearch}
            hasClear
            qa="numbering-search"
          />
        </div>
      </Card>

      <Card view="raised" className={styles.tableCard}>
        {content}
      </Card>

      <Drawer
        open={selected !== null}
        onOpenChange={(nextOpen) => { if (!nextOpen) requestClose(); }}
        placement="right"
        size={560}
        contentOverflow="visible"
        contentClassName={styles.drawerPanel}
        className={styles.drawerRoot}
        aria-labelledby={titleId}
        qa="numbering-drawer"
      >
        {selected && draft ? (
          <div className={styles.drawerInner}>
            <header className={styles.drawerHeader}>
              <div className={styles.drawerTitleWrap}>
                <Text id={titleId} as="h2" variant="subheader-2">
                  Настройка нумерации · {selected.label}
                </Text>
                <Text color="secondary" variant="caption-1">{selected.documentType}</Text>
              </div>
              <Button view="flat" size="m" onClick={requestClose} aria-label="Закрыть" qa="numbering-close">
                <Button.Icon><Icon data={Xmark} size={18} aria-hidden /></Button.Icon>
              </Button>
            </header>
            <div className={styles.drawerBody}>
              <div className={styles.enabledRow}>
                <Checkbox
                  checked={draft.enabled}
                  onUpdate={(checked) => patchDraft({ enabled: checked })}
                  content="Использовать кастомную нумерацию для новых документов"
                  qa="numbering-enabled"
                />
              </div>
              <div className={styles.field}>
                <span className={styles.fieldLabel}>Шаблон номера</span>
                <TextInput
                  value={draft.template}
                  onUpdate={(value) => patchDraft({ template: value })}
                  validationState={errors.template ? 'invalid' : undefined}
                  errorMessage={errors.template}
                  placeholder="{prefix}{separator}{year}{separator}{number}"
                  qa="numbering-template"
                />
                <div className={styles.placeholders}>
                  {NUMBERING_PLACEHOLDERS.map((item) => (
                    <Button
                      key={item.token}
                      view="outlined"
                      size="s"
                      onClick={() => patchDraft({ template: `${draft.template}${item.token}` })}
                      qa={`numbering-placeholder-${item.token.slice(1, -1)}`}
                    >
                      {item.token}
                    </Button>
                  ))}
                </div>
                <Text color="secondary" variant="caption-1">
                  Плейсхолдеры: префикс, разделитель, год, две цифры года, месяц, порядковый номер. Можно добавлять произвольный текст.
                </Text>
              </div>
              <div className={styles.fieldGrid}>
                <div className={styles.field}>
                  <span className={styles.fieldLabel}>Префикс</span>
                  <TextInput
                    value={draft.prefix}
                    onUpdate={(value) => patchDraft({ prefix: value })}
                    validationState={errors.prefix ? 'invalid' : undefined}
                    errorMessage={errors.prefix}
                    qa="numbering-prefix"
                  />
                </div>
                <div className={styles.field}>
                  <span className={styles.fieldLabel}>Разделитель</span>
                  <Select
                    value={[draft.separator]}
                    options={SEPARATOR_OPTIONS}
                    onUpdate={(values) => patchDraft({ separator: values[0] ?? '-' })}
                    width="max"
                    qa="numbering-separator"
                  />
                </div>
                <div className={styles.field}>
                  <span className={styles.fieldLabel}>Ширина номера (1–10)</span>
                  <TextInput
                    type="number"
                    value={String(draft.padding)}
                    onUpdate={(value) => patchDraft({ padding: Number(value) || 0 })}
                    validationState={errors.padding ? 'invalid' : undefined}
                    errorMessage={errors.padding}
                    qa="numbering-padding"
                  />
                </div>
                <div className={styles.field}>
                  <span className={styles.fieldLabel}>Начальный номер</span>
                  <TextInput
                    type="number"
                    value={String(draft.startNumber)}
                    onUpdate={(value) => patchDraft({ startNumber: Number(value) || 0 })}
                    validationState={errors.startNumber ? 'invalid' : undefined}
                    errorMessage={errors.startNumber}
                    qa="numbering-start"
                  />
                </div>
              </div>
              <div className={styles.field}>
                <span className={styles.fieldLabel}>Период сброса нумерации</span>
                <Select
                  value={[draft.resetPeriod]}
                  options={RESET_PERIOD_OPTIONS}
                  onUpdate={(values) => {
                    const next = values[0] as DocumentNumberingResetPeriod | undefined;
                    if (next) patchDraft({ resetPeriod: next });
                  }}
                  width="max"
                  qa="numbering-reset-period"
                />
              </div>
              <div className={styles.previewBox} aria-live="polite">
                <span className={styles.previewLabel}>Пример номера</span>
                <code className={styles.previewValue} data-qa="numbering-preview">{preview}</code>
              </div>
              <div className={styles.warning} role="note">
                <Text variant="body-2">
                  Изменение шаблона не перенумеровывает существующие документы. Изменение периода сброса или начального номера влияет только на новые документы и новые периоды.
                </Text>
                {!draft.enabled ? (
                  <Text variant="body-2" color="warning" qa="numbering-disabled-warning">
                    Автонумерация выключена: новые документы этого типа нумеруются вручную, даже если шаблон сохранён. Включите переключатель, чтобы номер из настроек подставлялся автоматически.
                  </Text>
                ) : null}
                {periodWarning ? (
                  <Text variant="body-2" color="warning">
                    Период сброса или начальный номер изменены — проверьте пример и подтвердите сохранение.
                  </Text>
                ) : null}
              </div>
            </div>
            <footer className={styles.drawerFooter}>
              {selected.customized && canReset ? (
                <Button
                  view="outlined"
                  size="m"
                  onClick={() => setResetTarget(selected)}
                  disabled={resetMutation.isPending}
                  qa="numbering-reset"
                >
                  Сбросить к значениям по умолчанию
                </Button>
              ) : null}
              <div className={styles.footerActions}>
                <Button view="outlined" size="m" onClick={requestClose} qa="numbering-cancel">Отмена</Button>
                <Button view="action" size="m" loading={saveMutation.isPending} onClick={() => void handleSave()} qa="numbering-save">
                  Сохранить
                </Button>
              </div>
            </footer>
          </div>
        ) : null}
      </Drawer>

      <ConfirmDialog
        open={discardOpen}
        title="Закрыть без сохранения?"
        message="Изменения настроек нумерации не сохранены и будут потеряны."
        confirmLabel="Закрыть без сохранения"
        cancelLabel="Остаться"
        danger
        onConfirm={closeDrawer}
        onClose={() => setDiscardOpen(false)}
        qa="numbering-discard-confirm"
      />

      <ConfirmDialog
        open={resetTarget !== null}
        title="Сбросить нумерацию?"
        message={`Настройки для «${resetTarget?.label ?? ''}» вернутся к значениям по умолчанию. Существующие документы не изменятся.`}
        confirmLabel="Сбросить"
        cancelLabel="Отмена"
        danger
        loading={resetMutation.isPending}
        onConfirm={() => void handleReset()}
        onClose={() => setResetTarget(null)}
        qa="numbering-reset-confirm"
      />
    </div>
  );
}
