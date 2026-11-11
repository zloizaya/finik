<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealImportResultPresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Service\DealImportServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Yiisoft\Http\Status;

use function is_array;
use function trim;

final readonly class DealImportController
{
    public function __construct(
        private DealImportServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ResponseFactory $responseFactory,
        private DealImportResultPresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Post(
        path: '/deals/import',
        summary: 'Импорт сделок из CSV',
        description: 'multipart/form-data: file + dryRun. До 1000 строк; неизвестные справочники — ошибка строки.',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Результат импорта {imported, skipped, errors}'),
            new OA\Response(response: 422, description: 'Нет файла или ошибка разбора'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $file = $request->getUploadedFiles()['file'] ?? null;
        if (!$file instanceof UploadedFileInterface) {
            return $this->responseFactory->fail(
                '"file" is required.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];
        $query = DealInput::normalize($request->getQueryParams());

        $dryRunValue = $data['dryRun'] ?? $query['dryRun'] ?? false;
        $dryRun = DealInput::bool($dryRunValue);

        try {
            $contents = (string) $file->getStream();
        } catch (RuntimeException $exception) {
            return $this->responseFactory->fail(
                'File upload failed: ' . $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        if (trim($contents) === '') {
            return $this->responseFactory->fail(
                'Uploaded CSV file is empty.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $result = $this->service->import(
                $contents,
                $dryRun,
                $this->currentUser->get(),
            );
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($result, $this->presenter);
    }
}
