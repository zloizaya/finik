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

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final class AuditSupervisorCest
{
    /** @var resource|null */
    private mixed $stubProcess;

    /** @var resource|null */
    private mixed $stubPipes;

    public function _before(ApiTester $I): void
    {
        $script = sys_get_temp_dir() . '/finik-supervisor-rpc-stub-' . getmypid() . '.php';
        file_put_contents($script, $this->stubScript());
        $process = proc_open(
            ['php', '-S', '127.0.0.1:9001', $script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        if (!is_resource($process)) {
            $I->fail('Не удалось запустить XML-RPC stub.');
        }
        $this->stubProcess = $process;
        $this->stubPipes = $pipes;

        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', 9001, $errno, $errstr, 0.2);
            if (is_resource($socket)) {
                fclose($socket);

                return;
            }
            usleep(100_000);
        }
        $I->fail('XML-RPC stub не открыл порт 9001.');
    }

    public function _after(ApiTester $I): void
    {
        if (is_resource($this->stubPipes)) {
            fclose($this->stubPipes);
        }
        if (is_resource($this->stubProcess)) {
            proc_terminate($this->stubProcess);
            proc_close($this->stubProcess);
        }
    }

    public function supervisorRoutesRequireAdmin(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/audit/supervisor/processes');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/audit/supervisor/log?tail=10');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/audit/supervisor/processes');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function processesAndLogsAreReadThroughRpc(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        $I->sendGET('/audit/supervisor/processes');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    ['name' => 'finik-crm-queue', 'state' => 'RUNNING', 'pid' => 1234],
                ],
            ],
        ]);

        $I->sendGET('/audit/supervisor/log?tail=2');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['truncated' => true, 'source' => 'rpc']]);
        $I->seeResponseContainsJson(['data' => ['content' => "line-2\nline-3"]]);

        $I->sendGET('/audit/supervisor/process/finik-crm-queue/log?stream=stdout&tail=2');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['content' => "out-2\nout-3", 'source' => 'rpc']]);

        $I->sendGET('/audit/supervisor/process/finik-crm-queue/log?stream=stderr&offset=0&length=5');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['content' => 'err-0', 'source' => 'rpc']]);
    }

    public function rejectsInvalidStreamAndTail(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        $I->sendGET('/audit/supervisor/process/finik-crm-queue/log?stream=both');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/audit/supervisor/log?tail=2001');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/audit/supervisor/process/unknown/log?stream=stdout');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabDataFromResponseByJsonPath('$.data.token')[0];
        $I->amBearerAuthenticated((string) $token);
    }

    private function stubScript(): string
    {
        return <<<'PHP'
<?php
$body = file_get_contents('php://input');
preg_match('#<methodName>([^<]+)</methodName>#', $body, $m);
$method = $m[1] ?? '';
$log = "line-1\nline-2\nline-3\n";
$out = "out-1\nout-2\nout-3\n";
$err = "err-0\n";

$value = static function (mixed $v) use (&$value): string {
    if (is_string($v)) {
        return '<value><base64>' . base64_encode($v) . '</base64></value>';
    }
    if (is_int($v)) {
        return '<value><int>' . $v . '</int></value>';
    }
    if (is_bool($v)) {
        return '<value><boolean>' . ($v ? '1' : '0') . '</boolean></value>';
    }
    if (is_array($v) && array_is_list($v)) {
        return '<value><array><data>' . implode('', array_map($value, $v)) . '</data></array></value>';
    }
    if (is_array($v)) {
        $parts = '';
        foreach ($v as $k => $item) {
            $parts .= '<member><name>' . htmlspecialchars((string) $k, ENT_XML1) . '</name>' . $value($item) . '</member>';
        }
        return '<value><struct>' . $parts . '</struct></value>';
    }
    return '<value><string>' . htmlspecialchars((string) $v, ENT_XML1) . '</string></value>';
};

if ($method === 'supervisor.getAllProcessInfo') {
    $result = [[
        'name' => 'finik-crm-queue', 'statename' => 'RUNNING', 'state' => 20,
        'pid' => 1234, 'start' => time() - 60,
        'stdout_logfile' => '/tmp/nonexistent-stdout.log',
        'stderr_logfile' => '/tmp/nonexistent-stderr.log',
    ]];
} elseif ($method === 'supervisor.tailProcessStdoutLog') {
    $result = ['', strlen($out), false];
} elseif ($method === 'supervisor.readProcessStdoutLog') {
    preg_match_all('#<value>(?:<int>)?(-?\d+)#', $body, $nums);
    $offset = (int) ($nums[1][0] ?? 0);
    $length = (int) ($nums[1][1] ?? 0);
    $result = $offset < 0 ? substr($out, $offset) : ($length === 0 ? substr($out, $offset) : substr($out, $offset, $length));
} elseif ($method === 'supervisor.readProcessStderrLog') {
    preg_match_all('#<value>(?:<int>)?(-?\d+)#', $body, $nums);
    $offset = (int) ($nums[1][0] ?? 0);
    $length = (int) ($nums[1][1] ?? 0);
    $result = $offset < 0 ? substr($err, $offset) : ($length === 0 ? substr($err, $offset) : substr($err, $offset, $length));
} elseif ($method === 'supervisor.readLog') {
    preg_match_all('#<value>(?:<int>)?(-?\d+)#', $body, $nums);
    $offset = (int) ($nums[1][0] ?? 0);
    $length = (int) ($nums[1][1] ?? 0);
    $result = $offset < 0 ? substr($log, $offset) : ($length === 0 ? substr($log, $offset) : substr($log, $offset, $length));
} else {
    $result = null;
}

if ($method === 'supervisor.tailProcessStdoutLog') {
    echo '<?xml version="1.0"?><methodResponse><params><param>' . $value($result) . '</param></params></methodResponse>';
    exit;
}
echo '<?xml version="1.0"?><methodResponse><params><param>' . $value($result) . '</param></params></methodResponse>';
PHP;
    }
}
