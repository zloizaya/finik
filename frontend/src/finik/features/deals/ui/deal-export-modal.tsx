'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Select, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DEAL_STATUS_LABELS, type DealPipeline, type DealStatus } from '../../../entities/deal';
import { errorToMessage } from '../../../shared/lib/form';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useExportDealsMutation } from '../api/deals-api';
import styles from './deal-form-modal.module.css';

export interface DealExportModalProps {
  open: boolean;
  pipelines: DealPipeline[];
  initialPipelineId: number | null;
  initialSearch: string;
  onClose: () => void;
}

/** Экспорт сделок в CSV/XLSX с фильтрами. */
export function DealExportModal({ open, pipelines, initialPipelineId, initialSearch, onClose }: DealExportModalProps) {
  const exportMutation = useExportDealsMutation();
  const [format, setFormat] = useState<'csv' | 'xlsx'>('xlsx');
  const [pipelineId, setPipelineId] = useState<string>(
    initialPipelineId === null ? '' : String(initialPipelineId),
  );
  const [status, setStatus] = useState<string>('');
  const [search, setSearch] = useState(initialSearch);

  const run = async () => {
    try {
      const result = await exportMutation.mutateAsync({
        format,
        filters: {
          pipelineId: pipelineId === '' ? null : Number(pipelineId),
          status: status === '' ? null : (status as DealStatus),
          search,
        },
      });
      triggerBlobDownload(result.blob, result.filename);
      notifySuccess('Файл выгружен', result.filename);
      onClose();
    } catch (error) {
      notifyError('Не удалось выгрузить сделки', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="deal-export-dialog">
      <Dialog.Header caption="Экспорт сделок" />
      <Dialog.Body>
        <div className={styles.spacing}>
          <Select
            label="Формат"
            width="max"
            value={[format]}
            onUpdate={(values) => setFormat(values[0] === 'csv' ? 'csv' : 'xlsx')}
            qa="deal-export-format"
          >
            <Select.Option value="xlsx">XLSX</Select.Option>
            <Select.Option value="csv">CSV (; UTF-8 BOM)</Select.Option>
          </Select>

          <Select
            label="Воронка"
            width="max"
            value={pipelineId === '' ? [] : [pipelineId]}
            onUpdate={(values) => setPipelineId(values[0] ?? '')}
            placeholder="Все воронки"
            qa="deal-export-pipeline"
          >
            {pipelines.map((pipeline) => (
              <Select.Option key={pipeline.id} value={String(pipeline.id)}>
                {pipeline.name}
              </Select.Option>
            ))}
          </Select>

          <Select
            label="Статус"
            width="max"
            value={status === '' ? [] : [status]}
            onUpdate={(values) => setStatus(values[0] ?? '')}
            placeholder="Все"
            qa="deal-export-status"
          >
            {(Object.keys(DEAL_STATUS_LABELS) as DealStatus[]).map((value) => (
              <Select.Option key={value} value={value}>
                {DEAL_STATUS_LABELS[value]}
              </Select.Option>
            ))}
          </Select>

          <TextInput
            label="Поиск"
            value={search}
            onUpdate={setSearch}
            placeholder="Название или контрагент"
            qa="deal-export-search"
          />
          <Text className={styles.hint}>
            Выгружаются все сделки, подходящие под фильтры, без ограничения страницы.
          </Text>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Скачать"
        onClickButtonApply={() => void run()}
        propsButtonApply={{ loading: exportMutation.isPending, qa: 'deal-export-submit' }}
      />
    </Dialog>
  );
}
