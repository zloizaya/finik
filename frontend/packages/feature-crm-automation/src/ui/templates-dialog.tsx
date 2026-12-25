'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Label, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import {
  type AutomationMeta,
  type AutomationTemplate,
  automationEntityLabel,
  automationEventLabel,
  countAutomationActions,
  countAutomationConditions,
} from '@/finik/entities/crm-automation';
import { useAutomationTemplatesQuery } from '../api/crm-automation-api';
import { ErrorState, SectionLoader } from '@/finik/shared/ui';
import styles from './crm-automation.module.css';

export interface AutomationTemplatesDialogProps {
  open: boolean;
  meta: AutomationMeta | undefined;
  canApply: boolean;
  onClose: () => void;
  onApply: (template: AutomationTemplate) => void;
}

/** Шаблоны-заготовки правил (онбординг и пустой список). */
export function AutomationTemplatesDialog({
  open,
  meta,
  canApply,
  onClose,
  onApply,
}: AutomationTemplatesDialogProps) {
  const query = useAutomationTemplatesQuery(open);

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="automation-templates-dialog">
      <Dialog.Header caption="Шаблоны правил" />
      <Dialog.Body>
        {query.isLoading ? (
          <SectionLoader label="Загрузка шаблонов" />
        ) : query.isError ? (
          <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
        ) : (
          <div className={styles.templateGrid} role="list">
            {(query.data ?? []).map((template) => (
              <article key={template.code} className={styles.templateCard} role="listitem">
                <div className={styles.templateHeader}>
                  <Text variant="subheader-2">{template.title}</Text>
                  <Label size="xs" theme="info">
                    {automationEntityLabel(meta, template.entity)}
                  </Label>
                </div>
                <Text variant="body-1" color="secondary">
                  {template.description}
                </Text>
                <Text variant="caption-2" color="secondary">
                  {automationEventLabel(meta, template.event)} · условий:{' '}
                  {countAutomationConditions(template.conditions)} · действий:{' '}
                  {countAutomationActions(template.actions)}
                </Text>
                <Button
                  view="outlined"
                  size="s"
                  className={styles.templateApply}
                  disabled={!canApply}
                  title={canApply ? undefined : 'Создавать правила может только администратор'}
                  onClick={() => onApply(template)}
                  qa={`automation-template-${template.code}`}
                >
                  Использовать шаблон
                </Button>
              </article>
            ))}
          </div>
        )}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        renderButtons={(_apply, cancel) => cancel}
      />
    </Dialog>
  );
}
