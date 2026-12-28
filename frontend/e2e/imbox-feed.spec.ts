/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

const BASE_CONVERSATION = {
  id: 973,
  provider: 'wazzup',
  providerLabel: 'Wazzup',
  channel: 'whatsapp',
  channelLabel: 'WhatsApp',
  externalConversationId: 'wz-conv-973',
  chatId: null,
  chatType: null,
  status: 'needs_reply',
  statusLabel: 'Требует ответа',
  subject: 'Тестовый диалог',
  lastMessageAt: '2026-12-28T14:05:00+00:00',
  lastMessagePreview: 'Ахахаха.... Работает-)))',
  unreadCount: 0,
  isFavorite: false,
  counterpartyId: null,
  counterpartyName: null,
  contactId: null,
  contactName: null,
  dealId: null,
  dealTitle: null,
  responsibleUserId: null,
  canReply: true,
  createdAt: '2026-12-28T14:04:00+00:00',
  updatedAt: null,
};

function message(
  id: number,
  direction: 'in' | 'out',
  text: string,
  createdAt: string,
  extra: Record<string, unknown> = {},
) {
  return {
    id,
    conversationId: 973,
    externalMessageId: `ext-${id}`,
    direction,
    directionLabel: direction === 'in' ? 'Входящее' : 'Исходящее',
    senderType: direction === 'in' ? 'client' : 'user',
    senderTypeLabel: direction === 'in' ? 'Клиент' : 'Сотрудник',
    senderName: direction === 'in' ? 'Сергей Клиент' : 'Абрамов Алексей',
    senderAvatarUrl: null,
    text,
    mediaUrl: null,
    mediaType: null,
    mediaMetadata: null,
    attachments: [],
    deliveryStatus: direction === 'out' ? 'read' : null,
    createdAt,
    readAt: null,
    isRead: direction === 'out',
    updatedAt: null,
    ...extra,
  };
}

const PRODUCTION_MESSAGES = [
  message(5028, 'in', 'Тест', '2026-12-28T14:04:00+00:00', {
    senderName: 'Сергей Александрович Длиннофамильный',
  }),
  message(5029, 'out', 'ответ из финика', '2026-12-28T14:05:24+00:00'),
  message(5030, 'in', 'Ахахаха.... Работает-)))', '2026-12-28T14:05:00+00:00', {
    senderName: 'Сергей Александрович Длиннофамильный',
  }),
];

test('Imbox feed shows Тест → ответ из финика → Ахахаха in id order (left/right/left)', async ({
  page,
}, testInfo) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    modules: { imbox: true },
    imboxConversations: [BASE_CONVERSATION],
    imboxMessages: [...PRODUCTION_MESSAGES, PRODUCTION_MESSAGES[0]],
  });
  await page.goto('/#/imbox?conversation=973');
  await expect(qa(page, 'imbox-messages')).toBeVisible();

  const articleIds = page.locator('[data-qa^="imbox-message-"]');
  await expect(articleIds).toHaveCount(3);
  await expect(page.locator('[data-qa="imbox-message-5028"]')).toContainText('Тест');
  await expect(page.locator('[data-qa="imbox-message-5029"]')).toContainText('ответ из финика');
  await expect(page.locator('[data-qa="imbox-message-5030"]')).toContainText(
    'Ахахаха.... Работает-)))',
  );

  const order = await articleIds.evaluateAll((nodes) =>
    nodes.map((node) => node.getAttribute('data-qa')),
  );
  expect(order).toEqual(['imbox-message-5028', 'imbox-message-5029', 'imbox-message-5030']);

  const geometry = await page.evaluate(() => {
    const container = document.querySelector<HTMLElement>('[data-qa="imbox-messages"]');
    if (!container) return null;
    const containerRect = container.getBoundingClientRect();
    const midpoint = containerRect.left + containerRect.width / 2;
    const bubbles = ['5028', '5029', '5030'].map((id) => {
      const element = document.querySelector<HTMLElement>(`[data-qa="imbox-bubble-${id}"]`);
      const rect = element?.getBoundingClientRect();
      return rect
        ? {
            id,
            left: rect.left,
            right: rect.right,
            side: rect.left + rect.width / 2 < midpoint ? 'left' : 'right',
          }
        : null;
    });
    const author = document.querySelector<HTMLElement>('[data-qa="imbox-author-5028"]');
    const authorStyle = author ? getComputedStyle(author) : null;
    return {
      bubbles,
      authorText: author?.textContent ?? null,
      authorWhiteSpace: authorStyle?.whiteSpace ?? null,
      authorTextOverflow: authorStyle?.textOverflow ?? null,
      docScrollWidth: document.documentElement.scrollWidth,
      docClientWidth: document.documentElement.clientWidth,
    };
  });
  expect(geometry).not.toBeNull();
  if (!geometry) return;
  expect(geometry.bubbles.map((bubble) => bubble?.side)).toEqual(['left', 'right', 'left']);
  expect(geometry.authorText).toBe('Сергей Александрович Длиннофамильный');
  expect(geometry.authorWhiteSpace).not.toBe('nowrap');
  expect(geometry.authorTextOverflow).not.toBe('ellipsis');
  expect(geometry.docScrollWidth).toBeLessThanOrEqual(geometry.docClientWidth + 1);

  // Повторный polling не должен плодить дубли или менять порядок.
  await page.waitForTimeout(5200);
  await expect(articleIds).toHaveCount(3);
  const orderAfterPoll = await articleIds.evaluateAll((nodes) =>
    nodes.map((node) => node.getAttribute('data-qa')),
  );
  expect(orderAfterPoll).toEqual(['imbox-message-5028', 'imbox-message-5029', 'imbox-message-5030']);

  await page.screenshot({ path: testInfo.outputPath('imbox-feed-production.png'), fullPage: true });
});

test('Imbox feed groups consecutive same-author messages and shows full author name', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const conversation = { ...BASE_CONVERSATION, id: 974 };
  const messages = [
    message(10, 'out', 'Первое исходящее', '2026-12-28T10:00:00+00:00', { conversationId: 974 }),
    message(11, 'out', 'Второе исходящее', '2026-12-28T10:01:00+00:00', { conversationId: 974 }),
    message(12, 'in', 'Ответ клиента', '2026-12-28T10:02:00+00:00', {
      conversationId: 974,
      senderName: 'Очень Длинное Имя Клиента Для Проверки',
    }),
  ];
  await login(page, 'admin', {
    modules: { imbox: true },
    imboxConversations: [conversation],
    imboxMessages: messages,
  });
  await page.goto('/#/imbox?conversation=974');
  await expect(qa(page, 'imbox-messages')).toBeVisible();
  await expect(page.locator('[data-qa="imbox-message-10"]')).toBeVisible();
  await expect(page.locator('[data-qa="imbox-message-11"]')).toBeVisible();
  await expect(page.locator('[data-qa="imbox-message-12"]')).toBeVisible();

  // У первого сообщения группы есть автор и аватар, у второго — нет.
  await expect(page.locator('[data-qa="imbox-author-10"]')).toBeVisible();
  await expect(page.locator('[data-qa="imbox-author-11"]')).toHaveCount(0);
  await expect(page.locator('[data-qa="imbox-author-12"]')).toContainText(
    'Очень Длинное Имя Клиента Для Проверки',
  );
  await expect(page.locator('[data-qa="imbox-message-10"]')).toContainText('Абрамов Алексей');
  await expect(page.locator('[data-qa="imbox-message-11"]')).not.toContainText('Абрамов Алексей');
});

test('Imbox failed outgoing message shows error and retry sends via Wazzup', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  const requestLog: string[] = [];
  const conversation = { ...BASE_CONVERSATION, id: 975 };
  const failed = message(6001, 'out', 'Не ушло', '2026-12-28T11:00:00+00:00', {
    conversationId: 975,
    deliveryStatus: 'failed',
    isRead: false,
  });
  await login(page, 'admin', {
    modules: { imbox: true },
    imboxConversations: [conversation],
    imboxMessages: [failed],
    requestLog,
  });
  await page.goto('/#/imbox?conversation=975');
  await expect(qa(page, 'imbox-messages')).toBeVisible();
  await expect(page.locator('[data-qa="imbox-message-6001"]')).toContainText('Ошибка');
  const retry = page.locator('[data-qa="imbox-retry-6001"]');
  await expect(retry).toBeVisible();
  await retry.click();
  await expect.poll(() => requestLog.some((entry) => entry.startsWith('POST /wazzup/message'))).toBe(
    true,
  );
  await expect(page.locator('[data-qa="imbox-message-6002"]')).toContainText('Не ушло');
});

test('Imbox loads older history preserving scroll anchor', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  const requestLog: string[] = [];
  const conversation = { ...BASE_CONVERSATION, id: 976 };
  const messages = Array.from({ length: 55 }, (_, index) => {
    const id = index + 1;
    return message(
      id,
      id % 2 === 0 ? 'out' : 'in',
      `Сообщение ${id}`,
      `2026-12-28T12:${String(index).padStart(2, '0')}:00+00:00`,
      { conversationId: 976 },
    );
  });
  await login(page, 'admin', {
    modules: { imbox: true },
    imboxConversations: [conversation],
    imboxMessages: messages,
    requestLog,
  });
  await page.goto('/#/imbox?conversation=976');
  await expect(qa(page, 'imbox-messages')).toBeVisible();
  await expect(page.locator('[data-qa="imbox-message-55"]')).toBeVisible();
  await expect(qa(page, 'imbox-load-older')).toBeVisible();

  const before = await page.evaluate(() => {
    const scroll = document.querySelector<HTMLElement>('[data-qa="imbox-messages"]');
    const first = document.querySelector<HTMLElement>('[data-qa^="imbox-message-"]');
    if (scroll) {
      scroll.scrollTop = 0;
      scroll.dispatchEvent(new Event('scroll'));
    }
    return {
      rowKey: first?.getAttribute('data-row-key') ?? null,
      top: first?.getBoundingClientRect().top ?? null,
    };
  });
  await expect.poll(() => requestLog.some((entry) => entry.includes('beforeId=6'))).toBe(true);
  await expect
    .poll(async () =>
      page.evaluate(() => {
        const scroll = document.querySelector<HTMLElement>('[data-qa="imbox-messages"]');
        return scroll ? scroll.scrollTop > 0 : false;
      }),
    )
    .toBe(true);
  if (before.rowKey) {
    await expect(page.locator(`[data-row-key="${before.rowKey}"]`)).toBeVisible();
  }
});

test('Imbox client tab creates client in offcanvas and auto-links conversation', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  const requestLog: string[] = [];
  const conversation = { ...BASE_CONVERSATION, id: 977 };
  await login(page, 'admin', {
    modules: { imbox: true },
    imboxConversations: [conversation],
    imboxMessages: [message(7001, 'in', 'Здравствуйте', '2026-12-28T13:00:00+00:00', { conversationId: 977 })],
    imboxParticipants: [
      {
        id: 1,
        conversationId: 977,
        participantType: 'client',
        participantTypeLabel: 'Клиент',
        externalParticipantId: 'client-977',
        name: 'Сергей Предзаполненный',
        phone: '+7 999 555-44-33',
        email: 'sergey@example.com',
      },
    ],
    requestLog,
  });
  await page.goto('/#/imbox?conversation=977&tab=client');
  await expect(qa(page, 'imbox-messages')).toBeVisible();
  const addButton = page.locator('[data-qa="imbox-client-add"]');
  await expect(addButton).toBeVisible();
  await addButton.click();
  await expect(page.locator('[data-qa="imbox-tabpanel-client"]')).not.toContainText('Не привязано');
  await expect(page.locator('[data-qa="imbox-tabpanel-client"]')).not.toContainText(
    'Сущность не привязана',
  );
  const drawer = page.locator('[data-qa="imbox-client-drawer"]');
  await expect(drawer).toBeVisible();
  await expect(drawer.locator('[data-qa="imbox-client-full-name"] input')).toHaveValue(
    'Сергей Предзаполненный',
  );
  await expect(drawer.locator('[data-qa="imbox-client-phone"] input')).toHaveValue(
    '+7 999 555-44-33',
  );
  await expect(drawer.locator('[data-qa="imbox-client-email"] input')).toHaveValue(
    'sergey@example.com',
  );
  await drawer.locator('[data-qa="imbox-client-full-name"] input').fill('Новый Клиент');
  await drawer.locator('[data-qa="imbox-client-phone"] input').fill('+7 999 123-45-67');
  await drawer.locator('[data-qa="imbox-client-submit"]').click();
  await expect(drawer).toBeHidden();
  await expect
    .poll(() => requestLog.some((entry) => entry.startsWith('POST /imbox/conversations/977/link')))
    .toBe(true);
  await expect(page.locator('[data-qa="imbox-tabpanel-client"]')).toContainText('Новый Клиент');
  await expect(page.locator('[data-qa="imbox-client-add"]')).toHaveCount(0);
  await expect(page.locator('[data-qa="imbox-tabpanel-client"]')).not.toContainText('Привязано');
  await expect(page.getByRole('button', { name: 'Отвязать клиента' })).toBeVisible();
});

test('Imbox client tab prefills from chat fallback and hides binding block', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const conversation = {
    ...BASE_CONVERSATION,
    id: 978,
    chatId: '+79990001122',
    subject: 'Fallback диалог',
  };
  await login(page, 'admin', {
    modules: { imbox: true },
    imboxConversations: [conversation],
    imboxMessages: [
      message(7101, 'in', 'Здравствуйте', '2026-12-28T13:00:00+00:00', {
        conversationId: 978,
        senderName: 'Иван Фолбэк',
      }),
    ],
  });
  await page.goto('/#/imbox?conversation=978&tab=client');
  await expect(qa(page, 'imbox-messages')).toBeVisible();
  await page.locator('[data-qa="imbox-client-add"]').click();
  const drawer = page.locator('[data-qa="imbox-client-drawer"]');
  await expect(drawer.locator('[data-qa="imbox-client-full-name"] input')).toHaveValue(
    'Иван Фолбэк',
  );
  await expect(drawer.locator('[data-qa="imbox-client-phone"] input')).toHaveValue('+79990001122');
});

test('Imbox conversation tab assigns responsible and hides empty fields', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  const requestLog: string[] = [];
  const conversation = { ...BASE_CONVERSATION, id: 979, responsibleUserId: null };
  await login(page, 'admin', {
    modules: { imbox: true },
    imboxConversations: [conversation],
    imboxMessages: [
      message(7201, 'in', 'Вопрос', '2026-12-28T13:00:00+00:00', { conversationId: 979 }),
    ],
    requestLog,
  });
  await page.goto('/#/imbox?conversation=979&tab=conversation');
  await expect(qa(page, 'imbox-messages')).toBeVisible();
  const panel = page.locator('[data-qa="imbox-tabpanel-conversation"]');
  await expect(panel).toBeVisible();
  await expect(panel).not.toContainText('Категория');
  await expect(panel).not.toContainText('Приоритет');
  const select = panel.locator('[data-qa="imbox-responsible-select"]');
  await expect(select).toBeVisible();
  await select.click();
  await page.getByText('Борисов Борис', { exact: true }).last().click();
  await expect
    .poll(() =>
      requestLog.some(
        (entry) => entry.startsWith('PATCH /imbox/conversations/979/responsible'),
      ),
    )
    .toBe(true);
  await expect(select).toContainText('Борисов Борис');
});

const VIEWPORTS = [
  { width: 1440, height: 1000 },
  { width: 1280, height: 900 },
  { width: 1024, height: 900 },
  { width: 768, height: 900 },
  { width: 375, height: 900 },
];

for (const viewport of VIEWPORTS) {
  test(`Imbox feed fits viewport ${viewport.width}px without horizontal clipping`, async ({
    page,
  }, testInfo) => {
    await page.setViewportSize(viewport);
    await login(page, 'admin', {
      modules: { imbox: true },
      imboxConversations: [BASE_CONVERSATION],
      imboxMessages: [
        message(1, 'in', 'Оченьдлинноесловобезпробеловкотороедолжнопереноситься', '2026-12-28T14:04:00+00:00', {
          senderName: 'Сергей Александрович Длиннофамильный',
        }),
        message(2, 'out', 'Ответ сотрудника с длинным текстом '.repeat(8), '2026-12-28T14:05:00+00:00'),
        message(3, 'in', 'Короткое сообщение', '2026-12-28T14:06:00+00:00', {
          senderName: 'Сергей Александрович Длиннофамильный',
        }),
      ],
    });
    await page.goto('/#/imbox?conversation=973');
    await expect(qa(page, 'imbox-messages')).toBeVisible();
    await expect(page.locator('[data-qa="imbox-message-1"]')).toBeVisible();
    await expect(page.locator('[data-qa="imbox-message-2"]')).toBeVisible();
    await expect(page.locator('[data-qa="imbox-message-3"]')).toBeVisible();

    const geometry = await page.evaluate(() => {
      const scroll = document.querySelector<HTMLElement>('[data-qa="imbox-messages"]');
      const bubbles = Array.from(document.querySelectorAll<HTMLElement>('[data-qa^="imbox-bubble-"]')).map(
        (bubble) => {
          const rect = bubble.getBoundingClientRect();
          return {
            qa: bubble.getAttribute('data-qa'),
            left: rect.left,
            right: rect.right,
            scrollWidth: bubble.scrollWidth,
            clientWidth: bubble.clientWidth,
          };
        },
      );
      const scrollRect = scroll?.getBoundingClientRect();
      return {
        bubbles,
        scrollLeft: scrollRect?.left ?? null,
        scrollRight: scrollRect?.right ?? null,
        docScrollWidth: document.documentElement.scrollWidth,
        docClientWidth: document.documentElement.clientWidth,
      };
    });
    expect(geometry.docScrollWidth).toBeLessThanOrEqual(geometry.docClientWidth + 1);
    expect(geometry.bubbles.length).toBeGreaterThanOrEqual(3);
    for (const bubble of geometry.bubbles) {
      expect(bubble.scrollWidth).toBeLessThanOrEqual(bubble.clientWidth + 1);
      if (geometry.scrollLeft !== null && geometry.scrollRight !== null) {
        expect(bubble.left).toBeGreaterThanOrEqual(geometry.scrollLeft - 1);
        expect(bubble.right).toBeLessThanOrEqual(geometry.scrollRight + 1);
      }
    }
    await page.screenshot({
      path: testInfo.outputPath(`imbox-feed-${viewport.width}.png`),
      fullPage: true,
    });
  });
}
