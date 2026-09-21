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

/**
 * Random password generator for the user form. Uses the Web Crypto API
 * (no ambiguous characters: 0/O, 1/l/I).
 */
export function generatePassword(length = 12): string {
  const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
  const result = new Uint32Array(length);
  if (typeof crypto !== 'undefined') {
    crypto.getRandomValues(result);
  } else {
    for (let i = 0; i < length; i++) {
      result[i] = Math.floor(Math.random() * 0xffffffff);
    }
  }
  let password = '';
  for (let i = 0; i < length; i++) {
    password += chars[result[i] % chars.length];
  }
  return password;
}