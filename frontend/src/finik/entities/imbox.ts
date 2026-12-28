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

export type ImboxProvider = 'amocrm' | 'telegram' | 'max' | 'wazzup' | 'website' | 'other';
export type ImboxChannel = 'telegram' | 'whatsapp' | 'viber' | 'website' | 'amocrm' | 'max' | 'other';
export type ImboxConversationStatus = 'open' | 'closed' | 'needs_reply' | 'no_reply_needed';
export type ImboxDirection = 'in' | 'out';
export type ImboxSenderType = 'client' | 'user' | 'bot' | 'system';
export type ImboxParticipantType = 'client' | 'user' | 'bot' | 'system';
export type ImboxLinkEntityType = 'deal' | 'contact' | 'counterparty';
export type ImboxAttachmentStatus = 'pending' | 'downloaded' | 'failed';

export interface ImboxConversation {
  id: number;
  provider: ImboxProvider;
  providerLabel: string;
  channel: ImboxChannel;
  channelLabel: string;
  externalConversationId: string;
  chatId: string | null;
  chatType: string | null;
  status: ImboxConversationStatus;
  statusLabel: string;
  subject: string;
  lastMessageAt: string | null;
  lastMessagePreview: string | null;
  unreadCount: number;
  isFavorite: boolean;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contactId: number | null;
  contactName: string | null;
  dealId: number | null;
  dealTitle: string | null;
  responsibleUserId: number | null;
  canReply: boolean;
  createdAt: string;
  updatedAt: string | null;
}

export interface ImboxAttachment {
  id: number;
  fileName: string | null;
  mimeType: string | null;
  size: number | null;
  status: ImboxAttachmentStatus;
  downloadUrl: string | null;
}

export interface ImboxMessage {
  id: number;
  conversationId: number;
  externalMessageId: string;
  direction: ImboxDirection;
  directionLabel: string;
  senderType: ImboxSenderType;
  senderTypeLabel: string;
  senderName: string | null;
  senderAvatarUrl: string | null;
  text: string | null;
  mediaUrl: string | null;
  mediaType: string | null;
  mediaMetadata: Record<string, unknown> | null;
  attachments: ImboxAttachment[];
  deliveryStatus: string | null;
  createdAt: string;
  readAt: string | null;
  isRead: boolean;
  updatedAt: string | null;
}

export interface ImboxParticipant {
  id: number;
  conversationId: number;
  participantType: ImboxParticipantType;
  participantTypeLabel: string;
  externalParticipantId: string;
  name: string | null;
  avatarUrl: string | null;
  phone: string | null;
  email: string | null;
  userId: number | null;
  contactId: number | null;
  createdAt: string;
  updatedAt: string | null;
}

export interface ImboxConversationFilters {
  provider?: ImboxProvider | null;
  channel?: ImboxChannel | null;
  status?: ImboxConversationStatus | null;
  counterpartyId?: number | null;
  contactId?: number | null;
  dealId?: number | null;
  responsibleUserId?: number | null;
  isFavorite?: boolean | null;
  search?: string | null;
  dateFrom?: string | null;
  dateTo?: string | null;
  sort?: string | null;
  page?: number;
  perPage?: number;
}

export interface ImboxSyncResult {
  conversationsCreated: number;
  conversationsUpdated: number;
  messagesCreated: number;
  messagesUpdated: number;
  participantsCreated: number;
  participantsUpdated: number;
  errors: number;
}

export interface ImboxAmoOAuthStatus {
  configured: boolean;
  missingConfiguration: string[];
  status: 'disconnected' | 'pending' | 'connected' | 'invalid';
  accountId: string | null;
  subdomain: string | null;
  tokenMask: string | null;
  scopes: string[];
  hasChatHistoryScope: boolean;
  accessExpiresAt: string | null;
  lastError: string | null;
  reauthRequired: boolean;
  reauthUrl: string;
  webhookConfigured?: boolean;
}

function nullableString(value: unknown): string | null {
  return value == null ? null : String(value);
}

function nullableNumber(value: unknown): number | null {
  return value == null ? null : Number(value);
}

export function imboxAttachmentFromApi(raw: Record<string, unknown>): ImboxAttachment {
  return {
    id: Number(raw.id ?? 0),
    fileName: nullableString(raw.fileName),
    mimeType: nullableString(raw.mimeType),
    size: nullableNumber(raw.size),
    status: String(raw.status ?? 'pending') as ImboxAttachmentStatus,
    downloadUrl: nullableString(raw.downloadUrl),
  };
}

export function imboxConversationFromApi(raw: Record<string, unknown>): ImboxConversation {
  return {
    id: Number(raw.id ?? 0),
    provider: String(raw.provider ?? 'other') as ImboxProvider,
    providerLabel: String(raw.providerLabel ?? ''),
    channel: String(raw.channel ?? 'other') as ImboxChannel,
    channelLabel: String(raw.channelLabel ?? ''),
    externalConversationId: String(raw.externalConversationId ?? ''),
    chatId: nullableString(raw.chatId),
    chatType: nullableString(raw.chatType),
    status: String(raw.status ?? 'open') as ImboxConversationStatus,
    statusLabel: String(raw.statusLabel ?? ''),
    subject: String(raw.subject ?? ''),
    lastMessageAt: nullableString(raw.lastMessageAt),
    lastMessagePreview: nullableString(raw.lastMessagePreview),
    unreadCount: Number(raw.unreadCount ?? 0),
    isFavorite: Boolean(raw.isFavorite),
    counterpartyId: raw.counterpartyId == null ? null : Number(raw.counterpartyId),
    counterpartyName: nullableString(raw.counterpartyName),
    contactId: raw.contactId == null ? null : Number(raw.contactId),
    contactName: nullableString(raw.contactName),
    dealId: raw.dealId == null ? null : Number(raw.dealId),
    dealTitle: nullableString(raw.dealTitle),
    responsibleUserId: raw.responsibleUserId == null ? null : Number(raw.responsibleUserId),
    canReply: Boolean(raw.canReply),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: nullableString(raw.updatedAt),
  };
}

export function imboxMessageFromApi(raw: Record<string, unknown>): ImboxMessage {
  const rawAttachments = Array.isArray(raw.attachments) ? raw.attachments : [];
  const attachments = rawAttachments
    .filter((item): item is Record<string, unknown> => item != null && typeof item === 'object')
    .map(imboxAttachmentFromApi);

  return {
    id: Number(raw.id ?? 0),
    conversationId: Number(raw.conversationId ?? 0),
    externalMessageId: String(raw.externalMessageId ?? ''),
    direction: String(raw.direction ?? 'in') as ImboxDirection,
    directionLabel: String(raw.directionLabel ?? ''),
    senderType: String(raw.senderType ?? 'client') as ImboxSenderType,
    senderTypeLabel: String(raw.senderTypeLabel ?? ''),
    senderName: nullableString(raw.senderName),
    senderAvatarUrl: nullableString(raw.senderAvatarUrl),
    text: nullableString(raw.text),
    mediaUrl: nullableString(raw.mediaUrl),
    mediaType: nullableString(raw.mediaType),
    mediaMetadata: raw.mediaMetadata && typeof raw.mediaMetadata === 'object'
      ? (raw.mediaMetadata as Record<string, unknown>)
      : null,
    attachments,
    deliveryStatus: nullableString(raw.deliveryStatus),
    createdAt: String(raw.createdAt ?? ''),
    readAt: nullableString(raw.readAt),
    isRead: Boolean(raw.isRead),
    updatedAt: nullableString(raw.updatedAt),
  };
}

export function imboxParticipantFromApi(raw: Record<string, unknown>): ImboxParticipant {
  return {
    id: Number(raw.id ?? 0),
    conversationId: Number(raw.conversationId ?? 0),
    participantType: String(raw.participantType ?? 'client') as ImboxParticipantType,
    participantTypeLabel: String(raw.participantTypeLabel ?? ''),
    externalParticipantId: String(raw.externalParticipantId ?? ''),
    name: nullableString(raw.name),
    avatarUrl: nullableString(raw.avatarUrl),
    phone: nullableString(raw.phone),
    email: nullableString(raw.email),
    userId: raw.userId == null ? null : Number(raw.userId),
    contactId: raw.contactId == null ? null : Number(raw.contactId),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: nullableString(raw.updatedAt),
  };
}
