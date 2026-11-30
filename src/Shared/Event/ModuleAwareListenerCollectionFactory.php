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

namespace App\Shared\Event;

use App\Shared\Module\ModuleStateInterface;
use App\Shared\Module\RequiresModule;
use ReflectionClass;
use Yiisoft\EventDispatcher\Provider\ListenerCollection;
use Yiisoft\Injector\Injector;
use Yiisoft\Yii\Event\CallableFactory;
use Yiisoft\Yii\Event\InvalidEventConfigurationFormatException;

use function class_exists;
use function count;
use function get_debug_type;
use function is_array;
use function is_iterable;
use function is_object;
use function is_string;

/**
 * Собирает слушателей событий и оборачивает модульные слушатели проверкой
 * состояния модуля на момент события.
 *
 * Проверка выполняется при dispatch, а не при сборке контейнера: модуль может
 * быть выключен между запросами, а FrankenPHP worker сохраняет DI.
 */
final readonly class ModuleAwareListenerCollectionFactory
{
    public function __construct(
        private Injector $injector,
        private CallableFactory $callableFactory,
        private ModuleStateInterface $modules,
    ) {
    }

    /**
     * @param array<array-key, mixed> $eventListeners
     * @psalm-suppress InternalMethod — CallableFactory::create is internal to yii-event.
     */
    public function create(array $eventListeners): ListenerCollection
    {
        $listenerCollection = new ListenerCollection();

        foreach ($eventListeners as $eventName => $listeners) {
            if (!is_string($eventName)) {
                throw new InvalidEventConfigurationFormatException(
                    'Incorrect event listener format. Format with event name must be used.',
                );
            }

            if (!is_iterable($listeners)) {
                $type = get_debug_type($listeners);
                throw new InvalidEventConfigurationFormatException(
                    "Event listeners for $eventName must be an iterable, $type given.",
                );
            }

            foreach ($listeners as $callable) {
                $moduleKey = $this->moduleKey($callable);
                $listener = fn (object $event): mixed => $moduleKey !== null
                    && !$this->modules->isEnabled($moduleKey)
                        ? null
                        : $this->injector->invoke($this->callableFactory->create($callable), [$event]);

                $listenerCollection = $listenerCollection->add($listener, $eventName);
            }
        }

        return $listenerCollection;
    }

    private function moduleKey(mixed $definition): ?string
    {
        $className = null;

        if (is_string($definition)) {
            if (class_exists($definition)) {
                $className = $definition;
            }
        } elseif (is_array($definition) && count($definition) === 2) {
            $target = $definition[0] ?? null;
            if (is_string($target) && class_exists($target)) {
                $className = $target;
            } elseif (is_object($target)) {
                $className = $target::class;
            }
        } elseif (is_object($definition)) {
            $className = $definition::class;
        }

        if ($className === null || !class_exists($className)) {
            return null;
        }

        $reflection = new ReflectionClass($className);
        $attributes = $reflection->getAttributes(RequiresModule::class);
        if ($attributes === []) {
            return null;
        }

        return $attributes[0]->newInstance()->moduleKey;
    }
}
