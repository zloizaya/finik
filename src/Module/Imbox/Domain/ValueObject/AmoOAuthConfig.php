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

namespace App\Module\Imbox\Domain\ValueObject;

use function http_build_query;
use function implode;
use function in_array;
use function trim;

use const PHP_QUERY_RFC3986;

/**
 * Настройки OAuth-приложения amoCRM для Imbox.
 *
 * Секрет приложения здесь только хранится в памяти и никогда не попадает
 * в API-ответы или логи. Для OAuth нужен отдельный набор scope: миграция
 * продолжает работать по долгоживущему токену.
 */
final readonly class AmoOAuthConfig
{
    public const AUTHORIZE_URL = 'https://www.amocrm.ru/oauth';

    public const CHAT_HISTORY_SCOPE = 'external_chat_history';

    /** @var list<string> */
    public array $scopes;

    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public string $clientId,
        public string $clientSecret,
        public string $redirectUri,
        array $scopes,
        public string $frontendRedirectUrl = '/#/imbox',
    ) {
        $normalized = [];
        foreach ($scopes as $scope) {
            $scope = trim($scope);
            if ($scope !== '' && !in_array($scope, $normalized, true)) {
                $normalized[] = $scope;
            }
        }
        if (!in_array(self::CHAT_HISTORY_SCOPE, $normalized, true)) {
            $normalized[] = self::CHAT_HISTORY_SCOPE;
        }

        $this->scopes = $normalized;
    }

    public function isConfigured(): bool
    {
        return trim($this->clientId) !== ''
            && trim($this->clientSecret) !== ''
            && trim($this->redirectUri) !== '';
    }

    /**
     * @return list<string>
     */
    public function missingConfiguration(): array
    {
        $missing = [];
        if (trim($this->clientId) === '') {
            $missing[] = 'AMOCRM_OAUTH_CLIENT_ID';
        }
        if (trim($this->clientSecret) === '') {
            $missing[] = 'AMOCRM_OAUTH_CLIENT_SECRET';
        }
        if (trim($this->redirectUri) === '') {
            $missing[] = 'AMOCRM_OAUTH_REDIRECT_URI';
        }

        return $missing;
    }

    public function hasChatHistoryScope(): bool
    {
        return in_array(self::CHAT_HISTORY_SCOPE, $this->scopes, true);
    }

    public function authorizeUrl(string $state): string
    {
        return self::AUTHORIZE_URL . '?' . http_build_query([
            'client_id' => $this->clientId,
            'scope' => implode(' ', $this->scopes),
            'redirect_uri' => $this->redirectUri,
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
