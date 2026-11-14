<?php

declare(strict_types=1);

namespace App\Module\Pdf\Api;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Читает необязательный `templateId` из query string PDF-эндпоинтов.
 *
 * Некорректное значение превращается в `0`: резолвер не найдёт такой шаблон и
 * вернёт структурированную ошибку 422 вместо молчаливого выбора другого шаблона.
 */
final class PdfTemplateRequest
{
    public static function templateId(ServerRequestInterface $request): ?int
    {
        $raw = $request->getQueryParams()['templateId'] ?? null;

        if ($raw === null || $raw === '') {
            return null;
        }

        if (!is_scalar($raw)) {
            return 0;
        }

        $value = filter_var($raw, FILTER_VALIDATE_INT);
        if (!is_int($value) || $value < 1) {
            return 0;
        }

        return $value;
    }
}
