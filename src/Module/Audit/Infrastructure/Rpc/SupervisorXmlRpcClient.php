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

use App\Module\Audit\Application\Service\SupervisorConfig;
use App\Module\Audit\Application\Service\SupervisorRpcClientInterface;
use App\Module\Audit\Domain\Exception\SupervisorLogException;
use RuntimeException;

use function curl_close;
use function curl_error;
use function curl_exec;
use function curl_init;
use function curl_setopt_array;
use function is_array;
use function is_string;
use function sprintf;

final readonly class SupervisorXmlRpcClient implements SupervisorRpcClientInterface
{
    public function __construct(private SupervisorConfig $config)
    {
    }

    public function call(string $method, array $params = []): mixed
    {
        $ch = curl_init($this->config->rpcUrl);
        if ($ch === false) {
            throw SupervisorLogException::unavailable('не удалось инициализировать curl');
        }

        $headers = ['Content-Type: text/xml; charset=utf-8'];
        if ($this->config->rpcUser !== null && $this->config->rpcUser !== '') {
            $auth = base64_encode($this->config->rpcUser . ':' . ($this->config->rpcPass ?? ''));
            $headers[] = 'Authorization: Basic ' . $auth;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => XmlRpcCodec::encodeRequest($method, $params),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if (!is_string($response)) {
            throw SupervisorLogException::unavailable($error !== '' ? $error : 'RPC-запрос не выполнен');
        }
        if ($status < 200 || $status >= 300) {
            throw SupervisorLogException::unavailable('HTTP ' . $status . ' от XML-RPC Supervisor');
        }

        try {
            $decoded = XmlRpcCodec::decodeResponse($response);
        } catch (RuntimeException $exception) {
            throw SupervisorLogException::unavailable($exception->getMessage());
        }

        if (is_array($decoded) && isset($decoded['faultCode'])) {
            throw SupervisorLogException::unavailable((string) ($decoded['faultString'] ?? 'fault'));
        }

        return $decoded;
    }
}
