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

namespace App\Tests\Unit\Shared\Event;

use App\Shared\Event\ModuleAwareListenerCollectionFactory;
use App\Shared\Module\ModuleStateInterface;
use App\Shared\Module\RequiresModule;
use Codeception\Test\Unit;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Yiisoft\EventDispatcher\Provider\ListenerCollection;
use Yiisoft\Injector\Injector;
use Yiisoft\Yii\Event\CallableFactory;

final class ModuleAwareListenerCollectionFactoryTest extends Unit
{
    public function testDisabledModuleListenerIsSkipped(): void
    {
        $gated = new GatedListener();
        $ungated = new UngatedListener();
        $factory = $this->factory($gated, $ungated, false);

        $this->dispatch($factory->create([
            FakeEvent::class => [GatedListener::class, UngatedListener::class],
        ]));

        $this->assertFalse($gated->called);
        $this->assertTrue($ungated->called);
    }

    public function testEnabledModuleListenerRuns(): void
    {
        $gated = new GatedListener();
        $ungated = new UngatedListener();
        $factory = $this->factory($gated, $ungated, true);

        $this->dispatch($factory->create([
            FakeEvent::class => [GatedListener::class, UngatedListener::class],
        ]));

        $this->assertTrue($gated->called);
        $this->assertTrue($ungated->called);
    }

    private function factory(
        GatedListener $gated,
        UngatedListener $ungated,
        bool $enabled,
    ): ModuleAwareListenerCollectionFactory {
        $container = new ListenerContainer($gated, $ungated);

        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->willReturn($enabled);

        return new ModuleAwareListenerCollectionFactory(
            new Injector($container),
            new CallableFactory($container),
            $moduleState,
        );
    }

    private function dispatch(ListenerCollection $collection): void
    {
        foreach ($collection->getForEvents(FakeEvent::class) as $listener) {
            $listener(new FakeEvent());
        }
    }
}

final class FakeEvent
{
}

#[RequiresModule('deal')]
final class GatedListener
{
    public bool $called = false;

    public function __invoke(FakeEvent $event): void
    {
        $this->called = true;
    }
}

final class UngatedListener
{
    public bool $called = false;

    public function __invoke(FakeEvent $event): void
    {
        $this->called = true;
    }
}

final class ListenerContainer implements ContainerInterface
{
    public function __construct(
        private readonly GatedListener $gated,
        private readonly UngatedListener $ungated,
    ) {
    }

    public function get(string $id): mixed
    {
        return match ($id) {
            GatedListener::class => $this->gated,
            UngatedListener::class => $this->ungated,
            default => throw new RuntimeException($id),
        };
    }

    public function has(string $id): bool
    {
        return $id === GatedListener::class || $id === UngatedListener::class;
    }
}
