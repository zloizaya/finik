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

import { useState } from 'react';
import { Button, Checkbox, Label, Text, TextInput } from '@gravity-ui/uikit';
import { PlugConnection } from '@gravity-ui/icons';
import type { Bizon365Settings } from '../../../entities/bizon365';
import { ContentCard, ErrorState, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useBizon365SettingsQuery,
  useTestBizon365ConnectionMutation,
  useUpdateBizon365SettingsMutation,
} from '../api/bizon365-api';

export function Bizon365SettingsTab() {
  const settingsQuery = useBizon365SettingsQuery();
  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки Bizon365 недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  return <Bizon365SettingsForm settings={settingsQuery.data} />;
}

function Bizon365SettingsForm({ settings }: { settings: Bizon365Settings }) {
  const updateMutation = useUpdateBizon365SettingsMutation();
  const testMutation = useTestBizon365ConnectionMutation();
  const [enabled, setEnabled] = useState(settings.enabled);
  const [projectId, setProjectId] = useState(settings.projectId);
  const [apiToken, setApiToken] = useState('');

  const save = async () => {
    try {
      const payload: { enabled: boolean; projectId: string; apiToken?: string } = {
        enabled,
        projectId: projectId.trim(),
      };
      if (apiToken.trim() !== '') payload.apiToken = apiToken.trim();
      await updateMutation.mutateAsync(payload);
      setApiToken('');
      notifySuccess('Настройки Bizon365 сохранены');
    } catch (error) {
      notifyError('Не удалось сохранить настройки Bizon365', errorToMessage(error));
    }
  };

  const test = async () => {
    try {
      const result = await testMutation.mutateAsync();
      notifySuccess(`Подключение работает, проектов: ${result.projects.length}`);
    } catch (error) {
      notifyError('Не удалось подключиться к Bizon365', errorToMessage(error));
    }
  };

  return (
    <ContentCard>
      <div style={{ display: 'grid', gap: 16, maxWidth: 640 }}>
        <div>
          <Text variant="subheader-2">Bizon365</Text>
          <Text color="secondary">
            Синхронизация вебинаров, зрителей и заказов. Данные забираются из Bizon365 по API.
          </Text>
        </div>

        <Checkbox checked={enabled} onUpdate={setEnabled} qa="bizon365-enabled">
          Интеграция включена
        </Checkbox>

        <TextInput
          label="Project ID"
          value={projectId}
          onUpdate={setProjectId}
          placeholder="Идентификатор проекта Bizon365"
          qa="bizon365-project-id"
        />

        <TextInput
          label="API-токен"
          type="password"
          value={apiToken}
          onUpdate={setApiToken}
          placeholder={settings.tokenConfigured ? 'Токен уже сохранён' : 'Вставьте X-Token'}
          qa="bizon365-api-token"
        />

        <Text color="secondary">
          Последняя синхронизация: {settings.lastSyncAt ? new Date(settings.lastSyncAt).toLocaleString('ru-RU') : '—'}
        </Text>

        <div style={{ display: 'flex', gap: 8 }}>
          <Button view="action" loading={updateMutation.isPending} onClick={() => void save()} qa="bizon365-save">
            Сохранить
          </Button>
          <Button
            view="outlined"
            loading={testMutation.isPending}
            onClick={() => void test()}
            qa="bizon365-test"
          >
            <PlugConnection width={16} height={16} />
            Проверить подключение
          </Button>
          {settings.tokenConfigured ? <Label theme="success">Токен настроен</Label> : null}
        </div>
      </div>
    </ContentCard>
  );
}
