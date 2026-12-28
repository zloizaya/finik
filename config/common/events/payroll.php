<?php

declare(strict_types=1);

use App\Module\Payroll\Application\Listener\PayrollDefaultNdflPayerListener;
use App\Shared\Event\BusinessEvent;

return [
    BusinessEvent::class => [
        PayrollDefaultNdflPayerListener::class,
    ],
];
