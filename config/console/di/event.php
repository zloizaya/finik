<?php

declare(strict_types=1);

use App\Shared\Event\ModuleAwareListenerCollectionFactory;
use Yiisoft\EventDispatcher\Provider\ListenerCollection;

/** @var \Yiisoft\Config\Config $config */
/** @var array $params */

return [
    ListenerCollection::class => static fn (
        ModuleAwareListenerCollectionFactory $factory,
    ) => $factory->create($config->get($params['yiisoft/yii-event']['eventsConfigGroup'])),
];
