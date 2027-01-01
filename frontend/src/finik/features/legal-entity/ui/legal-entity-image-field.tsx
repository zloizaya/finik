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

'use client';

import { useRef, useState } from 'react';
import { Button, Text } from '@gravity-ui/uikit';
import { ArrowDownFromLine, Xmark } from '@gravity-ui/icons';
import { formatFileSize } from '../../../shared/lib/download';
import styles from './legal-entity-form-modal.module.css';

/** Допустимые MIME-типы изображений печати и подписи. */
export const LEGAL_ENTITY_IMAGE_TYPES = ['image/png', 'image/jpeg'] as const;
export const LEGAL_ENTITY_IMAGE_ACCEPT = LEGAL_ENTITY_IMAGE_TYPES.join(',');
/** Лимит размера изображения (совпадает с IMAGE_DATA_URI_MAX на бэкенде). */
export const MAX_LEGAL_ENTITY_IMAGE_SIZE = 2_000_000;

/** Клиентская проверка изображения печати/подписи: PNG/JPEG и размер. */
export function validateLegalEntityImageFile(file: File): string | null {
  if (!LEGAL_ENTITY_IMAGE_TYPES.includes(file.type as (typeof LEGAL_ENTITY_IMAGE_TYPES)[number])) {
    return 'Поддерживаются только изображения PNG и JPEG';
  }
  if (file.size > MAX_LEGAL_ENTITY_IMAGE_SIZE) {
    return `Файл больше ${formatFileSize(MAX_LEGAL_ENTITY_IMAGE_SIZE)}`;
  }
  return null;
}

/** Читает файл в data URI PNG/JPEG. */
export function readLegalEntityImageFile(file: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => {
      if (
        typeof reader.result === 'string' &&
        /^data:image\/(?:png|jpe?g);base64,/.test(reader.result)
      ) {
        resolve(reader.result);
        return;
      }
      reject(new Error('Не удалось прочитать изображение'));
    };
    reader.onerror = () => reject(new Error('Не удалось прочитать изображение'));
    reader.readAsDataURL(file);
  });
}

interface LegalEntityImageFieldProps {
  label: string;
  description: string;
  value: string | null;
  error: string | null;
  onChange: (value: string | null) => void;
  qa: string;
}

/** Загрузка изображения (печать/подпись) с превью и удалением. */
export function LegalEntityImageField({
  label,
  description,
  value,
  error,
  onChange,
  qa,
}: LegalEntityImageFieldProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [fileError, setFileError] = useState<string | null>(null);
  const [reading, setReading] = useState(false);

  const chooseFile = async (file: File | null) => {
    if (!file) {
      return;
    }
    const validationError = validateLegalEntityImageFile(file);
    if (validationError) {
      setFileError(validationError);
      return;
    }
    setFileError(null);
    setReading(true);
    try {
      const dataUri = await readLegalEntityImageFile(file);
      onChange(dataUri);
    } catch (readError) {
      setFileError(readError instanceof Error ? readError.message : 'Не удалось прочитать изображение');
    } finally {
      setReading(false);
    }
  };

  const shownError = error ?? fileError;

  return (
    <div className={styles.imageField}>
      <Text variant="subheader-2" className={styles.imageLabel}>
        {label}
      </Text>
      <Text color="secondary" className={styles.imageHint}>
        {description}
      </Text>
      {value ? (
        <img
          src={value}
          alt={`${label}: загруженное изображение`}
          className={styles.imagePreview}
          data-qa={`${qa}-preview`}
        />
      ) : null}
      <div className={styles.fileActions}>
        <Button
          view="action"
          size="s"
          loading={reading}
          onClick={() => inputRef.current?.click()}
          qa={`${qa}-select`}
        >
          <ArrowDownFromLine width={16} height={16} />
          <span>{value ? 'Заменить изображение' : 'Выбрать изображение'}</span>
        </Button>
        {value ? (
          <Button
            view="flat"
            size="s"
            onClick={() => {
              setFileError(null);
              onChange(null);
            }}
            aria-label={`Удалить: ${label}`}
            qa={`${qa}-clear`}
          >
            <Xmark width={16} height={16} />
          </Button>
        ) : null}
        <input
          ref={inputRef}
          type="file"
          accept={LEGAL_ENTITY_IMAGE_ACCEPT}
          className={styles.fileInput}
          onChange={(event) => {
            void chooseFile(event.target.files?.[0] ?? null);
            event.target.value = '';
          }}
          data-qa={`${qa}-input`}
        />
      </div>
      {shownError ? (
        <Text color="danger" className={styles.hint} data-qa={`${qa}-error`}>
          {shownError}
        </Text>
      ) : null}
    </div>
  );
}
