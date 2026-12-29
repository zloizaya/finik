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

import { useMemo, useState } from 'react';
import { Button, Disclosure, Icon, Label, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import { CircleInfo, Copy, Magnifier } from '@gravity-ui/icons';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { PlaceholderDefinition } from '../../../entities/document-template';
import { useDocumentTemplatePlaceholdersQuery } from '../api/document-template-api';
import { documentTypeLabel } from '../model/document-templates-view';
import {
  buildPlaceholderGroups,
  copyTextToClipboard,
  placeholderExampleText,
  placeholderToken,
  placeholderTypeSelection,
  PLACEHOLDER_PREVIEW_LIMIT,
  type PlaceholderCategory,
} from '../model/placeholder-catalog-model';
import styles from './document-template.module.css';

export interface PlaceholderCatalogProps {
  /** Тот же вид документа, что выбран в фильтре таблицы: `all` или `DocumentTemplateType`. */
  documentType?: string;
  /** Внутри внешнего Disclosure на узких экранах — не дублировать заголовок. */
  embedded?: boolean;
}

/**
 * Справочник плейсхолдеров: какие ключи `{{…}}` можно использовать в DOCX/XLSX/HTML
 * шаблоне. Управляется видом документа из фильтра таблицы (отдельного селектора
 * нет), группируется по namespace ключа и позволяет скопировать ключ в буфер.
 * Отдельный запрос `GET /document-templates/placeholders`.
 */
export function PlaceholderCatalog({
  documentType = 'all',
  embedded = false,
}: PlaceholderCatalogProps) {
  const selectedType = placeholderTypeSelection(documentType);
  const query = useDocumentTemplatePlaceholdersQuery(selectedType);

  const [search, setSearch] = useState('');
  const [expanded, setExpanded] = useState<ReadonlySet<string>>(() => new Set());
  const [showAll, setShowAll] = useState<Record<string, boolean>>({});

  const { groups, total, matched } = useMemo(
    () => buildPlaceholderGroups(query.data ?? {}, documentType, search),
    [query.data, documentType, search],
  );

  const searchActive = search.trim() !== '';

  const handleCopy = async (definition: PlaceholderDefinition) => {
    const token = placeholderToken(definition.key);
    try {
      await copyTextToClipboard(token);
      notifySuccess('Плейсхолдер скопирован', token);
    } catch (error) {
      notifyError(
        'Не удалось скопировать плейсхолдер',
        `Скопируйте вручную: ${token}. ${errorToMessage(error)}`,
      );
    }
  };

  const toggleCategory = (id: string, nextExpanded: boolean) => {
    setExpanded((previous) => {
      const next = new Set(previous);
      if (nextExpanded) next.add(id);
      else next.delete(id);
      return next;
    });
  };

  const toggleShowAll = (id: string) => {
    setShowAll((previous) => ({ ...previous, [id]: !previous[id] }));
  };

  let content: React.ReactNode;

  if (query.isLoading) {
    content = <SectionLoader label="Загрузка справочника плейсхолдеров" />;
  } else if (query.isError) {
    content = (
      <ErrorState
        message={errorToMessage(query.error)}
        onRetry={() => void query.refetch()}
      />
    );
  } else if (total === 0) {
    content = (
      <EmptyState
        title="Плейсхолдеры не найдены"
        description="Для выбранного вида документа плейсхолдеры не описаны — шаблон будет выведен как есть."
      />
    );
  } else if (matched === 0) {
    content = (
      <EmptyState
        title="Ничего не найдено"
        description="Измените поисковый запрос по ключу, названию или описанию."
        action={
          <Button view="outlined" onClick={() => setSearch('')} qa="document-template-placeholders-clear-search">
            Очистить поиск
          </Button>
        }
      />
    );
  } else {
    content = (
      <div
        className={styles.catalogCategories}
        data-qa={`document-template-placeholders-${documentType}`}
      >
        {groups.map((category) => (
          <PlaceholderCategorySection
            key={category.id}
            category={category}
            expanded={searchActive || expanded.has(category.id)}
            searchActive={searchActive}
            showAll={showAll[category.id] === true}
            onToggle={(next) => toggleCategory(category.id, next)}
            onToggleShowAll={() => toggleShowAll(category.id)}
            onCopy={(definition) => void handleCopy(definition)}
          />
        ))}
      </div>
    );
  }

  return (
    <div
      className={embedded ? `${styles.catalog} ${styles.catalogEmbedded}` : styles.catalog}
      data-qa="document-template-placeholders"
    >
      {!embedded ? (
        <div className={styles.catalogHeader}>
          <div className={styles.catalogTitleWrap}>
            <Text as="h2" variant="subheader-2">
              Справочник плейсхолдеров
            </Text>
            <Text color="secondary" variant="body-2">
              Ключи для подстановки данных документа в шаблон.
            </Text>
          </div>
          <Label theme="info" size="xs" qa="document-template-placeholder-type">
            {documentTypeLabel(documentType)}
          </Label>
        </div>
      ) : null}

      <div className={styles.syntaxCallout} role="note" data-qa="document-template-placeholders-syntax">
        <Icon data={CircleInfo} size={16} className={styles.calloutIcon} aria-hidden />
        <Text variant="body-2" className={styles.calloutText}>
          В файле шаблона ключ подставляется в двойных фигурных скобках:{' '}
          <Text variant="code-2">{placeholderToken('document.number')}</Text>. Ключ, которого нет
          в справочнике вида документа, при печати заменяется пустой строкой.
        </Text>
      </div>

      {query.isSuccess && total > 0 ? (
        <div className={styles.catalogSearchRow}>
          <TextInput
            label="Поиск плейсхолдера"
            placeholder="Ключ, название или описание"
            value={search}
            onUpdate={setSearch}
            hasClear
            startContent={<Icon data={Magnifier} size={16} aria-hidden />}
            qa="document-template-placeholders-search"
          />
          <Text
            color="secondary"
            variant="caption-1"
            className={styles.catalogCount}
            role="status"
            aria-live="polite"
            data-qa="document-template-placeholders-count"
          >
            {searchActive ? `Найдено: ${matched} из ${total}` : `Всего: ${total}`}
          </Text>
        </div>
      ) : null}

      {content}
    </div>
  );
}

function PlaceholderCategorySection({
  category,
  expanded,
  searchActive,
  showAll,
  onToggle,
  onToggleShowAll,
  onCopy,
}: {
  category: PlaceholderCategory;
  expanded: boolean;
  searchActive: boolean;
  showAll: boolean;
  onToggle: (expanded: boolean) => void;
  onToggleShowAll: () => void;
  onCopy: (definition: PlaceholderDefinition) => void;
}) {
  const hasMore = !searchActive && category.items.length > PLACEHOLDER_PREVIEW_LIMIT;
  const visible =
    searchActive || showAll ? category.items : category.items.slice(0, PLACEHOLDER_PREVIEW_LIMIT);

  return (
    <Disclosure
      size="m"
      expanded={expanded}
      onUpdate={onToggle}
      qa={`document-template-placeholder-category-${category.id}`}
      summary={
        <span className={styles.categorySummary}>
          <Text variant="subheader-3">{category.label}</Text>
          <Label
            theme="utility"
            size="xs"
            qa={`document-template-placeholder-count-${category.id}`}
          >
            {category.items.length}
          </Label>
        </span>
      }
    >
      <ul className={styles.placeholderList}>
        {visible.map((definition) => {
          const token = placeholderToken(definition.key);
          return (
            <li
              key={definition.key}
              className={styles.placeholderItem}
              data-qa={`document-template-placeholder-${definition.key}`}
            >
              <div className={styles.placeholderHead}>
                <Tooltip
                  content={placeholderExampleText(definition.example)}
                  placement="top"
                  openDelay={200}
                >
                  <Button
                    view="flat"
                    size="s"
                    className={styles.placeholderTokenButton}
                    onClick={() => onCopy(definition)}
                    aria-label={`Скопировать плейсхолдер ${token}`}
                    qa={`document-template-placeholder-copy-${definition.key}`}
                  >
                    <Text variant="code-2">{token}</Text>
                    <Icon data={Copy} size={14} aria-hidden />
                  </Button>
                </Tooltip>
                <Text variant="body-2" className={styles.placeholderLabel}>
                  {definition.label}
                </Text>
              </div>
              {definition.description ? (
                <Text color="secondary" variant="caption-1" className={styles.placeholderDescription}>
                  {definition.description}
                </Text>
              ) : null}
              {definition.example ? (
                <Text color="secondary" variant="caption-1" className={styles.placeholderExample}>
                  Пример: <Text variant="code-2">{definition.example}</Text>
                </Text>
              ) : null}
            </li>
          );
        })}
      </ul>
      {hasMore ? (
        <Button
          view="flat"
          size="s"
          onClick={onToggleShowAll}
          aria-expanded={showAll}
          qa={`document-template-placeholder-show-all-${category.id}`}
        >
          {showAll ? 'Свернуть список' : `Показать все (${category.items.length})`}
        </Button>
      ) : null}
    </Disclosure>
  );
}
