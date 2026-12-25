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

import { useEffect } from 'react';
import { Button, Icon, Label, Link, Text } from '@gravity-ui/uikit';
import { CircleExclamation } from '@gravity-ui/icons';
import { API_BASE } from '@/finik/shared/config/env';
import { formatDateTimeRu } from '@/finik/shared/lib/date';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifySuccess } from '@/finik/shared/lib/toasts';
import { useImboxAmoOAuthStatusQuery } from '../api/crm-api';
import styles from './crm-integration-tab.module.css';

export const IMBOX_OAUTH_RETURN_HASH = '#/settings?tab=crm&crmTab=integration&amocrm=connected';

/** URL возврата после OAuth amoCRM: настройки CRM → подвкладка «Интеграция». */
export function buildImboxOAuthReturnUrl(origin: string): string {
  return `${origin}/${IMBOX_OAUTH_RETURN_HASH}`;
}

/** URL старта OAuth amoCRM для кнопки в настройках CRM. */
export function buildImboxOAuthStartUrl(origin: string, reauthUrl: string): string {
  const returnUrl = buildImboxOAuthReturnUrl(origin);
  return `${API_BASE}${reauthUrl}?returnUrl=${encodeURIComponent(returnUrl)}`;
}

function formatTokenExpiry(value: string): string {
  return formatDateTimeRu(value.replace('T', ' ').slice(0, 19));
}

/**
 * Статус OAuth-подключения Imbox к amoCRM в карточке «Подключение amoCRM».
 * Предупреждение о необходимости авторизации показывается только здесь.
 */
export function AmoImboxOAuthStatus() {
  const oauthQuery = useImboxAmoOAuthStatusQuery();
  const state = oauthQuery.data;

  useEffect(() => {
    const rawHash = window.location.hash;
    const queryIndex = rawHash.indexOf('?');
    if (queryIndex === -1) {
      return;
    }

    const params = new URLSearchParams(rawHash.slice(queryIndex + 1));
    if (params.get('amocrm') !== 'connected') {
      return;
    }

    notifySuccess('amoCRM подключён', 'Статус подключения обновлён');
    params.delete('amocrm');
    const query = params.toString();
    window.history.replaceState(
      null,
      '',
      `${rawHash.slice(0, queryIndex)}${query ? `?${query}` : ''}`,
    );
    void oauthQuery.refetch();
  }, [oauthQuery]);

  if (oauthQuery.isLoading) {
    return (
      <div
        className={styles.oauthStatusLoading}
        role="status"
        aria-live="polite"
        data-qa="crm-amocrm-imbox-oauth-loading"
      >
        <Text color="secondary" variant="body-1">
          Проверяем подключение amoCRM…
        </Text>
      </div>
    );
  }

  if (oauthQuery.isError || !state) {
    return (
      <div
        className={`${styles.oauthStatus} ${styles.oauthStatusDanger}`}
        role="alert"
        data-qa="crm-amocrm-imbox-oauth-error"
      >
        <div className={styles.oauthStatusHeader}>
          <Icon
            data={CircleExclamation}
            size={16}
            className={styles.oauthStatusIcon}
            aria-hidden="true"
          />
          <Text variant="subheader-2" className={styles.oauthStatusTitle}>
            Не удалось проверить подключение amoCRM
          </Text>
        </div>
        <Text color="secondary" variant="body-1" className={styles.oauthStatusText}>
          {oauthQuery.error
            ? errorToMessage(oauthQuery.error)
            : 'Не удалось проверить подключение amoCRM.'}
        </Text>
        <div className={styles.oauthStatusActions}>
          <Button view="outlined" onClick={() => void oauthQuery.refetch()}>
            Повторить
          </Button>
        </div>
      </div>
    );
  }

  if (!state.configured) {
    return (
      <div
        className={`${styles.oauthStatus} ${styles.oauthStatusWarning}`}
        role="status"
        data-qa="crm-amocrm-imbox-oauth-not-configured"
      >
        <div className={styles.oauthStatusHeader}>
          <Icon
            data={CircleExclamation}
            size={16}
            className={styles.oauthStatusIcon}
            aria-hidden="true"
          />
          <Text variant="subheader-2" className={styles.oauthStatusTitle}>
            OAuth amoCRM не настроен
          </Text>
          <Label size="xs" theme="warning">
            Не настроено
          </Label>
        </div>
        <Text color="secondary" variant="body-1" className={styles.oauthStatusText}>
          Заполните {state.missingConfiguration.join(', ')} в карточке «Подключение amoCRM».
        </Text>
      </div>
    );
  }

  const connected = state.status === 'connected' && state.hasChatHistoryScope;
  const title = connected
    ? 'amoCRM подключён'
    : state.reauthRequired
      ? 'Требуется повторная авторизация amoCRM'
      : 'Нужна авторизация amoCRM';
  const startOAuth = (): void => {
    window.location.href = buildImboxOAuthStartUrl(window.location.origin, state.reauthUrl);
  };

  return (
    <div
      className={`${styles.oauthStatus} ${connected ? styles.oauthStatusConnected : styles.oauthStatusWarning}`}
      role="status"
      data-qa="crm-amocrm-imbox-oauth-status"
    >
      <div className={styles.oauthStatusHeader}>
        <Icon
          data={CircleExclamation}
          size={16}
          className={styles.oauthStatusIcon}
          aria-hidden="true"
        />
        <Text variant="subheader-2" className={styles.oauthStatusTitle}>
          {title}
        </Text>
        <Label size="xs" theme={connected ? 'success' : 'warning'}>
          {connected ? 'Подключено' : 'Требуется вход'}
        </Label>
        {state.webhookConfigured !== undefined ? (
          <Label size="xs" theme={state.webhookConfigured ? 'success' : 'warning'}>
            {state.webhookConfigured ? 'Вебхук настроен' : 'Вебхук не настроен'}
          </Label>
        ) : null}
      </div>
      <Text color="secondary" variant="body-1" className={styles.oauthStatusText}>
        {connected ? (
          <>
            История чатов доступна
            {state.accountId ? ` · аккаунт ${state.accountId}` : ''}
            {state.accessExpiresAt
              ? ` · токен действует до ${formatTokenExpiry(state.accessExpiresAt)}`
              : ''}
            .
          </>
        ) : (
          <>Разрешите доступ к истории внешних чатов, чтобы читать переписку в Finik.</>
        )}
      </Text>
      {state.lastError ? (
        <Text color="danger" variant="body-1" className={styles.oauthStatusText}>
          {state.lastError}
        </Text>
      ) : null}
      <div className={styles.oauthStatusActions}>
        <Button
          view={connected ? 'outlined' : 'action'}
          onClick={startOAuth}
          qa="crm-amocrm-imbox-oauth-start"
        >
          {connected ? 'Переавторизоваться' : 'Авторизоваться в amoCRM'}
        </Button>
        <Link
          href="https://www.amocrm.ru/developers/content/oauth/oauth"
          target="_blank"
          rel="noopener noreferrer"
          className={styles.inlineLink}
        >
          Подробнее
        </Link>
      </div>
    </div>
  );
}
