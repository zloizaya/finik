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

import { describe, expect, it } from 'vitest';
import { imboxConversationFromApi, imboxMessageFromApi } from './imbox';

describe('imboxMessageFromApi', () => {
  it('maps downloaded and pending attachments', () => {
    const message = imboxMessageFromApi({
      id: 7,
      conversationId: 3,
      externalMessageId: 'csv:abc',
      direction: 'in',
      senderType: 'client',
      text: 'Файл',
      mediaUrl: 'https://example.amocrm.ru/files/7',
      mediaType: 'file',
      attachments: [
        {
          id: 11,
          fileName: 'счёт.pdf',
          mimeType: 'application/pdf',
          size: 1024,
          status: 'downloaded',
          downloadUrl: '/imbox/attachments/11/download',
        },
        {
          id: 12,
          fileName: null,
          mimeType: null,
          size: null,
          status: 'pending',
          downloadUrl: null,
        },
      ],
      createdAt: '2026-12-17T10:00:00+00:00',
    });

    expect(message.attachments).toEqual([
      {
        id: 11,
        fileName: 'счёт.pdf',
        mimeType: 'application/pdf',
        size: 1024,
        status: 'downloaded',
        downloadUrl: '/imbox/attachments/11/download',
      },
      {
        id: 12,
        fileName: null,
        mimeType: null,
        size: null,
        status: 'pending',
        downloadUrl: null,
      },
    ]);
  });

  it('defaults attachments to an empty list', () => {
    const message = imboxMessageFromApi({
      id: 7,
      conversationId: 3,
      externalMessageId: 'csv:abc',
      direction: 'in',
      senderType: 'client',
      createdAt: '2026-12-17T10:00:00+00:00',
    });

    expect(message.attachments).toEqual([]);
  });

  it('maps Wazzup chat metadata and reply flag', () => {
    const conversation = imboxConversationFromApi({
      id: 5,
      provider: 'wazzup',
      channel: 'whatsapp',
      externalConversationId: 'ch:chat',
      chatId: 'chat',
      chatType: 'whatsapp',
      canReply: true,
    });

    expect(conversation.chatId).toBe('chat');
    expect(conversation.chatType).toBe('whatsapp');
    expect(conversation.canReply).toBe(true);
  });
});
