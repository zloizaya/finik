'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { useState } from 'react';
import { Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { usePdfTemplateDialogStore } from '../model/pdf-template-dialog-store';
import styles from './pdf-template-dialog.module.css';

/**
 * Global modal shown when a PDF endpoint returns 422 with several templates.
 * Mounted once in the app shell, so every PDF button gets the same behaviour.
 */
export function PdfTemplateDialog() {
  const pending = usePdfTemplateDialogStore((state) => state.pending);
  const chooseTemplate = usePdfTemplateDialogStore((state) => state.chooseTemplate);
  const cancelSelection = usePdfTemplateDialogStore((state) => state.cancelSelection);
  const [selectedId, setSelectedId] = useState<number | null>(null);

  if (!pending) return null;

  const currentId =
    selectedId !== null && pending.templates.some((template) => template.id === selectedId)
      ? selectedId
      : (pending.templates[0]?.id ?? null);

  return (
    <Dialog open onClose={cancelSelection} size="m" qa="pdf-template-dialog">
      <Dialog.Header caption="Выберите шаблон документа" />
      <Dialog.Body>
        <div className={styles.body}>
          <Text>
            {pending.message} Для печати можно использовать один из доступных шаблонов.
          </Text>
          <Select
            label="Шаблон"
            width="max"
            value={currentId === null ? [] : [String(currentId)]}
            onUpdate={(values) => {
              const id = Number(values[0]);
              setSelectedId(Number.isInteger(id) && id > 0 ? id : null);
            }}
            qa="pdf-template-dialog-select"
          >
            {pending.templates.map((template) => (
              <Select.Option key={template.id} value={String(template.id)}>
                {template.name}
              </Select.Option>
            ))}
          </Select>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={cancelSelection}
        textButtonCancel="Отмена"
        textButtonApply="Скачать PDF"
        onClickButtonApply={() => {
          if (currentId !== null) chooseTemplate(currentId);
        }}
        propsButtonApply={{
          disabled: currentId === null,
          qa: 'pdf-template-dialog-submit',
        }}
      />
    </Dialog>
  );
}
