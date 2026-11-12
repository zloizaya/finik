'use client';

import { PlaceholderContainer } from '@gravity-ui/uikit';
import { FileText } from '@gravity-ui/icons';

/** Компактное пустое состояние для таблиц бухгалтерии. */
export function AccountingEmpty({ title, description }: { title: string; description?: string }) {
  return (
    <PlaceholderContainer
      image={<FileText width={40} height={40} aria-hidden />}
      title={title}
      description={description}
      size="m"
      maxWidth={420}
      align="center"
      qa="empty-state"
    />
  );
}
