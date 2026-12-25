/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/смене пространства */

import { useEffect, useState } from 'react';
import { NumberInput, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TaskWorkspace } from '../../../entities/task-workspace';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useCreateTaskWorkspaceMutation,
  useTaskStagesQuery,
  useUpdateTaskWorkspaceMutation,
} from '../api/tasks-api';
import styles from './task-types-settings.module.css';

const DEFAULT_COLOR = '#2563EB';

export function TaskWorkspaceFormModal({
  open,
  workspace,
  onClose,
}: {
  open: boolean;
  workspace: TaskWorkspace | null;
  onClose: () => void;
}) {
  const createMutation = useCreateTaskWorkspaceMutation();
  const updateMutation = useUpdateTaskWorkspaceMutation();
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [color, setColor] = useState(DEFAULT_COLOR);
  const [sortOrder, setSortOrder] = useState<number | null>(null);
  const [doneStageId, setDoneStageId] = useState('');
  const [cancelledStageId, setCancelledStageId] = useState('');
  const [nameError, setNameError] = useState<string | null>(null);
  const stagesQuery = useTaskStagesQuery(workspace?.id ?? null, {
    enabled: open && workspace !== null,
  });
  const stages = stagesQuery.data ?? [];

  useEffect(() => {
    if (!open) return;
    setName(workspace?.name ?? '');
    setDescription(workspace?.description ?? '');
    setColor(workspace?.color ?? DEFAULT_COLOR);
    setSortOrder(workspace?.sortOrder ?? null);
    setDoneStageId(workspace?.doneStageId ? String(workspace.doneStageId) : '');
    setCancelledStageId(workspace?.cancelledStageId ? String(workspace.cancelledStageId) : '');
    setNameError(null);
  }, [open, workspace]);

  const save = async () => {
    const trimmed = name.trim();
    if (trimmed === '') return;

    const payload = {
      name: trimmed,
      description: description.trim() === '' ? null : description.trim(),
      color,
      ...(sortOrder !== null ? { sortOrder } : {}),
      ...(workspace
        ? {
            doneStageId: doneStageId === '' ? null : Number(doneStageId),
            cancelledStageId: cancelledStageId === '' ? null : Number(cancelledStageId),
          }
        : {}),
    };

    try {
      if (workspace) {
        await updateMutation.mutateAsync({ id: workspace.id, payload });
        notifySuccess('Пространство обновлено', trimmed);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Пространство создано', trimmed);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 409) {
          const message = 'Пространство с таким названием уже существует.';
          setNameError(message);
          notifyConflict(error.message || message);
          return;
        }
        if (error.status === 422) {
          const nameMessages = error.errorData['name'];
          if (nameMessages && nameMessages.length > 0) {
            setNameError(nameMessages.join(' '));
            return;
          }
          const descriptionMessages = error.errorData['description'];
          if (descriptionMessages && descriptionMessages.length > 0) {
            notifyError('Не удалось сохранить пространство', descriptionMessages.join(' '));
            return;
          }
        }
      }
      notifyError('Не удалось сохранить пространство', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="task-workspace-dialog">
      <Dialog.Header caption={workspace ? 'Изменить пространство' : 'Новое пространство'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.span2}>
            <TextInput
              label="Название"
              value={name}
              onUpdate={(value) => {
                setName(value);
                setNameError(null);
              }}
              controlProps={{ maxLength: 128 }}
              validationState={nameError ? 'invalid' : undefined}
              errorMessage={nameError ?? undefined}
              qa="task-workspace-name"
            />
          </div>

          <div className={styles.span2}>
            <Text variant="caption-2" color="secondary">
              Описание
            </Text>
            <TextArea
              value={description}
              onUpdate={setDescription}
              minRows={2}
              maxRows={4}
              controlProps={{ maxLength: 500 }}
              qa="task-workspace-description"
            />
          </div>

          <div className={styles.colorField}>
            <input
              type="color"
              className={styles.colorInput}
              value={color}
              onChange={(event) => setColor(event.target.value)}
              aria-label="Цвет пространства"
              data-qa="task-workspace-color"
            />
            <span className={styles.colorValue}>{color}</span>
          </div>

          <NumberInput
            label="Порядок"
            value={sortOrder}
            onUpdate={(value) => setSortOrder(value)}
            min={0}
            step={1}
            allowDecimal={false}
            qa="task-workspace-sort-order"
          />

          {workspace ? (
            <>
              <div>
                <Text variant="caption-2" color="secondary">
                  Стадия завершения
                </Text>
                <Select
                  width="max"
                  value={[doneStageId]}
                  onUpdate={(values) => setDoneStageId(values[0] ?? '')}
                  disabled={stagesQuery.isLoading}
                  placeholder="Не выбрана"
                  qa="task-workspace-done-stage"
                  options={[
                    { value: '', content: 'Не выбрана', text: 'Не выбрана' },
                    ...stages.map((stage) => ({
                      value: String(stage.id),
                      content: stage.name,
                      text: stage.name,
                    })),
                  ]}
                />
              </div>
              <div>
                <Text variant="caption-2" color="secondary">
                  Стадия отмены
                </Text>
                <Select
                  width="max"
                  value={[cancelledStageId]}
                  onUpdate={(values) => setCancelledStageId(values[0] ?? '')}
                  disabled={stagesQuery.isLoading}
                  placeholder="Не выбрана"
                  qa="task-workspace-cancelled-stage"
                  options={[
                    { value: '', content: 'Не выбрана', text: 'Не выбрана' },
                    ...stages.map((stage) => ({
                      value: String(stage.id),
                      content: stage.name,
                      text: stage.name,
                    })),
                  ]}
                />
              </div>
            </>
          ) : (
            <div className={styles.span2}>
              <Text variant="caption-2" color="secondary">
                Стадии завершения и отмены можно выбрать после создания пространства.
              </Text>
            </div>
          )}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        onClickButtonApply={() => void save()}
        propsButtonApply={{
          loading: createMutation.isPending || updateMutation.isPending,
          disabled: name.trim() === '',
          qa: 'task-workspace-submit',
        }}
      />
    </Dialog>
  );
}
