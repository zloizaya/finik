<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\Salebot;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Salebot\Application\Listener\SalebotOutgoingListener;
use App\Module\Salebot\Domain\Entity\SalebotClient;
use App\Module\Salebot\Domain\Entity\SalebotMessage;
use App\Module\Salebot\Domain\Repository\SalebotClientRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotMessageRepositoryInterface;
use App\Module\Salebot\Domain\Service\SalebotClientInterface;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\DealEvent;
use Codeception\Test\Unit;
use Psr\Log\LoggerInterface;

final class SalebotOutgoingListenerTest extends Unit
{
    public function testStageChangeFromSalebotDoesNotEchoBack(): void
    {
        $api = $this->createMock(SalebotClientInterface::class);
        $api->expects($this->never())->method('sendMessage');

        $listener = $this->listener($api);
        $listener(new BusinessEvent(DealEvent::STAGE_CHANGED, [
            'dealId' => 5,
            'stageId' => 4,
            'reason' => 'salebot',
        ]));
    }

    public function testManualStageChangeSendsMessageAndStoresIt(): void
    {
        $api = $this->createMock(SalebotClientInterface::class);
        $api->expects($this->once())
            ->method('sendMessage')
            ->with('777', 'Сделка «Test» перешла на этап «Переговоры».')
            ->willReturn(['id' => 100]);

        $messages = $this->createMock(SalebotMessageRepositoryInterface::class);
        $messages->method('existsByDedupeKey')->willReturn(false);
        $messages->expects($this->once())->method('save')->with($this->isInstanceOf(SalebotMessage::class));

        $client = $this->createMock(SalebotClient::class);
        $client->method('getId')->willReturn(1);
        $client->method('getExternalClientId')->willReturn('777');
        $client->expects($this->once())->method('markMessageAt');

        $clientRepository = $this->createMock(SalebotClientRepositoryInterface::class);
        $clientRepository->method('findFirstByCounterpartyOrContact')->willReturn($client);
        $clientRepository->expects($this->once())->method('save')->with($client);

        $listener = $this->listener($api, $messages, $clientRepository);
        $listener(new BusinessEvent(DealEvent::STAGE_CHANGED, [
            'dealId' => 5,
            'stageId' => 4,
            'reason' => 'manual',
        ]));

        $this->addToAssertionCount(1);
    }

    private function listener(
        SalebotClientInterface $api,
        ?SalebotMessageRepositoryInterface $messages = null,
        ?SalebotClientRepositoryInterface $clients = null,
    ): SalebotOutgoingListener {
        $settings = $this->createMock(SalebotSettingsServiceInterface::class);
        $settings->method('isEnabled')->willReturn(true);
        $settings->method('hasApiKey')->willReturn(true);
        $settings->method('isDealCreatedNotificationEnabled')->willReturn(false);
        $settings->method('isDealStageNotificationEnabled')->willReturn(true);
        $settings->method('isTaskCreatedNotificationEnabled')->willReturn(false);
        $settings->method('getDealStageTemplate')->willReturn('Сделка «{title}» перешла на этап «{stage}».');

        $deal = $this->createMock(Deal::class);
        $deal->method('getId')->willReturn(5);
        $deal->method('getCounterpartyId')->willReturn(7);
        $deal->method('getContactId')->willReturn(null);
        $deal->method('getTitle')->willReturn('Test');
        $deal->method('getAmount')->willReturn(10000);
        $deal->method('getCurrency')->willReturn('RUB');
        $deal->method('getStageId')->willReturn(4);

        $deals = $this->createMock(DealRepositoryInterface::class);
        $deals->method('findById')->willReturn($deal);

        $stage = $this->createMock(DealStage::class);
        $stage->method('getName')->willReturn('Переговоры');
        $stages = $this->createMock(DealStageRepositoryInterface::class);
        $stages->method('findById')->willReturn($stage);

        if ($clients === null) {
            $clients = $this->createMock(SalebotClientRepositoryInterface::class);
        }

        return new SalebotOutgoingListener(
            $settings,
            $api,
            $clients,
            $messages ?? $this->createMock(SalebotMessageRepositoryInterface::class),
            $deals,
            $stages,
            $this->createMock(TaskRepositoryInterface::class),
            $this->createMock(LoggerInterface::class),
        );
    }
}
