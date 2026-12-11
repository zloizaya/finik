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
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Unit\Crm;

use App\Module\Crm\Application\Service\CrmProviderRegistry;
use App\Module\Crm\Domain\Exception\CrmProviderNotFoundException;
use App\Module\Crm\Domain\Service\CrmProviderInterface;
use App\Module\Crm\Domain\ValueObject\CrmWebhookEvent;
use Codeception\Test\Unit;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;

use function array_map;

final class CrmProviderRegistryTest extends Unit
{
    public function testEmptyProviderListHasNoProviders(): void
    {
        $registry = new CrmProviderRegistry();

        $this->assertSame([], $registry->all());
        $this->assertFalse($registry->has('amocrm'));
        $this->assertFalse($registry->has('bitrix24'));
    }

    public function testEmptyProviderListThrowsForUnknownCode(): void
    {
        $registry = new CrmProviderRegistry();

        $this->expectException(CrmProviderNotFoundException::class);
        $this->expectExceptionMessage('CRM «amocrm» не поддерживается.');

        $registry->get('amocrm');
    }

    public function testProvidersAreReturnedByCode(): void
    {
        $alpha = $this->provider('alpha');
        $beta = $this->provider('beta');
        $registry = new CrmProviderRegistry([$beta, $alpha]);

        $this->assertSame($alpha, $registry->get('alpha'));
        $this->assertSame($beta, $registry->get('beta'));
        $this->assertTrue($registry->has('alpha'));
        $this->assertTrue($registry->has('beta'));
    }

    public function testProvidersAreReturnedInStableCodeOrder(): void
    {
        $registry = new CrmProviderRegistry([
            $this->provider('zeta'),
            $this->provider('alpha'),
        ]);

        $this->assertSame(
            ['alpha', 'zeta'],
            array_map(
                static fn (CrmProviderInterface $provider): string => $provider->getCode(),
                $registry->all(),
            ),
        );
    }

    public function testUnknownProviderBehaviorIsUnchanged(): void
    {
        $registry = new CrmProviderRegistry([$this->provider('amocrm')]);

        $this->assertFalse($registry->has('unknown'));

        $this->expectException(CrmProviderNotFoundException::class);
        $this->expectExceptionMessage('CRM «unknown» не поддерживается.');

        $registry->get('unknown');
    }

    private function provider(string $code): CrmProviderInterface
    {
        return new class ($code) implements CrmProviderInterface {
            public function __construct(private readonly string $code) {}

            public function getCode(): string
            {
                return $this->code;
            }

            public function getDisplayName(): string
            {
                return $this->code;
            }

            public function getSetupInstructions(): string
            {
                return '';
            }

            public function verifySignature(
                ServerRequestInterface $request,
                string $rawBody,
                string $secret,
            ): bool {
                return true;
            }

            public function normalizeWebhook(array $payload): CrmWebhookEvent
            {
                throw new LogicException('Not used in registry tests.');
            }
        };
    }
}
