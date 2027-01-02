'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Icon, Select, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { CircleInfo } from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  DOCUMENT_KIND_LABELS,
  type CreateDocumentPayload,
  type Document,
  type DocumentKind,
} from '../../../entities/document';
import { fromApiDate, toApiDate, UI_DATE_FORMAT } from '../../../shared/lib/date';
import {
  asKopecks,
  formatKopecks,
  minorUnitsToInput,
  parseRublesInput,
} from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { LegalEntityField } from '../../legal-entity/ui/legal-entity-field';
import { LegalEntityRequisiteSelect } from '../../legal-entity/ui/legal-entity-requisite-select';
import { CounterpartyRequisiteSelect } from '../../counterparties/ui/counterparty-requisite-select';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import type { Counterparty } from '../../../entities/counterparty';
import styles from './document-edit-dialog.module.css';

const KIND_OPTIONS = (Object.keys(DOCUMENT_KIND_LABELS) as DocumentKind[]).map((value) => ({
  value,
  content: DOCUMENT_KIND_LABELS[value],
}));

type DocumentUpdatePayload = Partial<
  Pick<
    CreateDocumentPayload,
    | 'kind'
    | 'number'
    | 'issued_at'
    | 'title'
    | 'amount'
    | 'currency'
    | 'legal_entity_id'
    | 'legal_entity_requisite_id'
    | 'counterparty_id'
    | 'counterparty_requisite_id'
  >
>;

/**
 * PATCH /documents/{id}. Эндпоинт существует в API, но отдельного хука нет,
 * поэтому мутация живёт рядом с диалогом и инвалидирует те же ключи, что и
 * архив/удаление: список, карточку и историю документа.
 */
function useUpdateDocumentMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: DocumentUpdatePayload) =>
      apiRequest<Document>(`/documents/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['documents'] });
      void queryClient.invalidateQueries({ queryKey: ['document', id] });
      void queryClient.invalidateQueries({ queryKey: qk.auditHistory('document', String(id)) });
    },
  });
}

interface DocumentEditDialogProps {
  open: boolean;
  document: Document;
  onClose: () => void;
}

/**
 * Форма живёт в отдельном компоненте и монтируется только при открытии:
 * так поля всегда инициализируются актуальными значениями документа без
 * синхронизации состояния через эффекты.
 */
export function DocumentEditDialog({ open, document, onClose }: DocumentEditDialogProps) {
  if (!open) return null;
  return <DocumentEditDialogContent document={document} onClose={onClose} />;
}

function DocumentEditDialogContent({
  document,
  onClose,
}: {
  document: Document;
  onClose: () => void;
}) {
  const update = useUpdateDocumentMutation(document.id);
  const [kind, setKind] = useState<DocumentKind>(document.kind);
  const [number, setNumber] = useState(document.number);
  const [issuedAt, setIssuedAt] = useState(document.issuedAt);
  const [title, setTitle] = useState(document.title ?? '');
  const [amount, setAmount] = useState(
    document.amount === null ? '' : minorUnitsToInput(asKopecks(document.amount), 2),
  );
  const [legalEntityId, setLegalEntityId] = useState<number | null>(document.legalEntityId ?? null);
  const [legalEntityRequisiteId, setLegalEntityRequisiteId] = useState<number | null>(
    document.legalEntityRequisiteId ?? null,
  );
  const [counterpartyId, setCounterpartyId] = useState<number | null>(document.counterpartyId ?? null);
  const [counterpartyRequisiteId, setCounterpartyRequisiteId] = useState<number | null>(
    document.counterpartyRequisiteId ?? null,
  );
  const [amountError, setAmountError] = useState<string | null>(null);
  const counterpartiesQuery = useCounterpartiesQuery({}, true);
  const counterparties = counterpartiesQuery.data?.items ?? [];

  const parsedAmount = amount.trim() === '' ? null : parseRublesInput(amount);

  const submit = async () => {
    if (amount.trim() !== '' && parsedAmount === null) {
      setAmountError('Введите сумму в рублях, например 1500,00');
      return;
    }
    setAmountError(null);

    const payload: DocumentUpdatePayload = {
      issued_at: issuedAt,
      title: title.trim() || null,
      amount: parsedAmount,
      currency: 'RUB',
      legal_entity_id: legalEntityId,
      legal_entity_requisite_id: legalEntityRequisiteId,
      counterparty_id: counterpartyId,
      counterparty_requisite_id: counterpartyRequisiteId,
    };
    // `kind` шлём только при смене вида: бэкенд перегенерирует номер
    // при любом переданном `kind`, даже если вид не изменился.
    if (kind !== document.kind) payload.kind = kind;
    const trimmedNumber = number.trim();
    if (trimmedNumber !== '' && trimmedNumber !== document.number) {
      payload.number = trimmedNumber;
    }

    try {
      await update.mutateAsync(payload);
      notifySuccess('Документ сохранён');
      onClose();
    } catch (error) {
      notifyError('Не удалось сохранить документ', error instanceof Error ? error.message : undefined);
    }
  };

  return (
    <Dialog
      open
      onClose={onClose}
      maxWidth="s"
      className={styles.dialog}
      aria-label="Редактировать документ"
    >
      <Dialog.Header caption="Редактировать документ" />
      <Dialog.Body>
        <div className={styles.form}>
          <div className={styles.field}>
            <Select
              label="Вид"
              width="max"
              className={styles.control}
              value={[kind]}
              options={KIND_OPTIONS}
              onUpdate={(value) => setKind((value[0] as DocumentKind | undefined) ?? document.kind)}
              qa="document-edit-kind"
            />
          </div>
          <TextInput
            label="Номер"
            placeholder="Оставьте как есть"
            value={number}
            onUpdate={setNumber}
            qa="document-edit-number"
            className={styles.control}
          />
          <div className={styles.field} data-qa="document-edit-issued-at">
            <DatePicker
              label="Дата"
              format={UI_DATE_FORMAT}
              value={fromApiDate(issuedAt)}
              onUpdate={(value) => {
                if (value) setIssuedAt(toApiDate(value));
              }}
              className={styles.control}
            />
          </div>
          <TextInput
            label="Заголовок"
            placeholder="Например, УПД № 123 от 12.11.2026"
            value={title}
            onUpdate={setTitle}
            qa="document-edit-title"
            className={styles.control}
          />
          <div className={styles.field}>
            <Select
              label="Контрагент"
              width="max"
              className={styles.control}
              value={counterpartyId === null ? ['none'] : [String(counterpartyId)]}
              filterable
              filterPlaceholder="Поиск по названию"
              loading={counterpartiesQuery.isLoading}
              options={[
                { value: 'none', content: 'Не выбран' },
                ...counterparties.map((counterparty: Counterparty) => ({
                  value: String(counterparty.id),
                  content: counterparty.name,
                })),
              ]}
              onUpdate={(value) => {
                const next = value[0] ?? 'none';
                setCounterpartyId(next === 'none' ? null : Number(next));
                setCounterpartyRequisiteId(null);
              }}
              qa="document-edit-counterparty-select"
            />
          </div>
          <div className={styles.field}>
            <CounterpartyRequisiteSelect
              counterpartyId={counterpartyId}
              value={counterpartyRequisiteId}
              onChange={setCounterpartyRequisiteId}
              qa="document-edit-counterparty-requisite-select"
            />
          </div>
          <div className={styles.field}>
            <LegalEntityField
              value={legalEntityId}
              onChange={(value) => {
                setLegalEntityId(value);
                setLegalEntityRequisiteId(null);
              }}
            />
          </div>
          <div className={styles.field}>
            <LegalEntityRequisiteSelect
              legalEntityId={legalEntityId}
              value={legalEntityRequisiteId}
              onChange={setLegalEntityRequisiteId}
              qa="document-edit-requisite-select"
            />
          </div>
          <TextInput
            label="Сумма, ₽"
            placeholder="1500,00"
            value={amount}
            onUpdate={(value) => {
              setAmount(value);
              if (amountError) setAmountError(null);
            }}
            qa="document-edit-amount"
            className={styles.control}
            validationState={amountError ? 'invalid' : undefined}
            errorMessage={amountError ?? undefined}
            endContent={
              <Tooltip content="Сумма вводится в рублях. В API документ сохраняется в копейках (×100).">
                <Icon data={CircleInfo} size={16} />
              </Tooltip>
            }
            note={
              parsedAmount !== null ? (
                <span className={styles.amountNote}>К оплате: {formatKopecks(parsedAmount)}</span>
              ) : undefined
            }
          />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        propsButtonApply={{ loading: update.isPending, qa: 'document-edit-submit' }}
        textButtonApply="Сохранить"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
