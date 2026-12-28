<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wazzup;

use App\Module\Wazzup\Application\Service\WazzupPublicBaseUrlResolver;
use Codeception\Test\Unit;
use GuzzleHttp\Psr7\ServerRequest;

final class WazzupPublicBaseUrlResolverTest extends Unit
{
    private const KEYS = ['APP_PUBLIC_BASE_URL', 'APP_URL'];

    /** @var array<string, array{env: mixed, server: mixed}> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $key) {
            $this->saved[$key] = [
                'env' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
            ];
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
    }

    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
            if ($this->saved[$key]['env'] !== null) {
                $_ENV[$key] = $this->saved[$key]['env'];
            }
            if ($this->saved[$key]['server'] !== null) {
                $_SERVER[$key] = $this->saved[$key]['server'];
            }
        }
        parent::tearDown();
    }

    public function testResolvesFromEnvSourcesAndDoesNotExposeInternalHostInProd(): void
    {
        $request = new ServerRequest('GET', 'http://app/wazzup/settings');
        $resolver = new WazzupPublicBaseUrlResolver();

        $_ENV['APP_PUBLIC_BASE_URL'] = 'https://env.example.test/';
        $this->assertSame('https://env.example.test', $resolver->resolve($request, false));
        unset($_ENV['APP_PUBLIC_BASE_URL']);

        $_SERVER['APP_PUBLIC_BASE_URL'] = 'https://server.example.test';
        $this->assertSame('https://server.example.test', $resolver->resolve($request, false));
        unset($_SERVER['APP_PUBLIC_BASE_URL']);

        putenv('APP_PUBLIC_BASE_URL=https://putenv.example.test/');
        $this->assertSame('https://putenv.example.test', $resolver->resolve($request, false));
        putenv('APP_PUBLIC_BASE_URL');

        $this->assertNull($resolver->resolve($request, false));
        $this->assertSame('http://app', $resolver->resolve($request, true));
    }
}
