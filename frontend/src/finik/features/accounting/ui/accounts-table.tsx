'use client';

import { useState } from 'react';
import { Button, Label, Text } from '@gravity-ui/uikit';
import { ChevronDown, Pencil, TrashBin } from '@gravity-ui/icons';
import { ACCOUNT_TYPE_LABELS, type Account } from '../../../entities/accounting';
import { ACCOUNT_TYPE_THEMES, groupAccountsBySection } from './accounting-sections';
import styles from './accounting-ui.module.css';

export interface AccountsTableProps {
  accounts: Account[];
  canUpdate: boolean;
  canDelete: boolean;
  onEdit: (account: Account) => void;
  onDelete: (account: Account) => void;
}

function accountsCountLabel(count: number): string {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return `${count} счёт`;
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return `${count} счёта`;
  return `${count} счетов`;
}

export function AccountsTable({ accounts, canUpdate, canDelete, onEdit, onDelete }: AccountsTableProps) {
  const [collapsed, setCollapsed] = useState<Record<string, boolean>>({});
  const sections = groupAccountsBySection(accounts);
  const hasActions = canUpdate || canDelete;
  const columnCount = hasActions ? 4 : 3;

  const toggleSection = (key: string) => {
    setCollapsed((current) => ({ ...current, [key]: !current[key] }));
  };

  const renderActions = (account: Account) => (
    <div className={styles.rowActions}>
      {canUpdate ? (
        <Button
          view="flat"
          size="m"
          onClick={(event) => {
            event.stopPropagation();
            onEdit(account);
          }}
          aria-label="Изменить счёт"
          title="Изменить"
        >
          <Pencil width={16} height={16} />
        </Button>
      ) : null}
      {canDelete ? (
        <Button
          view="flat-danger"
          size="m"
          onClick={(event) => {
            event.stopPropagation();
            onDelete(account);
          }}
          aria-label="Удалить счёт"
          title="Удалить"
        >
          <TrashBin width={16} height={16} />
        </Button>
      ) : null}
    </div>
  );

  return (
    <div data-qa="accounting-accounts-table">
      <div className={styles.tableScroll}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th scope="col">Код</th>
              <th scope="col">Название</th>
              <th scope="col" className={styles.typeColumn}>
                Тип
              </th>
              {hasActions ? <th scope="col" className={styles.actionsCell} aria-label="Действия" /> : null}
            </tr>
          </thead>
          {sections.map((section) => {
            const isCollapsed = collapsed[section.key] === true;
            const bodyId = `accounting-section-${section.key}`;

            return (
              <tbody key={section.key} id={bodyId}>
                <tr className={styles.groupRow}>
                  <th colSpan={columnCount} scope="colgroup">
                    <button
                      type="button"
                      className={styles.groupToggle}
                      onClick={() => toggleSection(section.key)}
                      aria-expanded={!isCollapsed}
                      aria-controls={bodyId}
                    >
                      <ChevronDown
                        width={16}
                        height={16}
                        aria-hidden
                        className={`${styles.chevron}${isCollapsed ? ` ${styles.chevronCollapsed}` : ''}`}
                      />
                      <Text variant="subheader-2" as="span" className={styles.groupTitle}>
                        {section.title}
                      </Text>
                      <Text variant="caption-1" color="secondary" className={styles.groupCount}>
                        {accountsCountLabel(section.accounts.length)}
                      </Text>
                    </button>
                  </th>
                </tr>
                {isCollapsed
                  ? null
                  : section.accounts.map((account) => (
                      <tr key={account.id} className={styles.row}>
                        <td>
                          <span className={styles.accountCode}>{account.code}</span>
                        </td>
                        <td>
                          <div className={styles.accountName}>
                            <span className={styles.accountNameText}>{account.name}</span>
                            {account.isActive ? null : (
                              <Label size="xs" theme="unknown" className={styles.archivedLabel}>
                                Архив
                              </Label>
                            )}
                          </div>
                        </td>
                        <td className={styles.typeColumn}>
                          <Label size="xs" theme={ACCOUNT_TYPE_THEMES[account.accountType]}>
                            {ACCOUNT_TYPE_LABELS[account.accountType]}
                          </Label>
                        </td>
                        {hasActions ? <td className={styles.actionsCell}>{renderActions(account)}</td> : null}
                      </tr>
                    ))}
              </tbody>
            );
          })}
        </table>
      </div>

      <div className={styles.cards}>
        {sections.map((section) => {
          const isCollapsed = collapsed[section.key] === true;

          return (
            <section key={section.key} className={styles.mobileGroup}>
              <button
                type="button"
                className={styles.mobileGroupHeader}
                onClick={() => toggleSection(section.key)}
                aria-expanded={!isCollapsed}
              >
                <ChevronDown
                  width={16}
                  height={16}
                  aria-hidden
                  className={`${styles.chevron}${isCollapsed ? ` ${styles.chevronCollapsed}` : ''}`}
                />
                <Text variant="subheader-3" as="span" className={styles.groupTitle}>
                  {section.title}
                </Text>
                <Text variant="caption-1" color="secondary" className={styles.groupCount}>
                  {accountsCountLabel(section.accounts.length)}
                </Text>
              </button>
              {isCollapsed ? null : (
                <div className={styles.mobileGroupBody}>
                  {section.accounts.map((account) => (
                    <article key={account.id} className={styles.mobileCard}>
                      <div className={styles.mobileCardHeader}>
                        <div className={styles.mobileIdentity}>
                          <span className={styles.accountCode}>{account.code}</span>
                          <span className={styles.mobileName}>{account.name}</span>
                        </div>
                        <Label size="xs" theme={ACCOUNT_TYPE_THEMES[account.accountType]}>
                          {ACCOUNT_TYPE_LABELS[account.accountType]}
                        </Label>
                      </div>
                      {account.isActive ? null : (
                        <div>
                          <Label size="xs" theme="unknown">
                            Архив
                          </Label>
                        </div>
                      )}
                      {hasActions ? <div className={styles.mobileActions}>{renderActions(account)}</div> : null}
                    </article>
                  ))}
                </div>
              )}
            </section>
          );
        })}
      </div>
    </div>
  );
}
