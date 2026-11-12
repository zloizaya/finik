/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useState } from 'react';
import { Button, TextInput } from '@gravity-ui/uikit';
import { ArrowLeft, Archive, Pencil, TrashBin } from '@gravity-ui/icons';
import type { Contact } from '../../../entities/contact';
import { navigate } from '../../../app/router';
import { ContactStatusLabel } from './contact-display';
import styles from './contacts.module.css';

interface ContactHeaderProps {
  contact: Contact;
  archiving: boolean;
  deleting: boolean;
  savingName: boolean;
  onEdit: () => void;
  onArchive: () => void;
  onActivate: () => void;
  onDelete: () => void;
  onRename: (fullName: string) => void;
}

export function ContactHeader({
  contact,
  archiving,
  deleting,
  savingName,
  onEdit,
  onArchive,
  onActivate,
  onDelete,
  onRename,
}: ContactHeaderProps) {
  const [editingName, setEditingName] = useState(false);
  const [nameDraft, setNameDraft] = useState(contact.fullName);

  const commitName = () => {
    const next = nameDraft.trim();
    setEditingName(false);
    if (next !== '' && next !== contact.fullName) {
      onRename(next);
    } else {
      setNameDraft(contact.fullName);
    }
  };

  return (
    <header className={styles.header}>
      <nav className={styles.breadcrumbs} aria-label="Навигационная цепочка" data-qa="contact-breadcrumbs">
        <button type="button" className={styles.crumbLink} onClick={() => navigate('contacts')}>
          Контакты
        </button>
        <span className={styles.crumbSeparator}>/</span>
        <span className={styles.crumbCurrent}>{contact.fullName}</span>
      </nav>

      <div className={styles.headerMain}>
        <div className={styles.titleBlock}>
          <div className={styles.titleRow}>
            {editingName ? (
              <TextInput
                size="l"
                value={nameDraft}
                onUpdate={setNameDraft}
                onBlur={commitName}
                onKeyDown={(event) => {
                  if (event.key === 'Enter') commitName();
                  if (event.key === 'Escape') {
                    setNameDraft(contact.fullName);
                    setEditingName(false);
                  }
                }}
                autoFocus
                className={styles.titleInput}
                qa="contact-name-input"
              />
            ) : (
              <>
                <h1 className={styles.title}>{contact.fullName}</h1>
                <Button
                  view="flat"
                  size="s"
                  onClick={() => {
                    setNameDraft(contact.fullName);
                    setEditingName(true);
                  }}
                  loading={savingName}
                  aria-label="Изменить ФИО"
                  qa="contact-name-edit"
                >
                  <Button.Icon>
                    <Pencil width={16} height={16} aria-hidden />
                  </Button.Icon>
                </Button>
              </>
            )}
          </div>

          <div className={styles.meta}>
            <ContactStatusLabel status={contact.status} qa="contact-status" />
          </div>
        </div>

        <div className={styles.actionsRow}>
          <Button view="outlined" onClick={onEdit} qa="contact-edit">
            <Button.Icon>
              <Pencil width={16} height={16} aria-hidden />
            </Button.Icon>
            Редактировать
          </Button>
          {contact.status === 'archived' ? (
            <Button view="outlined" onClick={onActivate} loading={archiving} qa="contact-activate">
              <Button.Icon>
                <Archive width={16} height={16} aria-hidden />
              </Button.Icon>
              Вернуть из архива
            </Button>
          ) : (
            <Button view="outlined" onClick={onArchive} loading={archiving} qa="contact-archive">
              <Button.Icon>
                <Archive width={16} height={16} aria-hidden />
              </Button.Icon>
              В архив
            </Button>
          )}
          <Button view="outlined-danger" onClick={onDelete} loading={deleting} qa="contact-delete">
            <Button.Icon>
              <TrashBin width={16} height={16} aria-hidden />
            </Button.Icon>
            Удалить
          </Button>
          <Button view="flat" onClick={() => navigate('contacts')} qa="contact-back">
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
