/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Label, Text } from '@gravity-ui/uikit';
import type { LabelProps } from '@gravity-ui/uikit';
import {
  CONTACT_STATUS_LABELS,
  CONTACT_STATUS_THEMES,
  contactInitials,
  type ContactStatus,
} from '../../../entities/contact';
import styles from './contacts.module.css';

export type ContactStatusTheme = NonNullable<LabelProps['theme']>;

/** Серая заглушка вместо пустого значения. */
export function MutedDash() {
  return <Text color="secondary">—</Text>;
}

export function ContactStatusLabel({ status, qa }: { status: ContactStatus; qa?: string }) {
  return (
    <Label size="xs" theme={CONTACT_STATUS_THEMES[status]} qa={qa}>
      {CONTACT_STATUS_LABELS[status]}
    </Label>
  );
}

export function ContactAvatar({ fullName }: { fullName: string }) {
  return (
    <span className={styles.avatar} aria-hidden>
      {contactInitials(fullName)}
    </span>
  );
}

export function ContactPerson({
  fullName,
  position,
}: {
  fullName: string;
  position: string | null;
}) {
  return (
    <span className={styles.person}>
      <ContactAvatar fullName={fullName} />
      <span className={styles.personText}>
        <span className={styles.personName}>{fullName}</span>
        {position ? <span className={styles.personPosition}>{position}</span> : null}
      </span>
    </span>
  );
}
