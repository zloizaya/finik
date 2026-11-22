/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { z } from 'zod';

// Zod v4 по умолчанию проверяет доступность eval через new Function("").
// В браузере это вызывает securitypolicyviolation, даже если исключение
// перехвачено. Jitless-режим отключает только JIT-проверку схем и не влияет
// на корректность валидации.
z.config({ jitless: true });
