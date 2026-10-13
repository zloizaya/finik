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

/** Провайдер бота: `GET /bot/settings` → `providers[]`. */
export interface BotProviderSettings {
  provider: string;
  displayName: string;
  enabled: boolean;
  tokenConfigured: boolean;
  webhookConfigured: boolean;
  linkInstructions: string | null;
}

/** Тело `GET /bot/settings`. */
export interface BotSettings {
  providers: BotProviderSettings[];
  defaultWalletId: number | null;
  defaultDirection: string;
  allowedChatIds: string[];
}

/** Тело `PATCH /bot/settings`: только изменяемые поля. */
export interface UpdateBotSettingsPayload {
  provider?: string;
  enabled?: number;
  botToken?: string;
  defaultWalletId?: number | null;
  defaultDirection?: string;
  allowedChatIds?: string[];
}

/** Одноразовый код привязки: `POST /bot/link-code`. */
export interface BotLinkCode {
  code: string;
  expiresAt: string;
  expiresInSeconds: number;
  expiresInMinutes: number;
}

/** Привязка аккаунта: `GET /bot/links`. */
export interface BotUserLink {
  provider: string;
  providerLabel: string;
  externalUserId: string;
  userId: string;
  userEmail: string | null;
  userName: string | null;
  linkedAt: string;
}

/** Ответ `DELETE /bot/link`. */
export interface BotLinkDeleteResult {
  removed: number;
}

export const BOT_DIRECTIONS = ['expense', 'income'] as const;

export const BOT_DIRECTION_LABELS: Record<string, string> = {
  expense: 'Расход',
  income: 'Доход',
};
