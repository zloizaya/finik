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

import { useRef } from 'react';
import { Button, Text } from '@gravity-ui/uikit';
import { ArrowDownFromLine, Xmark } from '@gravity-ui/icons';
import { formatFileSize } from '../../../shared/lib/download';
import styles from './document-template.module.css';

/** Поддерживаемые расширения шаблонов: Office-файлы и HTML-бланки. */
export const TEMPLATE_EXTENSIONS = ['.docx', '.xlsx', '.html', '.htm'] as const;
/** Бэкенд принимает DOCX, XLSX и HTML (тип определяется по содержимому файла). */
export const TEMPLATE_ACCEPT = TEMPLATE_EXTENSIONS.join(',');
/** DocumentTemplateServiceInterface::MAX_FILE_SIZE. */
export const MAX_TEMPLATE_SIZE = 10_485_760;

/** Клиентская проверка файла: расширение и размер. Сервер проверяет тип по содержимому. */
export function validateTemplateFile(file: File): string | null {
  const name = file.name.toLowerCase();
  if (!TEMPLATE_EXTENSIONS.some((extension) => name.endsWith(extension))) {
    return 'Поддерживаются только файлы DOCX, XLSX, HTML и HTM';
  }
  if (file.size > MAX_TEMPLATE_SIZE) {
    return `Файл больше ${formatFileSize(MAX_TEMPLATE_SIZE)}`;
  }
  return null;
}

/** Имя шаблона по умолчанию — имя файла без расширения. */
export function nameFromFileName(fileName: string): string {
  return fileName.replace(/\.[^.]+$/, '');
}

interface TemplateFileFieldProps {
  file: File | null;
  error: string | null;
  onChange: (file: File | null) => void;
  qa: string;
}

/** Выбор файла шаблона (DOCX/XLSX/HTML): кнопка + имя выбранного файла + ручной сброс. */
export function TemplateFileField({ file, error, onChange, qa }: TemplateFileFieldProps) {
  const inputRef = useRef<HTMLInputElement>(null);

  return (
    <div className={styles.fileField}>
      <div className={styles.fileActions}>
        <Button
          view="action"
          size="s"
          onClick={() => inputRef.current?.click()}
          qa={`${qa}-select`}
        >
          <ArrowDownFromLine width={16} height={16} />
          <span>{file ? 'Выбрать другой файл' : 'Выбрать файл'}</span>
        </Button>
        {file ? (
          <Button
            view="flat"
            size="s"
            onClick={() => onChange(null)}
            aria-label="Очистить выбранный файл"
            qa={`${qa}-clear`}
          >
            <Xmark width={16} height={16} />
          </Button>
        ) : null}
        <input
          ref={inputRef}
          type="file"
          accept={TEMPLATE_ACCEPT}
          className={styles.fileInput}
          onChange={(event) => {
            onChange(event.target.files?.[0] ?? null);
            event.target.value = '';
          }}
          data-qa={`${qa}-input`}
        />
      </div>
      {file ? (
        <Text color="secondary" className={styles.fileName} data-qa={`${qa}-name`}>
          {file.name} · {formatFileSize(file.size)}
        </Text>
      ) : null}
      {error ? (
        <Text color="danger" className={styles.hint} data-qa={`${qa}-error`}>
          {error}
        </Text>
      ) : null}
    </div>
  );
}