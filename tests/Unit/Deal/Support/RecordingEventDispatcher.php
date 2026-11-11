<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Shared\Event\BusinessEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use function array_filter;
use function array_values;


final class RecordingEventDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = [];
        foreach ($this->events as $event) {
            if ($event instanceof BusinessEvent) {
                $names[] = $event->getName();
            }
        }

        return $names;
    }

    /**
     * @return list<BusinessEvent>
     */
    public function businessEvents(): array
    {
        return array_values(array_filter(
            $this->events,
            static fn (object $event): bool => $event instanceof BusinessEvent,
        ));
    }
}
