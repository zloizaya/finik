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

import { useState } from 'react';
import { Disclosure, Select, Text } from '@gravity-ui/uikit';
import { SectionLoader } from '../../../shared/ui';
import { useDocumentTemplatePlaceholdersQuery } from '../api/document-template-api';
import type { DocumentTemplateType, PlaceholderDefinition } from '../../../entities/document-template';
import { DOCUMENT_TYPES } from '../document-types';
import styles from './document-template.module.css';

const TYPE_ALL = 'all';

const TYPE_OPTIONS = [{ value: TYPE_ALL, content: 'Все виды' }, ...DOCUMENT_TYPES];

/**
 * Справочник плейсхолдеров: какие ключи `{{…}}` можно использовать в DOCX/XLSX/HTML
 * шаблоне. Живёт на странице шаблонов под таблицей, а не в форме: подсказка нужна
 * при работе с уже загруженными файлами, а выбор вида документа не должен быть
 * привязан к открытой модалке. Отдельный запрос `GET /document-templates/placeholders`.
 */
export function PlaceholderCatalog() {
  const [documentType, setDocumentType] = useState<string>(TYPE_ALL);

  const selectedType = documentType === TYPE_ALL ? null : (documentType as DocumentTemplateType);
  const query = useDocumentTemplatePlaceholdersQuery(selectedType);

  const catalog = query.data ?? {};
  const definitionsOf = (type: DocumentTemplateType): PlaceholderDefinition[] => catalog[type] ?? [];

  let content: React.ReactNode;

  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = (
      <Text color="secondary" className={styles.hint}>
        Не удалось загрузить справочник плейсхолдеров: {query.error.message}
      </Text>
    );
  } else if (selectedType) {
    // Один вид — сразу раскрытый список, переключать вид можно селектом выше.
    content = (
      <Disclosure
        summary={<Text>Плейсхолдеры: {definitionsOf(selectedType).length}</Text>}
        defaultExpanded
        qa="document-template-placeholders"
      >
        {renderList(definitionsOf(selectedType), selectedType)}
      </Disclosure>
    );
  } else {
    // Все виды — свернутый список по видам, иначе карточка разрастается на ~70 строк.
    content = (
      <div className={styles.catalogTypes}>
        {DOCUMENT_TYPES.map((type) => (
          <Disclosure
            key={type.value}
            summary={
              <Text>
                {type.content}: {definitionsOf(type.value).length}
              </Text>
            }
            qa={`document-template-placeholders-${type.value}`}
          >
            {renderList(definitionsOf(type.value), type.value)}
          </Disclosure>
        ))}
      </div>
    );
  }

  return (
    <div className={styles.catalog}>
      <div className={styles.catalogToolbar}>
        <Text variant="subheader-3">Доступные плейсхолдеры</Text>
        <div className={styles.catalogFilter}>
          <Select
            label="Вид документа"
            width="max"
            value={[documentType]}
            options={TYPE_OPTIONS}
            onUpdate={(value) => setDocumentType(value[0] ?? TYPE_ALL)}
            qa="document-template-placeholder-type"
          />
        </div>
      </div>
      <Text color="secondary" className={styles.hint}>
        В файле шаблона ключ подставляется в двойных фигурных скобках:{' '}
        <Text variant="code-2">{'{{document.number}}'}</Text>. Ключ, которого нет в
        справочнике вида документа, при печати заменяется пустой строкой.
      </Text>
      {content}
    </div>
  );
}

/** Список ключей вида документа: ключ, название, пояснение и пример значения. */
function renderList(definitions: PlaceholderDefinition[], scope: string) {
  if (definitions.length === 0) {
    return (
      <Text color="secondary">
        Для этого вида документа плейсхолдеры не описаны — шаблон будет выведен как есть.
      </Text>
    );
  }

  return (
    <ul className={styles.placeholderList}>
      {definitions.map((definition) => (
        <li key={`${scope}:${definition.key}`} className={styles.placeholderItem}>
          <Text variant="code-2">{`{{${definition.key}}}`}</Text>
          <Text>{definition.label}</Text>
          {definition.description ? (
            <Text color="secondary" className={styles.hint}>
              {definition.description}
            </Text>
          ) : null}
          {definition.example ? (
            <Text color="secondary" className={styles.hint}>
              Пример: {definition.example}
            </Text>
          ) : null}
        </li>
      ))}
    </ul>
  );
}
