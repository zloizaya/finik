'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Breadcrumbs, Button, Label, Text } from '@gravity-ui/uikit';
import { ArrowLeft, ArrowUpFromLine, FileText, Pencil, TrashBin } from '@gravity-ui/icons';
import type { Document } from '../../../entities/document';
import { formatDateRu } from '../../../shared/lib/date';
import { navigate } from '../../../app/router';
import styles from './document-detail.module.css';

interface DocumentDetailHeaderProps {
  document: Document;
  /** Имя прикреплённого файла — запасной заголовок, если названия нет. */
  fileName?: string | null;
  archiving: boolean;
  deleting: boolean;
  onEdit: () => void;
  onPdf: () => void;
  onArchive: () => void;
  onUnarchive: () => void;
  onDelete: () => void;
}

function documentHeading(document: Document, fileName?: string | null): string {
  const title = document.title?.trim();
  if (title) return title;

  const file = fileName?.trim();
  if (file) return file;

  const number = document.number?.trim();
  if (number) return `${document.kindLabel} № ${number}`;

  return `${document.kindLabel} без номера`;
}

export function DocumentDetailHeader({
  document,
  fileName,
  archiving,
  deleting,
  onEdit,
  onPdf,
  onArchive,
  onUnarchive,
  onDelete,
}: DocumentDetailHeaderProps) {
  const archived = document.status === 'archived';
  const number = document.number?.trim();

  return (
    <header className={styles.header}>
      <Breadcrumbs className={styles.breadcrumbs} qa="document-breadcrumbs">
        <Breadcrumbs.Item
          href="#/documents"
          onClick={(event) => {
            event.preventDefault();
            navigate('documents');
          }}
        >
          Документы
        </Breadcrumbs.Item>
        <Breadcrumbs.Item>{document.kindLabel}</Breadcrumbs.Item>
      </Breadcrumbs>

      <div className={styles.headerMain}>
        <div className={styles.titleBlock}>
          <h1 className={styles.title}>{documentHeading(document, fileName)}</h1>
          <div className={styles.metaLine}>
            <Label theme={statusTheme(document.status)} size="s">
              {document.statusLabel}
            </Label>
            {number ? <Text color="secondary">№ {number}</Text> : null}
            <Text color="secondary">{formatDateRu(document.issuedAt)}</Text>
          </div>
        </div>

        <div className={styles.actions}>
          <Button view="outlined" onClick={onEdit} qa="document-edit">
            <Button.Icon>
              <Pencil width={16} height={16} aria-hidden />
            </Button.Icon>
            Редактировать
          </Button>
          <Button view="outlined" onClick={onPdf} qa="document-pdf">
            <Button.Icon>
              <FileText width={16} height={16} aria-hidden />
            </Button.Icon>
            PDF
          </Button>
          {archived ? (
            <Button view="flat" loading={archiving} onClick={onUnarchive}>
              <Button.Icon>
                <ArrowUpFromLine width={16} height={16} aria-hidden />
              </Button.Icon>
              Разархивировать
            </Button>
          ) : (
            <Button view="flat" loading={archiving} onClick={onArchive}>
              <Button.Icon>
                <ArrowUpFromLine width={16} height={16} aria-hidden />
              </Button.Icon>
              В архив
            </Button>
          )}
          <Button view="outlined-danger" loading={deleting} onClick={onDelete}>
            <Button.Icon>
              <TrashBin width={16} height={16} aria-hidden />
            </Button.Icon>
            Удалить
          </Button>
          <Button view="flat" onClick={() => navigate('documents')}>
            <Button.Icon>
              <ArrowLeft width={16} height={16} aria-hidden />
            </Button.Icon>
            К списку
          </Button>
        </div>
      </div>
    </header>
  );
}

function statusTheme(status: Document['status']): 'warning' | 'success' | 'unknown' {
  switch (status) {
    case 'draft':
      return 'warning';
    case 'ready':
    case 'signed':
      return 'success';
    default:
      return 'unknown';
  }
}
