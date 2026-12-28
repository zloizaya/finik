<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Wazzup\Application\Service\WazzupClientInterface;
use App\Module\Wazzup\Application\Service\WazzupSettingsServiceInterface;
use App\Module\Wazzup\Domain\Exception\WazzupException;
use App\Shared\Security\MissingSecretBoxKeyException;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

use function array_key_exists;
use function getenv;
use function is_array;
use function is_string;
use function rtrim;
use function trim;

final readonly class WazzupSettingsController
{
    public function __construct(
        private WazzupSettingsServiceInterface $settings,
        private WazzupClientInterface $client,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/wazzup/settings', summary: 'Настройки интеграции Wazzup', tags: ['Wazzup'], responses: [new OA\Response(response: 200, description: 'Настройки')])]
    public function show(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->success($this->present($request));
    }

    #[OA\Put(path: '/wazzup/settings', summary: 'Сохранить API-ключ Wazzup и зарегистрировать webhook', tags: ['Wazzup'], responses: [new OA\Response(response: 200, description: 'Настройки сохранены'), new OA\Response(response: 422, description: 'Некорректные данные')])]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        if (array_key_exists('apiKey', $data)) {
            $raw = $data['apiKey'];
            if ($raw !== null && !is_string($raw)) {
                return $this->responseFactory->fail('apiKey must be a string or null.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $apiKey = is_string($raw) ? trim($raw) : null;
            try {
                $this->settings->setApiKey($apiKey === '' ? null : $apiKey);
            } catch (MissingSecretBoxKeyException) {
                return $this->responseFactory->fail(
                    'Сохранение ключа недоступно: не настроен мастер-ключ шифрования (CREDENTIALS_MASTER_KEY).',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
        }

        if ($this->settings->hasApiKey()) {
            try {
                $secret = $this->settings->ensureWebhookSecret();
                $base = $this->baseUrl($request);
                if ($base === null) {
                    throw new WazzupException('Не настроен APP_PUBLIC_BASE_URL для регистрации webhook.');
                }
                $url = $base . '/wazzup/webhook/' . $secret;
                $this->client->setWebhooks($url);
                $this->settings->markWebhookRegistered($url, new DateTimeImmutable());
            } catch (MissingSecretBoxKeyException) {
                return $this->responseFactory->fail(
                    'Сохранение секрета недоступно: не настроен мастер-ключ шифрования (CREDENTIALS_MASTER_KEY).',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            } catch (WazzupException $exception) {
                $this->settings->setWebhookError($exception->getMessage());
            }
        }

        return $this->responseFactory->success($this->present($request));
    }

    /** @return array<string, mixed> */
    private function present(ServerRequestInterface $request): array
    {
        $webhookError = $this->settings->getWebhookError();
        $secret = null;
        try {
            $secret = $this->settings->ensureWebhookSecret();
        } catch (MissingSecretBoxKeyException) {
            $webhookError ??= 'Мастер-ключ шифрования не настроен (CREDENTIALS_MASTER_KEY).';
        }
        $path = $secret === null ? null : '/wazzup/webhook/' . $secret;
        $base = $this->baseUrl($request);
        $url = $base !== null && $path !== null ? $base . $path : null;

        return [
            'apiKeyConfigured' => $this->settings->hasApiKey(),
            'webhookRegistered' => $this->settings->isWebhookRegistered(),
            'webhookRegisteredAt' => $this->settings->getWebhookRegisteredAt()?->format(DATE_ATOM),
            'webhookUri' => $this->settings->getWebhookUri(),
            'webhookPath' => $path,
            'webhookUrl' => $url,
            'webhookError' => $webhookError,
            'lastSyncAt' => $this->settings->getLastSyncAt()?->format(DATE_ATOM),
        ];
    }

    private function baseUrl(ServerRequestInterface $request): ?string
    {
        foreach (['APP_PUBLIC_BASE_URL', 'APP_URL'] as $key) {
            $base = getenv($key);
            if (is_string($base) && trim($base) !== '') {
                return rtrim($base, '/');
            }
        }

        $uri = $request->getUri();
        if ($uri->getHost() !== '') {
            $scheme = $uri->getScheme() !== '' ? $uri->getScheme() : 'http';
            return rtrim($scheme . '://' . $uri->getAuthority(), '/');
        }

        return null;
    }
}
