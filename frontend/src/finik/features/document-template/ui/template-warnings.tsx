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

import { Label, Text } from '@gravity-ui/uikit';
import type { TemplateUploadResult } from '../../../entities/document-template';
import styles from './document-template.module.css';

interface TemplateWarningsProps {
  result: TemplateUploadResult;
}

/**
 * Предупреждения инспектора шаблона после загрузки/замены файла.
 * Шаблон при этом сохранён — предупреждения носят информационный характер.
 */
export function TemplateWarnings({ result }: TemplateWarningsProps) {
  const { unknownPlaceholders, withoutPlaceholders, template } = result;
  const hasWarnings = unknownPlaceholders.length > 0 || withoutPlaceholders;

  if (!hasWarnings) {
    return (
      <div className={styles.warningsOk} data-qa="document-template-warnings-ok">
        <Label theme="success" size="xs">
          плейсхолдеры распознаны
        </Label>
      </div>
    );
  }

  return (
    <div className={styles.warnings} data-qa="document-template-warnings">
      <Text>
        Шаблон «{template.name}» сохранён, но инспектор нашёл замечания:
      </Text>
      {withoutPlaceholders ? (
        <Label theme="warning" size="xs" qa="document-template-warning-without">
          в файле нет ни одного плейсхолдера — значения не будут подставлены
        </Label>
      ) : null}
      {unknownPlaceholders.length > 0 ? (
        <div className={styles.unknownList}>
          <Label theme="warning" size="xs" qa="document-template-warning-unknown">
            неизвестные плейсхолдеры ({unknownPlaceholders.length})
          </Label>
          <div className={styles.unknownKeys}>
            {unknownPlaceholders.map((key) => (
              <Text key={key} variant="code-2" className={styles.unknownKey}>
                {`{{${key}}}`}
              </Text>
            ))}
          </div>
          <Text color="secondary" className={styles.hint}>
            Ключей нет в справочнике вида документа — они останутся в файле как есть.
          </Text>
        </div>
      ) : null}
    </div>
  );
}