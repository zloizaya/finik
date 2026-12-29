'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Skeleton, Text } from '@gravity-ui/uikit';
import { AppDrawer } from '../../shared/ui/app-dialog';
import { apiRequest, apiUpload } from '../../shared/api/http-client';
import { errorToMessage } from '../../shared/lib/form';
import { today } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, ErrorState } from '../../shared/ui';
import { useMeQuery } from '../../features/auth/api/auth-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useDealCustomFieldsQuery } from '../../features/deals/api/deal-custom-fields-api';
import {
  useDealFeedQuery,
  useDealHistoryQuery,
  useDealItemsQuery,
  useDealPaymentsQuery,
  useDealPipelinesQuery,
  useDealQuery,
  useDealTagsQuery,
  useDealTypesQuery,
  useDeleteDealMutation,
  useUpdateDealMutation,
} from '../../features/deals/api/deals-api';
import { useDealCustomReferenceData } from '../../features/deals/lib/use-deal-custom-reference-data';
import { isDealCustomFieldVisible } from '../../entities/deal-custom-field';
import { invoiceFromApi, type Invoice } from '../../entities/invoice';
import type { DealStage } from '../../entities/deal';
import { useCurrencyCodesQuery } from '../../features/currency/api/currencies-api';
import { useContactQuery } from '../../features/contacts/api/contacts-api';
import {
  currentDealId,
  navigateToDeals,
} from '../../app/router';
import {
  dealTabStateFromHash,
  normalizeDealHashTab,
  writeDealTabToHash,
  type DealActivitySegment,
  type DealTabId,
} from '../../features/deals/lib/deal-tabs';
import { dealMinorUnits } from '../../features/deals/ui/deal-money';
import { DealProgressSteps } from '../../features/deals/ui/deal-progress-steps';
import { DealDocumentModal } from '../../features/deals/ui/deal-document-modal';
import { DealFormModal } from '../../features/deals/ui/deal-form-modal';
import { DealHistoryTab } from '../../features/deals/ui/deal-history-tab';
import { DealItemsTab } from '../../features/deals/ui/deal-items-tab';
import { DealPaymentDialog } from '../../features/deals/ui/deal-payment-dialog';
import { DealHeader } from '../../features/deals/ui/deal-header';
import {
  DealMobileFinanceBar,
  DealSidebar,
  DealSidebarContent,
  type DealSidebarProps,
} from '../../features/deals/ui/deal-sidebar';
import { DealTabBar, type DealTabItem } from '../../features/deals/ui/deal-tabs';
import { DealActivitiesTab } from '../../features/deals/ui/deal-activities-tab';
import { DealInvoicesTab } from '../../features/deals/ui/deal-invoices-tab';
import { DealDocumentsTab, type DealFeedDocument } from '../../features/deals/ui/deal-documents-tab';
import { DealPaymentsTab } from '../../features/deals/ui/deal-payments-tab';
import { InvoiceFormModal } from '../../features/invoices/ui/invoice-form-modal';
import { DealEmptyState } from '../../features/deals/ui/deal-empty-state';
import styles from '../../features/deals/ui/deal-detail.module.css';

function asDocument(raw: Record<string, unknown>): DealFeedDocument {
  return raw as unknown as DealFeedDocument;
}

function DealPageSkeleton() {
  return (
    <div
      className={styles.page}
      role="status"
      aria-busy="true"
      aria-label="Загрузка сделки"
      data-qa="deal-detail-skeleton"
    >
      <Skeleton width={180} height={16} />
      <div className={styles.skeletonHeader}>
        <Skeleton width={320} height={32} />
        <Skeleton width={240} height={16} />
      </div>
      <div className={styles.layout}>
        <div className={styles.main}>
          <Skeleton width="100%" height={44} />
          <Skeleton width="100%" height={300} />
        </div>
        <div className={styles.sideDesktop}>
          <Skeleton width="100%" height={420} />
        </div>
      </div>
      <span className={styles.srOnly}>Загрузка сделки…</span>
    </div>
  );
}

/** Деталка сделки: шапка, этапы, правая колонка и вкладки. */
export function DealDetailPage() {
  const [, setHashTick] = useState(0);
  const initialTabState = useMemo(() => dealTabStateFromHash(), []);
  const [activeTab, setActiveTab] = useState<DealTabId>(initialTabState.tab);
  const [activitySegment, setActivitySegment] = useState<DealActivitySegment>(
    initialTabState.segment,
  );

  useEffect(() => {
    const sync = () => {
      setHashTick((value) => value + 1);
      const state = dealTabStateFromHash();
      if (state.legacyRedirect && typeof window !== 'undefined') {
        const normalized = normalizeDealHashTab(window.location.hash);
        if (normalized !== window.location.hash) {
          window.history.replaceState(null, '', normalized);
        }
      }
      setActiveTab(state.tab);
      setActivitySegment(state.segment);
    };
    sync();
    window.addEventListener('hashchange', sync);
    return () => window.removeEventListener('hashchange', sync);
  }, []);

  const id = currentDealId();
  const queryClient = useQueryClient();
  const dealEnabled = useModuleEnabled('deal');
  const projectEnabled = useModuleEnabled('project');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const taskEnabled = useModuleEnabled('task');
  const documentEnabled = useModuleEnabled('document');
  const invoiceEnabled = useModuleEnabled('invoice');
  const contractEnabled = useModuleEnabled('contract');
  const uisEnabled = useModuleEnabled('uis');
  const imboxEnabled = useModuleEnabled('imbox');

  const dealQuery = useDealQuery(id);
  const feedQuery = useDealFeedQuery(id);
  const dealPaymentsQuery = useDealPaymentsQuery(id, { enabled: invoiceEnabled });
  const historyQuery = useDealHistoryQuery(id);
  const itemsQuery = useDealItemsQuery(id, { enabled: dealEnabled });
  const currencyCodesQuery = useCurrencyCodesQuery();
  const pipelinesQuery = useDealPipelinesQuery();
  const typesQuery = useDealTypesQuery();
  const tagsQuery = useDealTagsQuery();
  const customFieldsQuery = useDealCustomFieldsQuery({ enabled: dealEnabled });
  const meQuery = useMeQuery(true);
  const roles = meQuery.data?.roles ?? [];
  const canManage = roles.includes('admin') || roles.includes('manager');
  const canPickUsers = useAuthStore((state) => state.grants.users === true);

  const updateMutation = useUpdateDealMutation();
  const deleteMutation = useDeleteDealMutation();

  const [formOpen, setFormOpen] = useState(false);
  const [documentOpen, setDocumentOpen] = useState(false);
  const [invoiceOpen, setInvoiceOpen] = useState(false);
  const [dealPaymentOpen, setDealPaymentOpen] = useState(false);
  const [dealPaymentInvoice, setDealPaymentInvoice] = useState<Invoice | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [uploadError, setUploadError] = useState<string | null>(null);
  const uploadInputRef = useRef<HTMLInputElement | null>(null);

  const [pendingStageId, setPendingStageId] = useState<number | null>(null);
  const [confirmStage, setConfirmStage] = useState<DealStage | null>(null);
  const [titleDirty, setTitleDirty] = useState(false);
  const [itemsDirty, setItemsDirty] = useState(false);
  const [pendingLeave, setPendingLeave] = useState<(() => void) | null>(null);
  const [pendingTab, setPendingTab] = useState<DealTabId | null>(null);
  const [propertiesOpen, setPropertiesOpen] = useState(false);

  const deal = dealQuery.data;
  const feed = feedQuery.data;
  const payments = dealPaymentsQuery.data?.items ?? [];
  const paymentSummary = dealPaymentsQuery.data?.summary ?? null;
  const contactId = deal?.contactId ?? null;
  const contactQuery = useContactQuery(contactEnabled ? contactId : null);

  const customCardFields = useMemo(
    () =>
      (customFieldsQuery.data ?? []).filter((field) =>
        isDealCustomFieldVisible(field, 'card'),
      ),
    [customFieldsQuery.data],
  );
  const customReferenceData = useDealCustomReferenceData(
    customCardFields,
    deal?.customFields,
  );

  const invoices = useMemo<Invoice[]>(() => {
    if (!feed) return [];
    return feed.invoices.map((raw) =>
      invoiceFromApi(raw as unknown as Parameters<typeof invoiceFromApi>[0]),
    );
  }, [feed]);

  const documents = useMemo<DealFeedDocument[]>(
    () => (feed?.documents ?? []).map((raw) => asDocument(raw as Record<string, unknown>)),
    [feed],
  );

  const invalidateDealData = useCallback(() => {
    if (id === null) return;
    void queryClient.invalidateQueries({ queryKey: ['deal', id] });
    void queryClient.invalidateQueries({ queryKey: ['deal', id, 'feed'] });
    void queryClient.invalidateQueries({ queryKey: ['deal', id, 'history'] });
    void queryClient.invalidateQueries({ queryKey: ['deal', id, 'items'] });
    void queryClient.invalidateQueries({ queryKey: ['deal', id, 'payments'] });
    void queryClient.invalidateQueries({ queryKey: ['deal', id, 'postings'] });
    void queryClient.invalidateQueries({ queryKey: ['deals'] });
  }, [id, queryClient]);

  const dirty = titleDirty || itemsDirty;
  const dirtyRef = useRef(dirty);
  useEffect(() => {
    dirtyRef.current = dirty;
  }, [dirty]);

  useEffect(() => {
    const resetHiddenTab = () => {
      if (
        ((activeTab === 'invoices' || activeTab === 'payments') && !invoiceEnabled) ||
        (activeTab === 'documents' && !documentEnabled)
      ) {
        setActiveTab('activities');
        writeDealTabToHash('activities', activitySegment);
      }
    };
    resetHiddenTab();
  }, [activeTab, activitySegment, documentEnabled, invoiceEnabled]);

  useEffect(() => {
    if (!dirty) return;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [dirty]);

  useEffect(() => {
    if (!dirty) return;
    const handleClick = (event: MouseEvent) => {
      if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey
      ) {
        return;
      }
      const target = event.target instanceof Element ? event.target.closest('a[href]') : null;
      if (!(target instanceof HTMLAnchorElement)) return;
      if (target.target === '_blank' || target.hasAttribute('download')) return;
      const href = target.getAttribute('href');
      if (!href || !href.startsWith('#/')) return;
      const currentPath = window.location.hash.replace(/^#/, '').split('?')[0];
      const nextPath = href.replace(/^#/, '').split('?')[0];
      if (nextPath === currentPath) return;
      event.preventDefault();
      event.stopPropagation();
      setPendingLeave(() => () => {
        window.location.hash = href;
      });
    };
    document.addEventListener('click', handleClick, true);
    return () => document.removeEventListener('click', handleClick, true);
  }, [dirty]);

  const requestNavigation = (action: () => void) => {
    if (dirtyRef.current) {
      setPendingLeave(() => action);
      return;
    }
    action();
  };

  const confirmLeave = () => {
    const action = pendingLeave;
    setPendingLeave(null);
    setTitleDirty(false);
    setItemsDirty(false);
    action?.();
  };

  const invoiceDealPrefill = useMemo(() => {
    if (deal) {
      return {
        counterpartyId: deal.counterpartyId,
        contactId: deal.contactId,
        projectId: deal.projectId,
        contractId: deal.contractId,
        loading: dealQuery.isLoading,
      };
    }
    if (dealQuery.isLoading) {
      return {
        counterpartyId: null,
        contactId: null,
        projectId: null,
        contractId: null,
        loading: true,
      };
    }
    return null;
  }, [deal, dealQuery.isLoading]);

  const saveTitle = async (title: string) => {
    if (!deal) return;
    await updateMutation.mutateAsync({ id: deal.id, payload: { title } });
    notifySuccess('Название сделки изменено', title);
    invalidateDealData();
  };

  const changeStage = async (stage: DealStage) => {
    if (!deal) return;
    setPendingStageId(stage.id);
    try {
      await updateMutation.mutateAsync({ id: deal.id, payload: { stageId: stage.id } });
      notifySuccess('Этап изменён', stage.name);
      invalidateDealData();
    } catch (error) {
      notifyError('Не удалось сменить этап', errorToMessage(error));
    } finally {
      setPendingStageId(null);
    }
  };

  const requestStageChange = (stage: DealStage) => {
    if (!deal || !canManage || updateMutation.isPending || pendingStageId !== null) return;
    if (stage.id === deal.stageId) return;
    if (stage.group === 'won' || stage.group === 'lost') {
      setConfirmStage(stage);
      return;
    }
    void changeStage(stage);
  };

  const toggleAutomation = async (paused: boolean) => {
    if (!deal) return;
    try {
      await updateMutation.mutateAsync({ id: deal.id, payload: { automationPaused: paused } });
      notifySuccess(
        paused ? 'Автоматизация приостановлена' : 'Автоматизация включена',
      );
      invalidateDealData();
    } catch (error) {
      notifyError('Не удалось изменить автоматизацию', errorToMessage(error));
      throw error;
    }
  };

  const assignResponsible = async (userId: number) => {
    if (!deal) return;
    try {
      await updateMutation.mutateAsync({ id: deal.id, payload: { responsibleId: userId } });
      notifySuccess('Ответственный назначен');
      invalidateDealData();
    } catch (error) {
      notifyError('Не удалось назначить ответственного', errorToMessage(error));
      throw error;
    }
  };

  const handleDelete = async () => {
    if (!deal) return;
    try {
      await deleteMutation.mutateAsync(deal.id);
      notifySuccess('Сделка удалена', deal.title);
      setDeleting(false);
      setTitleDirty(false);
      setItemsDirty(false);
      navigateToDeals();
    } catch (error) {
      notifyError('Не удалось удалить сделку', errorToMessage(error));
    }
  };

  const handleUploadFile = async (event: React.ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file || id === null) return;
    setUploadError(null);
    if (file.size === 0) {
      const message = 'Файл пуст';
      setUploadError(message);
      notifyError('Не удалось загрузить документ', message);
      return;
    }
    if (file.size > 10 * 1024 * 1024) {
      const message = 'Файл больше 10 МБ';
      setUploadError(message);
      notifyError('Не удалось загрузить документ', message);
      return;
    }

    setUploading(true);
    let documentId: number | null = null;
    try {
      const created = await apiRequest<{ id: number }>('/documents', {
        method: 'POST',
        body: {
          kind: 'other',
          title: file.name,
          issued_at: today(),
          skip_numbering: true,
          source_entity_type: 'deal',
          source_entity_id: id,
        },
      });
      documentId = created.id;

      const formData = new FormData();
      formData.append('file', file, file.name);
      formData.append('entityType', 'document');
      formData.append('entityId', String(documentId));
      await apiUpload('/attachments', formData);

      invalidateDealData();
      notifySuccess('Документ загружен', file.name);
    } catch (error) {
      if (documentId !== null) {
        void apiRequest(`/documents/${documentId}`, { method: 'DELETE' }).catch(() => undefined);
      }
      const message = errorToMessage(error);
      setUploadError(message);
      notifyError('Не удалось загрузить документ', message);
    } finally {
      setUploading(false);
    }
  };

  const openPayment = () => {
    const target = invoices.find((invoice) => invoice.outstanding > 0) ?? null;
    setDealPaymentInvoice(target);
    setDealPaymentOpen(true);
  };

  const copyLink = async () => {
    try {
      await navigator.clipboard.writeText(window.location.href);
      notifySuccess('Ссылка скопирована');
    } catch {
      notifyError('Не удалось скопировать ссылку');
    }
  };

  const handleTitleDirtyChange = useCallback((nextDirty: boolean) => {
    setTitleDirty(nextDirty);
  }, []);

  const handleItemsDirtyChange = useCallback((nextDirty: boolean) => {
    setItemsDirty(nextDirty);
  }, []);

  if (id === null) {
    return (
      <div className={styles.page}>
        <ErrorState message="Некорректный идентификатор сделки" onRetry={navigateToDeals} />
      </div>
    );
  }

  if (dealQuery.isLoading) {
    return <DealPageSkeleton />;
  }

  if (dealQuery.isError || !deal) {
    return (
      <div className={styles.page}>
        <ErrorState
          message={dealQuery.error ? errorToMessage(dealQuery.error) : 'Сделка не найдена'}
          onRetry={() => void dealQuery.refetch()}
        />
      </div>
    );
  }

  const isOpen = deal.status === 'open';
  const hasUnpaidInvoice = invoices.some((invoice) => invoice.outstanding > 0);
  const showAcceptPaymentPrimary = isOpen && invoiceEnabled && canManage && hasUnpaidInvoice;
  const showCreateInvoicePrimary =
    isOpen && invoiceEnabled && canManage && !hasUnpaidInvoice && !feedQuery.isLoading;
  const currencyCodes = currencyCodesQuery.data;
  const minorUnits = dealMinorUnits(deal.currency, currencyCodes);

  const tabItems: DealTabItem[] = [
    {
      id: 'activities',
      label: 'Активности',
      count: feedQuery.isLoading
        ? null
        : (feed?.counts.tasks ?? 0) +
          (feed?.counts.comments ?? 0) +
          (historyQuery.data?.length ?? 0),
    },
    {
      id: 'items',
      label: 'Товары',
      count: itemsQuery.isLoading ? null : (itemsQuery.data?.length ?? null),
    },
    ...(invoiceEnabled
      ? [
          {
            id: 'invoices' as const,
            label: 'Счета',
            count: feedQuery.isLoading ? null : invoices.length,
          },
        ]
      : []),
    ...(documentEnabled
      ? [
          {
            id: 'documents' as const,
            label: 'Документы',
            count: feedQuery.isLoading ? null : documents.length,
          },
        ]
      : []),
    ...(invoiceEnabled
      ? [
          {
            id: 'payments' as const,
            label: 'Платежи',
            count: dealPaymentsQuery.isLoading
              ? null
              : (paymentSummary?.paymentsCount ?? payments.length),
          },
        ]
      : []),
    {
      id: 'history',
      label: 'История',
      count: historyQuery.isLoading ? null : (historyQuery.data?.length ?? null),
    },
  ];

  const visibleIds = new Set(tabItems.map((item) => item.id));
  const currentTab: DealTabId = visibleIds.has(activeTab) ? activeTab : 'activities';

  const changeTab = (nextTab: DealTabId) => {
    if (nextTab === activeTab) return;
    if (itemsDirty && activeTab === 'items') {
      setPendingTab(nextTab);
      return;
    }
    setActiveTab(nextTab);
    writeDealTabToHash(nextTab, nextTab === 'activities' ? activitySegment : undefined);
  };

  const confirmTabSwitch = () => {
    if (pendingTab === null) return;
    const nextTab = pendingTab;
    setPendingTab(null);
    setItemsDirty(false);
    setActiveTab(nextTab);
    writeDealTabToHash(nextTab, nextTab === 'activities' ? activitySegment : undefined);
  };

  const changeSegment = (nextSegment: DealActivitySegment) => {
    setActivitySegment(nextSegment);
    if (currentTab === 'activities') {
      writeDealTabToHash('activities', nextSegment);
    }
  };

  const retryFeed = () => void feedQuery.refetch();
  const retryHistory = () => void historyQuery.refetch();

  let tabContent: React.ReactNode;
  if (currentTab === 'activities') {
    tabContent = (
      <DealActivitiesTab
        deal={deal}
        feed={feed}
        feedLoading={feedQuery.isLoading}
        feedError={feedQuery.error}
        onRetryFeed={retryFeed}
        historyLogs={historyQuery.data ?? []}
        historyLoading={historyQuery.isLoading}
        historyError={historyQuery.error}
        onRetryHistory={retryHistory}
        taskEnabled={taskEnabled}
        canManage={canManage}
        segment={activitySegment}
        onSegmentChange={changeSegment}
        onChanged={invalidateDealData}
        pipelines={pipelinesQuery.data ?? []}
        types={typesQuery.data ?? []}
        tags={tagsQuery.data ?? []}
        currencyCodes={currencyCodes}
        documents={documents}
        invoices={invoices}
        payments={payments}
      />
    );
  } else if (currentTab === 'items') {
    tabContent = (
      <DealItemsTab
        key={deal.id}
        dealId={deal.id}
        currency={deal.currency}
        dealAmount={deal.amount}
        canManage={canManage}
        currencyCodes={currencyCodes}
        minorUnits={minorUnits}
        onDirtyChange={handleItemsDirtyChange}
      />
    );
  } else if (currentTab === 'invoices') {
    tabContent = (
      <DealInvoicesTab
        deal={deal}
        invoices={invoices}
        feedLoading={feedQuery.isLoading}
        feedError={feedQuery.error}
        onRetry={retryFeed}
        canManage={canManage}
        currencyCodes={currencyCodes}
        onOpenCreate={() => setInvoiceOpen(true)}
        onChanged={invalidateDealData}
      />
    );
  } else if (currentTab === 'documents') {
    tabContent = (
      <DealDocumentsTab
        dealId={deal.id}
        documents={documents}
        feedLoading={feedQuery.isLoading}
        feedError={feedQuery.error}
        onRetry={retryFeed}
        canManage={canManage}
        uploading={uploading}
        uploadError={uploadError}
        onGenerate={() => setDocumentOpen(true)}
        onUploadClick={() => uploadInputRef.current?.click()}
      />
    );
  } else if (currentTab === 'payments') {
    tabContent = (
      <DealPaymentsTab
        deal={deal}
        payments={payments}
        paymentSummary={paymentSummary}
        loading={dealPaymentsQuery.isLoading}
        error={dealPaymentsQuery.error}
        onRetry={() => void dealPaymentsQuery.refetch()}
        canManage={canManage}
        currencyCodes={currencyCodes}
        onAcceptPayment={openPayment}
      />
    );
  } else if (currentTab === 'history') {
    tabContent = (
      <DealHistoryTab
        deal={deal}
        pipelines={pipelinesQuery.data ?? []}
        types={typesQuery.data ?? []}
        tags={tagsQuery.data ?? []}
        currencyCodes={currencyCodes}
      />
    );
  } else {
    tabContent = (
      <DealEmptyState
        title="Раздел недоступен"
        description="Включите соответствующий модуль в настройках."
      />
    );
  }

  const sidebarProps: DealSidebarProps = {
    deal,
    canManage,
    canPickUsers,
    counterpartyEnabled,
    contactEnabled,
    contractEnabled,
    projectEnabled,
    invoiceEnabled,
    uisEnabled,
    imboxEnabled,
    paymentSummary,
    paymentsLoading: dealPaymentsQuery.isLoading,
    currencyCodes,
    contact: contactQuery.data ?? null,
    contactLoading: contactQuery.isLoading,
    customCardFields,
    customReferenceData,
    hasUnpaidInvoice,
    showAcceptPaymentPrimary,
    onAcceptPayment: openPayment,
    onAssignResponsible: assignResponsible,
    onToggleAutomation: toggleAutomation,
    onOpenEdit: () => setFormOpen(true),
  };

  return (
    <div className={styles.page} data-qa="deal-detail-page">
      <DealHeader
        key={deal.id}
        deal={deal}
        canManage={canManage}
        documentEnabled={documentEnabled}
        counterpartyEnabled={counterpartyEnabled}
        uisEnabled={uisEnabled}
        primaryAction={showCreateInvoicePrimary ? 'create-invoice' : null}
        uploading={uploading}
        onNavigateDeals={() => requestNavigation(() => navigateToDeals())}
        onSaveTitle={saveTitle}
        onTitleDirtyChange={handleTitleDirtyChange}
        onOpenForm={() => setFormOpen(true)}
        onOpenDocumentModal={() => setDocumentOpen(true)}
        onUploadDocument={() => uploadInputRef.current?.click()}
        onOpenInvoiceForm={() => setInvoiceOpen(true)}
        onRequestDelete={() => setDeleting(true)}
        onCopyLink={() => void copyLink()}
      />

      <DealMobileFinanceBar
        deal={deal}
        currencyCodes={currencyCodes}
        paymentSummary={paymentSummary}
        paymentsLoading={dealPaymentsQuery.isLoading}
        invoiceEnabled={invoiceEnabled}
        canManage={canManage}
        hasUnpaidInvoice={hasUnpaidInvoice}
        showAcceptPaymentPrimary={showAcceptPaymentPrimary && !propertiesOpen}
        onAcceptPayment={openPayment}
        onOpenProperties={() => setPropertiesOpen(true)}
      />

      <div className={styles.layout}>
        <main className={styles.main}>
          <ContentCard className={styles.stageCard}>
            <DealProgressSteps
              pipeline={deal.pipeline}
              stageId={deal.stageId}
              disabled={
                !canManage ||
                updateMutation.isPending ||
                pendingStageId !== null
              }
              disabledReason={
                !canManage
                  ? 'Только просмотр: недостаточно прав для смены этапа'
                  : pendingStageId !== null
                    ? 'Сохранение этапа…'
                    : null
              }
              pendingStageId={pendingStageId}
              onChangeStage={requestStageChange}
            />
          </ContentCard>

          <ContentCard className={styles.tabsCard}>
            <div className={styles.tabsWrap}>
              <DealTabBar tabs={tabItems} activeTab={currentTab} onSelectTab={changeTab} />
            </div>
            <div
              id={`deal-panel-${currentTab}`}
              role="tabpanel"
              aria-labelledby={`deal-tab-${currentTab}`}
              tabIndex={0}
              className={styles.tabBody}
            >
              {tabContent}
            </div>
          </ContentCard>
        </main>

        <DealSidebar key={deal.id} {...sidebarProps} />
      </div>

      <input
        ref={uploadInputRef}
        type="file"
        hidden
        onChange={handleUploadFile}
        data-qa="deal-document-file-input"
      />

      {propertiesOpen ? (
        <AppDrawer
          open={propertiesOpen}
          onOpenChange={(open) => setPropertiesOpen(open)}
          placement="right"
          size={380}
          contentOverflow="auto"
          hasCloseButton
          aria-label="Свойства и финансы"
          qa="deal-properties-drawer"
        >
          <div className={styles.drawerContent}>
            <Text variant="subheader-2" as="h2" className={styles.drawerTitle}>
              Свойства и финансы
            </Text>
            <DealSidebarContent key={deal.id} {...sidebarProps} />
          </div>
        </AppDrawer>
      ) : null}

      <DealFormModal
        open={formOpen}
        deal={deal}
        pipelines={pipelinesQuery.data ?? []}
        types={typesQuery.data ?? []}
        tags={tagsQuery.data ?? []}
        currencyCodes={currencyCodes}
        onClose={() => setFormOpen(false)}
        onCreated={invalidateDealData}
      />

      <DealDocumentModal
        open={documentOpen}
        dealId={deal.id}
        onClose={() => setDocumentOpen(false)}
        onCreated={invalidateDealData}
      />

      <InvoiceFormModal
        open={invoiceOpen}
        invoice={null}
        dealId={deal.id}
        dealPrefill={invoiceDealPrefill}
        onClose={() => {
          setInvoiceOpen(false);
          invalidateDealData();
        }}
      />

      <DealPaymentDialog
        key={`${dealPaymentOpen ? 'open' : 'closed'}-${dealPaymentInvoice?.id ?? 0}`}
        open={dealPaymentOpen}
        invoice={dealPaymentInvoice}
        deal={deal}
        contact={contactQuery.data ?? null}
        counterparty={
          deal.counterparty
            ? { name: deal.counterparty.name, email: deal.counterparty.email }
            : null
        }
        onClose={() => setDealPaymentOpen(false)}
        onChanged={invalidateDealData}
      />

      <ConfirmDialog
        open={deleting}
        title="Удалить сделку?"
        message={
          <>
            Сделка «{deal.title}» будет скрыта (soft delete). Связанные счета, платежи и документы
            останутся в своих реестрах, но связь с карточкой сделки перестанет отображаться.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void handleDelete()}
        onClose={() => setDeleting(false)}
        qa="deal-delete-dialog"
      />

      <ConfirmDialog
        open={confirmStage !== null}
        title={
          confirmStage?.group === 'won'
            ? 'Перевести сделку в успешный этап?'
            : 'Закрыть сделку как проигранную?'
        }
        message={
          confirmStage?.group === 'won' ? (
            <>
              Сделка перейдёт в этап «{confirmStage?.name}» и будет отмечена как успешная. Дата
              закрытия зафиксируется, автоматизация по сделке остановится. Связанные счета,
              платежи и документы сохранятся.
            </>
          ) : (
            <>
              Сделка перейдёт в этап «{confirmStage?.name}» и будет закрыта как проигранная.
              Автоматизация по сделке остановится. Связанные счета, платежи и документы
              сохранятся.
            </>
          )
        }
        confirmLabel="Сменить этап"
        danger={confirmStage?.group === 'lost'}
        loading={updateMutation.isPending}
        onConfirm={() => {
          const target = confirmStage;
          setConfirmStage(null);
          if (target) void changeStage(target);
        }}
        onClose={() => setConfirmStage(null)}
        qa="deal-stage-terminal-confirm"
      />

      <ConfirmDialog
        open={pendingTab !== null}
        title="Не сохранять изменения?"
        message="В позициях сделки есть несохранённые изменения. При переходе на другую вкладку они будут потеряны."
        confirmLabel="Не сохранять"
        cancelLabel="Остаться"
        danger
        onConfirm={confirmTabSwitch}
        onClose={() => setPendingTab(null)}
        qa="deal-unsaved-tab-dialog"
      />

      <ConfirmDialog
        open={pendingLeave !== null}
        title="Покинуть карточку сделки?"
        message="Есть несохранённые изменения в названии или позициях сделки. Они будут потеряны."
        confirmLabel="Покинуть"
        cancelLabel="Остаться"
        danger
        onConfirm={confirmLeave}
        onClose={() => setPendingLeave(null)}
        qa="deal-unsaved-leave-dialog"
      />
    </div>
  );
}
