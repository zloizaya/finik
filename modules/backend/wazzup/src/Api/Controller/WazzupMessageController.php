<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Wazzup\Application\Service\WazzupMessageServiceInterface;
use App\Module\Wazzup\Domain\Exception\WazzupApiException;
use App\Module\Wazzup\Domain\Exception\WazzupException;
use App\Module\Wazzup\Domain\Exception\WazzupNotConfiguredException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

use function is_array;
use function is_numeric;
use function is_string;
use function mb_strlen;
use function trim;

final readonly class WazzupMessageController
{
    public function __construct(
        private WazzupMessageServiceInterface $messages,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(path: '/wazzup/message', summary: 'Отправить сообщение Wazzup', tags: ['Wazzup'], responses: [new OA\Response(response: 201, description: 'Сообщение отправлено'), new OA\Response(response: 422, description: 'Ошибка валидации или API')])]
    public function send(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        $conversationId = $data['conversationId'] ?? null;
        if (!is_numeric($conversationId) || (int) $conversationId <= 0) {
            return $this->responseFactory->fail('conversationId must be a positive integer.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $text = $data['text'] ?? null;
        if (!is_string($text) || trim($text) === '') {
            return $this->responseFactory->fail('text must be a non-empty string.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $text = trim($text);
        if (mb_strlen($text) > 4000) {
            return $this->responseFactory->fail('text must be up to 4000 characters.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $crmMessageId = $data['crmMessageId'] ?? null;
        if ($crmMessageId !== null && (!is_string($crmMessageId) || mb_strlen(trim($crmMessageId)) > 128)) {
            return $this->responseFactory->fail('crmMessageId must be a string up to 128 characters.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $this->messages->send((int) $conversationId, $text, is_string($crmMessageId) ? $crmMessageId : null);
        } catch (WazzupNotConfiguredException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (WazzupApiException $exception) {
            $code = $exception->getErrorCode() === 'repeatedCrmMessageId' ? Status::CONFLICT : Status::UNPROCESSABLE_ENTITY;
            return $this->responseFactory->fail($exception->getMessage(), httpCode: $code);
        } catch (WazzupException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $response = $this->responseFactory->success($result);
        return ($result['idempotent'] ?? false) === true ? $response : $response->withStatus(Status::CREATED);
    }
}
