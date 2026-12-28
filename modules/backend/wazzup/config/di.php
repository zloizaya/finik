<?php

declare(strict_types=1);

use App\Environment;
use App\Module\Wazzup\Application\Service\WazzupChannelService;
use App\Module\Wazzup\Application\Service\WazzupChannelServiceInterface;
use App\Module\Wazzup\Application\Service\WazzupClientInterface;
use App\Module\Wazzup\Application\Service\WazzupMessageService;
use App\Module\Wazzup\Application\Service\WazzupMessageServiceInterface;
use App\Module\Wazzup\Application\Service\WazzupSettingsService;
use App\Module\Wazzup\Application\Service\WazzupSettingsServiceInterface;
use App\Module\Wazzup\Application\Service\WazzupWebhookService;
use App\Module\Wazzup\Application\Service\WazzupWebhookServiceInterface;
use App\Module\Wazzup\Domain\Repository\WazzupChannelRepositoryInterface;
use App\Module\Wazzup\Domain\Repository\WazzupMessageMapRepositoryInterface;
use App\Module\Wazzup\Infrastructure\Client\WazzupApiClient;
use App\Module\Wazzup\Infrastructure\Repository\CycleWazzupChannelRepository;
use App\Module\Wazzup\Infrastructure\Repository\CycleWazzupMessageMapRepository;
use App\Shared\Infrastructure\Http\CurlHttpClient;
use App\Tests\Support\Helper\WazzupClientStub;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\RequestFactoryInterface;

return [
    WazzupChannelRepositoryInterface::class => CycleWazzupChannelRepository::class,
    WazzupMessageMapRepositoryInterface::class => CycleWazzupMessageMapRepository::class,
    WazzupSettingsServiceInterface::class => WazzupSettingsService::class,
    WazzupClientInterface::class => static function (ContainerInterface $container): WazzupClientInterface {
        if (Environment::isTest()) {
            /** @var WazzupClientInterface $stub */
            $stub = $container->get(WazzupClientStub::class);
            return $stub;
        }
        /** @var RequestFactoryInterface $factory */
        $factory = $container->get(RequestFactoryInterface::class);
        /** @var WazzupSettingsServiceInterface $settings */
        $settings = $container->get(WazzupSettingsServiceInterface::class);
        return new WazzupApiClient(new CurlHttpClient(timeout: 10), $factory, $settings);
    },
    WazzupChannelServiceInterface::class => WazzupChannelService::class,
    WazzupWebhookServiceInterface::class => WazzupWebhookService::class,
    WazzupMessageServiceInterface::class => WazzupMessageService::class,
];
