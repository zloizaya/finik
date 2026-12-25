<?php

declare(strict_types=1);

use App\Module\Employee\Application\Listener\EmployeeHistoryListener;
use App\Shared\Event\BusinessEvent;

return [
    BusinessEvent::class => [
        EmployeeHistoryListener::class,
    ],
];
