<?php

declare(strict_types=1);

namespace App\Module\Pdf\Api;

use App\Api\Shared\ResponseFactory;
use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;

/**
 * Преобразует ошибку выбора шаблона в HTTP 422 с данными для модального окна.
 */
final readonly class PdfTemplateErrorResponder
{
    public function __construct(
        private ResponseFactory $responseFactory,
    ) {
    }

    public function respond(DocumentTemplateResolutionException $exception): ResponseInterface
    {
        return $this->responseFactory->fail(
            $exception->getMessage(),
            [
                'code' => $exception->errorCode(),
                'documentType' => $exception->documentType(),
                'availableTemplates' => array_map(
                    static fn (DocumentTemplate $template): array => [
                        'id' => $template->getId(),
                        'name' => $template->getName(),
                        'documentType' => $template->getDocumentType()->value,
                        'documentTypeLabel' => $template->getDocumentType()->label(),
                        'isActive' => $template->isActive(),
                    ],
                    $exception->availableTemplates(),
                ),
                'templatesUrl' => '#/settings?tab=templates',
            ],
            httpCode: Status::UNPROCESSABLE_ENTITY,
        );
    }
}
