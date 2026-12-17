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

use App\Environment;
use App\Module\Imbox\Application\Service\ImboxAmoOAuthService;
use App\Module\Imbox\Application\Service\ImboxAmoOAuthServiceInterface;
use App\Module\Imbox\Application\Service\ImboxService;
use App\Module\Imbox\Application\Service\ImboxServiceInterface;
use App\Module\Imbox\Application\Service\ImboxSyncService;
use App\Module\Imbox\Application\Service\ImboxSyncServiceInterface;
use App\Module\Imbox\Application\Service\ImboxTalkSourceInterface;
use App\Module\Imbox\Domain\Repository\ImboxAmoOAuthTokenRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxAttachmentRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxConversationRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxMessageRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxParticipantRepositoryInterface;
use App\Module\Imbox\Domain\Service\ImboxAmoReadApiFactoryInterface;
use App\Module\Imbox\Domain\Service\ImboxAttachmentDownloaderInterface;
use App\Module\Imbox\Domain\Service\ImboxAttachmentStorageInterface;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthConfig;
use App\Module\Imbox\Infrastructure\Amo\AmoImboxAttachmentDownloader;
use App\Module\Imbox\Infrastructure\Amo\AmoImboxTalkSource;
use App\Module\Imbox\Infrastructure\Amo\ImboxAmoReadApiFactory;
use App\Module\Imbox\Infrastructure\Repository\CycleImboxAmoOAuthTokenRepository;
use App\Module\Imbox\Infrastructure\Repository\CycleImboxAttachmentRepository;
use App\Module\Imbox\Infrastructure\Repository\CycleImboxConversationRepository;
use App\Module\Imbox\Infrastructure\Repository\CycleImboxMessageRepository;
use App\Module\Imbox\Infrastructure\Repository\CycleImboxParticipantRepository;
use App\Module\Imbox\Infrastructure\Storage\LocalImboxAttachmentStorage;
use App\Tests\Support\Helper\ImboxTalkSourceStub;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

return [
    // Модуль Imbox: беседы и история сообщений.
    ImboxAmoOAuthTokenRepositoryInterface::class => CycleImboxAmoOAuthTokenRepository::class,
    ImboxAttachmentRepositoryInterface::class => CycleImboxAttachmentRepository::class,
    ImboxConversationRepositoryInterface::class => CycleImboxConversationRepository::class,
    ImboxMessageRepositoryInterface::class => CycleImboxMessageRepository::class,
    ImboxParticipantRepositoryInterface::class => CycleImboxParticipantRepository::class,
    ImboxAttachmentStorageInterface::class => static function (): ImboxAttachmentStorageInterface {
        $path = getenv('IMBOX_ATTACHMENT_STORAGE_PATH');
        $default = '/data/attachments/imbox';

        return new LocalImboxAttachmentStorage(
            is_string($path) && trim($path) !== '' ? $path : $default,
        );
    },
    ImboxAttachmentDownloaderInterface::class => static function (ContainerInterface $container): ImboxAttachmentDownloaderInterface {
        $rawLimit = getenv('IMBOX_ATTACHMENT_MAX_SIZE');
        $maxBytes = is_string($rawLimit) && ctype_digit($rawLimit) && (int) $rawLimit > 0
            ? (int) $rawLimit
            : AmoImboxAttachmentDownloader::DEFAULT_MAX_BYTES;

        /** @var ClientInterface $client */
        $client = $container->get(ClientInterface::class);
        /** @var RequestFactoryInterface $requestFactory */
        $requestFactory = $container->get(RequestFactoryInterface::class);
        /** @var ImboxAmoOAuthServiceInterface $oauth */
        $oauth = $container->get(ImboxAmoOAuthServiceInterface::class);

        return new AmoImboxAttachmentDownloader($client, $requestFactory, $oauth, $maxBytes);
    },
    // OAuth amoCRM для Imbox: client_id/client_secret читаются из настроек
    // подключения CRM, redirect URI — из текущего запроса. Env не нужен.
    AmoOAuthConfig::class => static fn(): AmoOAuthConfig => new AmoOAuthConfig(),
    ImboxAmoOAuthServiceInterface::class => ImboxAmoOAuthService::class,
    ImboxAmoReadApiFactoryInterface::class => ImboxAmoReadApiFactory::class,
    ImboxTalkSourceInterface::class => static function (ContainerInterface $container): ImboxTalkSourceInterface {
        if (Environment::isTest()) {
            /** @var ImboxTalkSourceInterface $stub */
            $stub = $container->get(ImboxTalkSourceStub::class);

            return $stub;
        }

        /** @var ImboxTalkSourceInterface $source */
        $source = $container->get(AmoImboxTalkSource::class);

        return $source;
    },
    ImboxServiceInterface::class => ImboxService::class,
    ImboxSyncServiceInterface::class => ImboxSyncService::class,
];
