<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Domain\Service;

use App\Module\DocumentNumbering\Domain\Enum\DocumentNumberingResetPeriod;
use App\Module\DocumentNumbering\Domain\Exception\DocumentNumberingException;

final class DocumentNumberingTemplate
{
    public const PLACEHOLDERS = ['prefix', 'year', 'yy', 'month', 'number', 'separator'];
    public const SEPARATORS = ['-', '/', '_', ''];

    /** @return array{template:string,prefix:string,padding:int,startNumber:int,resetPeriod:string,separator:string} */
    public static function defaults(string $documentType): array
    {
        $prefix = match ($documentType) {
            'invoice' => 'INV',
            'act' => 'ACT',
            'upd' => 'UPD',
            'vat-invoice' => 'SF',
            'contract' => 'CONTRACT',
            'torg12' => 'TORG12',
            'ttn' => 'TTN',
            'dividend-decision' => 'DIV',
            'reconciliation-statement' => 'RECON',
            'hr-order-hire' => 'HR-HIRE',
            'hr-order-transfer' => 'HR-TRANSFER',
            'hr-order-promotion' => 'HR-PROMO',
            'hr-order-termination' => 'HR-TERM',
            'hr-order-vacation' => 'HR-VAC',
            'product-sku' => 'SKU',
            'stock-receipt' => 'ПР',
            default => 'DOC',
        };

        $template = $documentType === 'product-sku'
            ? '{prefix}{separator}{number}'
            : '{prefix}{separator}{year}{separator}{number}';

        return [
            'template' => $template,
            'prefix' => $prefix,
            'padding' => 4,
            'startNumber' => 1,
            'resetPeriod' => $documentType === 'product-sku'
                ? DocumentNumberingResetPeriod::NEVER->value
                : DocumentNumberingResetPeriod::YEARLY->value,
            'separator' => '-',
        ];
    }

    /** @return array{template:string,prefix:string,padding:int,startNumber:int,resetPeriod:string,separator:string} */
    public static function normalize(array $data): array
    {
        $template = trim((string) ($data['template'] ?? ''));
        $prefix = trim((string) ($data['prefix'] ?? ''));
        $padding = (int) ($data['padding'] ?? 4);
        $startNumber = (int) ($data['startNumber'] ?? 1);
        $resetPeriod = trim((string) ($data['resetPeriod'] ?? DocumentNumberingResetPeriod::YEARLY->value));
        $separator = (string) ($data['separator'] ?? '-');
        if ($separator === 'none') $separator = '';

        return [
            'template' => $template,
            'prefix' => $prefix,
            'padding' => $padding,
            'startNumber' => $startNumber,
            'resetPeriod' => $resetPeriod,
            'separator' => $separator,
        ];
    }

    /** @param array{template:string,prefix:string,padding:int,startNumber:int,resetPeriod:string,separator:string} $setting */
    public static function validate(array $setting): void
    {
        if ($setting['template'] === '') {
            throw DocumentNumberingException::invalid('Шаблон номера обязателен.');
        }
        if (mb_strlen($setting['template']) > 128) {
            throw DocumentNumberingException::invalid('Шаблон номера не должен превышать 128 символов.');
        }
        if (!str_contains($setting['template'], '{number}')) {
            throw DocumentNumberingException::invalid('Шаблон должен содержать {number}.');
        }
        preg_match_all('/\{([^}]*)\}/u', $setting['template'], $matches);
        foreach ($matches[1] as $token) {
            if (!in_array($token, self::PLACEHOLDERS, true)) {
                throw DocumentNumberingException::invalid('Неизвестный плейсхолдер: {' . $token . '}.');
            }
        }
        $stripped = preg_replace('/\{(?:prefix|year|yy|month|number|separator)\}/u', '', $setting['template']) ?? '';
        if (str_contains($stripped, '{') || str_contains($stripped, '}')) {
            throw DocumentNumberingException::invalid('Некорректные фигурные скобки в шаблоне.');
        }
        if (mb_strlen($setting['prefix']) > 32) {
            throw DocumentNumberingException::invalid('Префикс не должен превышать 32 символа.');
        }
        if (preg_match('/[{}]/u', $setting['prefix']) === 1) {
            throw DocumentNumberingException::invalid('Префикс не должен содержать фигурные скобки.');
        }
        if ($setting['padding'] < 1 || $setting['padding'] > 10) {
            throw DocumentNumberingException::invalid('Ширина номера должна быть от 1 до 10.');
        }
        if ($setting['startNumber'] < 1) {
            throw DocumentNumberingException::invalid('Начальный номер должен быть не меньше 1.');
        }
        if (DocumentNumberingResetPeriod::tryFrom($setting['resetPeriod']) === null) {
            throw DocumentNumberingException::invalid('Недопустимый период сброса.');
        }
        if (!in_array($setting['separator'], self::SEPARATORS, true)) {
            throw DocumentNumberingException::invalid('Недопустимый разделитель.');
        }
    }

    /** @param array{template:string,prefix:string,padding:int,startNumber:int,resetPeriod:string,separator:string} $setting */
    public static function render(array $setting, int $number, \DateTimeImmutable $date): string
    {
        $replacements = [
            '{prefix}' => $setting['prefix'],
            '{separator}' => $setting['separator'],
            '{year}' => $date->format('Y'),
            '{yy}' => $date->format('y'),
            '{month}' => $date->format('m'),
            '{number}' => str_pad((string) $number, $setting['padding'], '0', STR_PAD_LEFT),
        ];

        return strtr($setting['template'], $replacements);
    }
}
