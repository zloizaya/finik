<?php

declare(strict_types=1);

use App\Module\Deal\Application\Listener\DealPaymentListener;
use App\Shared\Event\BusinessEvent;

return [
    // Авто-успех сделки по оплате счёта. Слушатель не пробрасывает
    // исключения: платёж уже зафиксирован и не должен откатываться.
    BusinessEvent::class => [
        DealPaymentListener::class,
    ],
];
