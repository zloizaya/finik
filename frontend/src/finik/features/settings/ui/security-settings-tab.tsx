'use client';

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

import { useEffect, useRef, useState } from 'react';
import { Alert, Button, Checkbox, Link, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { TriangleExclamation } from '@gravity-ui/icons';
import { ConfirmDialog } from '../../../shared/ui';
import { notifySuccess } from '../../../shared/lib/toasts';
import { navigate } from '../../../app/router';
import { clearAuthSession } from '../../auth/model/auth-store';
import type { DatabasePurgeResult } from '../api/settings-api';
import { usePurgeDatabaseMutation } from '../api/settings-api';
import styles from './security-settings-tab.module.css';

/** Должна совпадать с DatabasePurgeServiceInterface::CONFIRMATION_PHRASE. */
const CONFIRMATION_PHRASE = 'УДАЛИТЬ ВСЕ ДАННЫЕ';

const BACKUP_INSTRUCTIONS_URL =
  'https://gitverse.ru/zloizaya/finik/src/branch/dev/docs/ops.md';

type DialogStep = 1 | 2 | 3;

/** Вкладка «Безопасность»: полная очистка базы данных с сохранением первого администратора. */
export function SecuritySettingsTab() {
  const [dialogOpen, setDialogOpen] = useState(false);
  const [step, setStep] = useState<DialogStep>(1);
  const [backupConfirmed, setBackupConfirmed] = useState(false);
  const [phrase, setPhrase] = useState('');
  const [discardOpen, setDiscardOpen] = useState(false);
  const [result, setResult] = useState<DatabasePurgeResult | null>(null);
  const backupRef = useRef<HTMLInputElement>(null);
  const phraseRef = useRef<HTMLInputElement>(null);
  const purgeMutation = usePurgeDatabaseMutation();

  const isPending = purgeMutation.isPending;
  const phraseMatches = phrase.trim() === CONFIRMATION_PHRASE;

  useEffect(() => {
    if (!dialogOpen) return;
    if (step === 1) backupRef.current?.focus();
    if (step === 2) phraseRef.current?.focus();
  }, [dialogOpen, step]);

  const resetState = () => {
    setDialogOpen(false);
    setStep(1);
    setBackupConfirmed(false);
    setPhrase('');
    setDiscardOpen(false);
    setResult(null);
    purgeMutation.reset();
  };

  const openDialog = () => {
    resetState();
    setDialogOpen(true);
  };

  const hasInput = backupConfirmed || phrase.length > 0;

  const handleDialogClose = () => {
    if (isPending || step === 3) return;
    if (hasInput) {
      setDiscardOpen(true);
      return;
    }
    resetState();
  };

  const handleCancel = () => {
    if (isPending) return;
    if (phrase.length > 0) {
      setDiscardOpen(true);
      return;
    }
    resetState();
  };

  const handlePurge = () => {
    if (!phraseMatches || isPending) return;

    purgeMutation.mutate(phrase.trim(), {
      onSuccess: (data) => {
        setResult(data);
        setStep(3);
        notifySuccess(
          'База данных очищена',
          `Сохранён администратор ${data.admin.email}. Удалено строк: ${data.deletedRows}, пользователей: ${data.deletedUsers}.`,
        );
      },
    });
  };

  const handleRelogin = () => {
    clearAuthSession();
    setDialogOpen(false);
    navigate('login');
  };

  const dialogTitle =
    step === 1 ? 'Очистка базы данных' : step === 2 ? 'Подтверждение очистки' : 'База данных очищена';

  return (
    <div className={styles.tab}>
      <section className={styles.zone} aria-labelledby="danger-zone-title">
        <div className={styles.zoneHeader}>
          <Text variant="header-2" as="h2" id="danger-zone-title">
            Опасная зона
          </Text>
          <Text variant="body-1" color="secondary">
            Необратимые операции с данными. Действуйте внимательно и не пропускайте резервное
            копирование.
          </Text>
        </div>

        <div className={styles.dangerCard}>
          <div className={styles.cardHeader}>
            <TriangleExclamation width={24} height={24} className={styles.icon} aria-hidden />
            <div className={styles.cardHeading}>
              <Text variant="subheader-1" as="h3">
                Очистка базы данных
              </Text>
              <Text variant="body-1" color="secondary">
                Полное удаление всех рабочих данных. Операция необратима.
              </Text>
            </div>
          </div>

          <div className={styles.columns}>
            <div className={`${styles.column} ${styles.deleteColumn}`}>
              <Text variant="subheader-2" as="h4" color="danger">
                Будет безвозвратно удалено
              </Text>
              <ul className={`${styles.list} ${styles.deleteList}`}>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Финансы.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Транзакции, счета, платежи, бюджеты, банковские подключения.
                  </Text>
                </li>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Справочники.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Контрагенты, контакты, договоры, сделки, проекты, товары.
                  </Text>
                </li>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Документы.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Документы, шаблоны и вложения.
                  </Text>
                </li>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Сотрудники и задачи.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Сотрудники, фонды, налоги, задачи, уведомления.
                  </Text>
                </li>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Служебное.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Настройки, API-токены, история импорта, журналы.
                  </Text>
                </li>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Пользователи.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Все, кроме первого администратора.
                  </Text>
                </li>
              </ul>
            </div>

            <div className={styles.column}>
              <Text variant="subheader-2" as="h4">
                Останется без изменений
              </Text>
              <ul className={styles.list}>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Пользователи.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Первый (самый ранний) администратор и его назначения ролей.
                  </Text>
                </li>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Доступ.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Определения ролей и прав RBAC.
                  </Text>
                </li>
                <li>
                  <Text variant="body-2" color="secondary" as="span">
                    Схема.{' '}
                  </Text>
                  <Text variant="body-2" as="span">
                    Таблица миграций; структура базы данных не меняется.
                  </Text>
                </li>
              </ul>
            </div>
          </div>

          <Alert
            theme="danger"
            view="filled"
            icon={<TriangleExclamation width={20} height={20} aria-hidden />}
            title="Сначала сделайте резервную копию"
            message="Восстановить удалённые записи после подтверждения невозможно."
            qa="db-purge-backup-warning"
          />

          <div className={styles.actionRow}>
            <Button
              view="outlined-danger"
              size="l"
              onClick={openDialog}
              qa="db-purge-open"
            >
              Очистить базу данных
            </Button>
            <Text variant="caption-2" color="secondary" className={styles.actionNote}>
              Операция выполняется одной транзакцией: при ошибке данные не изменяются.
            </Text>
          </div>
        </div>
      </section>

      <Dialog
        open={dialogOpen}
        onClose={handleDialogClose}
        maxWidth="m"
        qa="db-purge-dialog"
        aria-labelledby="db-purge-title"
        hasCloseButton={!isPending && step !== 3}
        disableEscapeKeyDown={isPending || step === 3 || discardOpen}
        disableOutsideClick={isPending || step === 3 || discardOpen}
      >
        <Dialog.Header caption={dialogTitle} id="db-purge-title" />

        {step === 1 && (
          <>
            <Dialog.Body>
              <div className={styles.dialogBody}>
                <Text variant="caption-2" color="secondary">
                  Шаг 1 из 2
                </Text>
                <Text variant="body-1">
                  Будут удалены все рабочие данные и пользователи, кроме первого администратора.
                  Определения ролей RBAC и схема миграций сохранятся.
                </Text>

                <div className={styles.confirmBlock}>
                  <Checkbox
                    checked={backupConfirmed}
                    onUpdate={setBackupConfirmed}
                    content="Я сделал(а) резервную копию базы данных"
                    size="l"
                    controlRef={backupRef}
                    controlProps={{
                      'aria-describedby': backupConfirmed
                        ? undefined
                        : 'db-purge-backup-hint',
                    }}
                    qa="db-purge-backup-confirm"
                  />
                  {!backupConfirmed && (
                    <Text
                      variant="caption-2"
                      color="secondary"
                      id="db-purge-backup-hint"
                      aria-live="polite"
                    >
                      Подтвердите, что у вас есть резервная копия
                    </Text>
                  )}
                  <Link
                    href={BACKUP_INSTRUCTIONS_URL}
                    target="_blank"
                    rel="noopener noreferrer"
                    view="primary"
                  >
                    Как сделать резервную копию
                  </Link>
                </div>
              </div>
            </Dialog.Body>
            <Dialog.Footer
              onClickButtonCancel={handleCancel}
              onClickButtonApply={() => setStep(2)}
              textButtonCancel="Отмена"
              textButtonApply="Продолжить"
              propsButtonApply={{
                disabled: !backupConfirmed,
                qa: 'db-purge-continue',
              }}
            />
          </>
        )}

        {step === 2 && (
          <>
            <Dialog.Body>
              <div className={styles.dialogBody}>
                <Text variant="caption-2" color="secondary">
                  Шаг 2 из 2
                </Text>

                <Alert
                  theme="danger"
                  view="outlined"
                  icon={<TriangleExclamation width={20} height={20} aria-hidden />}
                  message="После подтверждения все рабочие данные будут удалены без возможности восстановления."
                />

                <Button view="flat" size="s" onClick={() => setStep(1)} disabled={isPending}>
                  Назад к проверке резервной копии
                </Button>

                <TextInput
                  label="Введите контрольную фразу"
                  value={phrase}
                  onUpdate={setPhrase}
                  placeholder={CONFIRMATION_PHRASE}
                  size="l"
                  controlRef={phraseRef}
                  disabled={isPending}
                  hasClear
                  validationState={
                    phrase.length > 0 && !phraseMatches ? 'invalid' : undefined
                  }
                  errorMessage={
                    phrase.length > 0 && !phraseMatches ? 'Фраза введена неверно' : undefined
                  }
                  note={
                    <span id="db-purge-phrase-hint">
                      Ожидаемое значение:{' '}
                      <Text variant="code-inline-2" as="span">
                        {CONFIRMATION_PHRASE}
                      </Text>
                      . Регистр и пробелы важны.
                    </span>
                  }
                  controlProps={{
                    'aria-describedby': 'db-purge-phrase-hint',
                  }}
                  qa="db-purge-confirmation"
                />

                {purgeMutation.isError && (
                  <Alert
                    theme="danger"
                    view="outlined"
                    title="Ошибка"
                    message="Не удалось очистить базу данных. Данные не изменены. Повторите попытку."
                    actions={
                      <Button
                        view="normal"
                        size="s"
                        onClick={handlePurge}
                        disabled={isPending}
                      >
                        Повторить
                      </Button>
                    }
                    qa="db-purge-error"
                  />
                )}
              </div>
            </Dialog.Body>
            <Dialog.Footer
              onClickButtonCancel={handleCancel}
              onClickButtonApply={handlePurge}
              textButtonCancel="Отмена"
              textButtonApply="Очистить базу данных"
              preset="danger"
              loading={isPending}
              propsButtonApply={{
                view: 'outlined-danger',
                disabled: !phraseMatches || isPending,
                qa: 'db-purge-confirm',
              }}
            />
          </>
        )}

        {step === 3 && result && (
          <>
            <Dialog.Body>
              <div className={styles.dialogBody} role="status" aria-live="polite">
                <Alert
                  theme="success"
                  view="filled"
                  title="Очистка завершена"
                  message={`Все рабочие данные удалены. Сохранён администратор ${result.admin.email}. Текущая сессия завершена — для продолжения работы войдите снова.`}
                />
                <Text variant="body-1" color="secondary">
                  Удалено строк: {result.deletedRows}. Удалено пользователей:{' '}
                  {result.deletedUsers}. Очищено таблиц: {result.clearedTables}.
                </Text>
              </div>
            </Dialog.Body>
            <Dialog.Footer
              onClickButtonApply={handleRelogin}
              textButtonApply="Войти заново"
              propsButtonApply={{ qa: 'db-purge-relogin' }}
            />
          </>
        )}
      </Dialog>

      <ConfirmDialog
        open={discardOpen}
        title="Отменить очистку?"
        message="Введённые данные будут потеряны. База данных не изменится."
        confirmLabel="Отменить очистку"
        cancelLabel="Продолжить редактирование"
        danger
        onConfirm={resetState}
        onClose={() => setDiscardOpen(false)}
      />
    </div>
  );
}
