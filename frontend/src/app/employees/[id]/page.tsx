/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { redirect } from 'next/navigation';

/**
 * Тонкий серверный редирект для внешних ссылок `/employees/{id}`:
 * приложение — hash-SPA, карточка живёт по адресу `/#/employees/{id}`.
 */
export default async function EmployeeDeepLinkPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;

  redirect(`/#/employees/${encodeURIComponent(id)}`);
}
