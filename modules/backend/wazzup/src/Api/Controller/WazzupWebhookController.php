<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Wazzup\Application\Service\WazzupSettingsServiceInterface;
use App\Module\Wazzup\Application\Service\WazzupWebhookServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function hash_equals;
use function is_array;
use function preg_match;
use function trim;

final readonly class WazzupWebhookController
{
    public function __construct(
        private WazzupSettingsServiceInterface $settings,
        private WazzupWebhookServiceInterface $webhooks,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(path: '/wazzup/webhook/{secret}', summary: 'Webhook Wazzup', tags: ['Wazzup'], responses: [new OA\Response(response: 200, description: 'Событие принято'), new OA\Response(response: 401, description: 'Неверный секрет или Authorization')])]
    public function handle(ServerRequestInterface $request, #[RouteArgument] string $secret): ResponseInterface
    {
        $expected = $this->settings->getWebhookSecret();
        if ($expected === null || !hash_equals($expected, $secret)) {
            return $this->responseFactory->fail('Invalid webhook secret.', httpCode: Status::UNAUTHORIZED);
        }
        $auth = trim($request->getHeaderLine('Authorization'));
        $token = null;
        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $matches) === 1) {
            $token = trim($matches[1]);
        }
        $validTokens = [];
        foreach ([$expected, $this->settings->getApiKey()] as $candidate) {
            if ($candidate !== null && $candidate !== '') {
                $validTokens[] = $candidate;
            }
        }
        $authorized = false;
        foreach ($validTokens as $candidate) {
            if ($token !== null && hash_equals($candidate, $token)) {
                $authorized = true;
                break;
            }
        }
        if (!$authorized) {
            return $this->responseFactory->fail('Invalid Authorization header.', httpCode: Status::UNAUTHORIZED);
        }

        $body = $request->getParsedBody();
        $payload = is_array($body) ? $body : [];
        $result = $this->webhooks->handle($payload);

        return $this->responseFactory->success(['ok' => true] + $result);
    }
}
