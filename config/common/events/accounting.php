<?php

declare(strict_types=1);

use App\Module\Accounting\Application\Listener\DealAccountingListener;
use App\Module\Accounting\Application\Listener\InvoiceAccountingListener;
use App\Shared\Event\BusinessEvent;

return [
    // Автоматические проводки двойной записи. Слушатели сами решают, относится
    // ли событие к ним, и не бросают исключения наружу: оплата уже зафиксирована.
    BusinessEvent::class => [
        InvoiceAccountingListener::class,
        DealAccountingListener::class,
    ],
];
