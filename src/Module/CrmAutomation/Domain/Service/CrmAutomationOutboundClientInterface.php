<?php

declare(strict_types=1);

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

namespace App\Module\CrmAutomation\Domain\Service;

/**
 * Безопасный исходящий HTTP-клиент автоматизации.
 *
 * Контракт намеренно не возвращает заголовки ответа целиком: журнал
 * сохраняет статус и усечённое тело, а секреты запроса маскируются.
 */
interface CrmAutomationOutboundClientInterface
{
    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, headers: array<string, list<string>>, durationMs: int}
     */
    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
    ): array;

    /**
     * Скачать файл по HTTPS с теми же ограничениями.
     *
     * @return array{contents: string, mimeType: string, fileName: string}
     */
    public function download(string $url): array;
}
