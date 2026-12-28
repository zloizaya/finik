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
 */

namespace App\Module\Audit\Infrastructure\Rpc;

use RuntimeException;
use SimpleXMLElement;

use function array_is_list;
use function base64_decode;
use function htmlspecialchars;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function simplexml_load_string;
use function sprintf;

final class XmlRpcCodec
{
    /**
     * @param list<mixed> $params
     */
    public static function encodeRequest(string $method, array $params = []): string
    {
        $xml = '<?xml version="1.0"?><methodCall><methodName>'
            . self::escape($method)
            . '</methodName><params>';

        foreach ($params as $param) {
            $xml .= '<param>' . self::encodeValue($param) . '</param>';
        }

        return $xml . '</params></methodCall>';
    }

    public static function decodeResponse(string $body): mixed
    {
        $xml = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException('Некорректный XML-ответ Supervisor.');
        }

        if (isset($xml->fault)) {
            $fault = self::decodeValue($xml->fault->value);
            $message = is_array($fault) ? ($fault['faultString'] ?? 'Fault') : 'Fault';
            throw new RuntimeException((string) $message);
        }

        if (!isset($xml->params->param->value)) {
            throw new RuntimeException('В XML-ответе Supervisor отсутствует result.');
        }

        return self::decodeValue($xml->params->param->value);
    }

    private static function encodeValue(mixed $value): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                $xml = '<value><array><data>';
                foreach ($value as $item) {
                    $xml .= self::encodeValue($item);
                }

                return $xml . '</data></array></value>';
            }

            $xml = '<value><struct>';
            foreach ($value as $key => $item) {
                $xml .= '<member><name>' . self::escape((string) $key) . '</name>'
                    . self::encodeValue($item) . '</member>';
            }

            return $xml . '</struct></value>';
        }

        if (is_bool($value)) {
            return '<value><boolean>' . ($value ? '1' : '0') . '</boolean></value>';
        }
        if (is_int($value)) {
            return '<value><int>' . $value . '</int></value>';
        }

        return '<value><string>' . self::escape((string) $value) . '</string></value>';
    }

    private static function decodeValue(SimpleXMLElement $value): mixed
    {
        if (isset($value->array)) {
            $result = [];
            foreach ($value->array->data->value as $item) {
                $result[] = self::decodeValue($item);
            }

            return $result;
        }

        if (isset($value->struct)) {
            $result = [];
            foreach ($value->struct->member as $member) {
                $name = (string) ($member->name ?? '');
                $result[$name] = self::decodeValue($member->value);
            }

            return $result;
        }

        $scalar = $value->children();
        if ($scalar->count() === 0) {
            return (string) $value;
        }

        $node = $scalar[0];
        $name = $node->getName();
        $text = (string) $node;

        return match ($name) {
            'boolean' => $text === '1' || $text === 'true',
            'int', 'i4', 'i8' => (int) $text,
            'double' => (float) $text,
            'base64' => base64_decode($text, true) ?: '',
            'nil' => null,
            default => $text,
        };
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
