/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface HighlightPart {
  text: string;
  match: boolean;
}

/** Разбивает поисковую строку на уникальные токены (без учёта регистра). */
export function tokenizeSearchQuery(query: string): string[] {
  const seen = new Set<string>();
  const tokens: string[] = [];
  for (const raw of query.trim().split(/\s+/)) {
    const token = raw.trim();
    if (token === '') continue;
    const key = token.toLocaleLowerCase('ru');
    if (seen.has(key)) continue;
    seen.add(key);
    tokens.push(token);
  }
  return tokens;
}

function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/** Безопасно режет текст на части для подсветки <mark> без HTML-инъекций. */
export function splitBySearchTokens(text: string, query: string): HighlightPart[] {
  const tokens = tokenizeSearchQuery(query);
  if (tokens.length === 0 || text === '') {
    return [{ text, match: false }];
  }

  const pattern = tokens
    .slice()
    .sort((a, b) => b.length - a.length)
    .map(escapeRegExp)
    .join('|');
  const regex = new RegExp(pattern, 'gi');
  const parts: HighlightPart[] = [];
  let lastIndex = 0;
  let match: RegExpExecArray | null;

  while ((match = regex.exec(text)) !== null) {
    if (match[0].length === 0) {
      regex.lastIndex += 1;
      continue;
    }
    if (match.index > lastIndex) {
      parts.push({ text: text.slice(lastIndex, match.index), match: false });
    }
    parts.push({ text: match[0], match: true });
    lastIndex = match.index + match[0].length;
  }

  if (lastIndex < text.length) {
    parts.push({ text: text.slice(lastIndex), match: false });
  }

  return parts.length > 0 ? parts : [{ text, match: false }];
}

/** Проверяет, что все токены запроса встречаются в одном из переданных полей. */
export function matchesSearchTokens(
  values: Array<string | null | undefined>,
  query: string,
): boolean {
  const tokens = tokenizeSearchQuery(query);
  if (tokens.length === 0) return true;
  const haystack = values
    .filter((value): value is string => typeof value === 'string' && value !== '')
    .join(' ')
    .toLocaleLowerCase('ru');
  return tokens.every((token) => haystack.includes(token.toLocaleLowerCase('ru')));
}
