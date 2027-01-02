'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Icon, Select, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { CircleInfo } from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import {
  DOCUMENT_KIND_LABELS,
  type CreateDocumentPayload,
  type DocumentKind,
} from '../../../entities/document';
import { fromApiDate, toApiDate, today, UI_DATE_FORMAT } from '../../../shared/lib/date';
import { formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { navigateToDocument } from '../../../app/router';
import { useCreateDocumentMutation } from '../api/documents-api';
import { LegalEntityField } from '../../legal-entity/ui/legal-entity-field';
import { LegalEntityRequisiteSelect } from '../../legal-entity/ui/legal-entity-requisite-select';
import { CounterpartyRequisiteSelect } from '../../counterparties/ui/counterparty-requisite-select';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import type { Counterparty } from '../../../entities/counterparty';
import styles from './create-document-dialog.module.css';

const KIND_OPTIONS = (Object.keys(DOCUMENT_KIND_LABELS) as DocumentKind[]).map((value) => ({
  value,
  content: DOCUMENT_KIND_LABELS[value],
}));

interface CreateDocumentDialogProps {
  open: boolean;
  onClose: () => void;
}

export function CreateDocumentDialog({ open, onClose }: CreateDocumentDialogProps) {
  const create = useCreateDocumentMutation();
  const [kind, setKind] = useState<DocumentKind>('upd');
  const [number, setNumber] = useState('');
  const [issuedAt, setIssuedAt] = useState(today());
  const [title, setTitle] = useState('');
  const [amount, setAmount] = useState('');
  const [legalEntityId, setLegalEntityId] = useState<number | null>(null);
  const [legalEntityRequisiteId, setLegalEntityRequisiteId] = useState<number | null>(null);
  const [counterpartyId, setCounterpartyId] = useState<number | null>(null);
  const [counterpartyRequisiteId, setCounterpartyRequisiteId] = useState<number | null>(null);
  const [amountError, setAmountError] = useState<string | null>(null);
  const counterpartiesQuery = useCounterpartiesQuery({}, open);
  const counterparties = counterpartiesQuery.data?.items ?? [];

  const parsedAmount = amount.trim() === '' ? null : parseRublesInput(amount);

  const reset = () => {
    setKind('upd');
    setNumber('');
    setIssuedAt(today());
    setTitle('');
    setAmount('');
    setLegalEntityId(null);
    setLegalEntityRequisiteId(null);
    setCounterpartyId(null);
    setCounterpartyRequisiteId(null);
    setAmountError(null);
  };

  const close = () => {
    reset();
    onClose();
  };

  const submit = async () => {
    if (amount.trim() !== '' && parsedAmount === null) {
      setAmountError('Введите сумму в рублях, например 1500,00');
      return;
    }
    setAmountError(null);

    const payload: CreateDocumentPayload = {
      kind,
      issued_at: issuedAt,
      title: title.trim() || null,
      amount: parsedAmount,
      currency: 'RUB',
      ...(legalEntityId === null && legalEntityRequisiteId === null
        ? {}
        : {
            legal_entity_id: legalEntityId,
            legal_entity_requisite_id: legalEntityRequisiteId,
          }),
      ...(counterpartyId === null && counterpartyRequisiteId === null
        ? {}
        : {
            counterparty_id: counterpartyId,
            counterparty_requisite_id: counterpartyRequisiteId,
          }),
    };
    if (number.trim() !== '') payload.number = number.trim();

    try {
      const document = await create.mutateAsync(payload);
      notifySuccess('Документ создан', document.number);
      reset();
      onClose();
      navigateToDocument(document.id);
    } catch (error) {
      notifyError('Не удалось создать документ', error instanceof Error ? error.message : undefined);
    }
  };

  return (
    <Dialog open={open} onClose={close} maxWidth="s" className={styles.dialog} aria-label="Новый документ">
      <Dialog.Header caption="Новый документ" />
      <Dialog.Body>
        <div className={styles.form}>
          <div className={styles.field}>
            <Select
              label="Вид"
              width="max"
              className={styles.control}
              value={[kind]}
              options={KIND_OPTIONS}
              onUpdate={(value) => setKind((value[0] as DocumentKind | undefined) ?? 'upd')}
              qa="document-kind"
            />
          </div>

          <TextInput
            label="Номер"
            placeholder="Автоматически"
            value={number}
            onUpdate={setNumber}
            qa="document-number"
            className={styles.control}
          />

          <div className={styles.field} data-qa="document-issued-at">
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
            qa="document-title"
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
              qa="document-counterparty-select"
            />
          </div>

          <div className={styles.field}>
            <CounterpartyRequisiteSelect
              counterpartyId={counterpartyId}
              value={counterpartyRequisiteId}
              onChange={setCounterpartyRequisiteId}
              enabled={open}
              qa="document-counterparty-requisite-select"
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
              enabled={open}
              qa="document-requisite-select"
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
            qa="document-amount"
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
                <span className={styles.amountNote}>
                  К оплате: {formatKopecks(parsedAmount)}
                </span>
              ) : undefined
            }
          />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={close}
        onClickButtonApply={() => void submit()}
        propsButtonApply={{ loading: create.isPending, qa: 'document-submit' }}
        textButtonApply="Создать"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
