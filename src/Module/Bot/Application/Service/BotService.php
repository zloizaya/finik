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

namespace App\Module\Bot\Application\Service;

use App\Module\Bot\Domain\Entity\BotLinkCode;
use App\Module\Bot\Domain\Entity\BotUserLink;
use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Exception\BotProviderNotSupportedException;
use App\Module\Bot\Domain\Exception\BotUserNotLinkedException;
use App\Module\Bot\Domain\Repository\BotLinkCodeRepositoryInterface;
use App\Module\Bot\Domain\Repository\BotProcessedUpdateRepositoryInterface;
use App\Module\Bot\Domain\Repository\BotUserLinkRepositoryInterface;
use App\Module\Bot\Domain\Service\BotOperationExecutorInterface;
use App\Module\Bot\Domain\Service\BotServiceInterface;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use App\Module\Bot\Domain\ValueObject\ParsedCommand;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

use function implode;
use function mb_strtolower;
use function trim;

/**
 * Оркестрация диалога с ботом мессенджера.
 *
 * Логика одинакова для Telegram и MAX — различается только транспорт
 * ({@see \App\Module\Bot\Domain\Service\BotProviderInterface}). Все ответы
 * возвращаются текстом: ошибки домена превращаются в понятные подсказки,
 * а не бросаются наружу (webhook обязан отвечать 200, иначе мессенджер
 * будет слать ретраи). Ретраи дедуплицируются по `updateId` — см.
 * {@see BotServiceInterface::handle()}.
 */
final readonly class BotService implements BotServiceInterface
{
    /** Ответ на повтор webhook'а с уже обработанным `updateId`. */
    public const DUPLICATE_UPDATE_REPLY = 'Повторное обновление проигнорировано.';

    public function __construct(
        private BotUserLinkRepositoryInterface $linkRepository,
        private BotLinkCodeRepositoryInterface $linkCodeRepository,
        private BotProcessedUpdateRepositoryInterface $processedUpdates,
        private BotSettingsServiceInterface $settings,
        private BotOperationExecutorInterface $executor,
    ) {
    }

    public function handle(
        string $providerCode,
        string $chatId,
        string $externalUserId,
        string $text,
        ?string $updateId = null,
    ): string {
        $provider = BotProvider::tryFrom($providerCode);
        if ($provider === null) {
            throw BotProviderNotSupportedException::forCode($providerCode);
        }

        // Захват обновления ДО обработки: мессенджер повторяет вызов, пока
        // не получил 200, поэтому второй вызов с тем же updateId не должен
        // создать дубликат транзакции. Гонка двух одинаковых повторов
        // разрешается уникальным индексом — markProcessed вернёт false.
        if (
            $updateId !== null
            && !$this->processedUpdates->markProcessed($providerCode, $updateId, $this->now())
        ) {
            return self::DUPLICATE_UPDATE_REPLY;
        }

        return $this->dispatch($provider, $chatId, $externalUserId, $text);
    }

    /** Разобрать текст и выполнить команду (без дедупликации). */
    private function dispatch(
        BotProvider $provider,
        string $chatId,
        string $externalUserId,
        string $text,
    ): string {
        $command = CommandParser::parse($text, $this->settings->getDefaultDirection());

        // Привязка аккаунта: команды /start и /link работают без неё.
        if ($command->isCommand() && $command->command === CommandParser::COMMAND_LINK) {
            return $this->link($provider, $command, $externalUserId);
        }

        if ($command->isCommand() && $command->command === CommandParser::COMMAND_START) {
            return $this->start($provider);
        }

        if (!$this->settings->isChatAllowed($chatId)) {
            return 'Этот чат не добавлен в список разрешённых.';
        }

        $link = $this->linkRepository->findByExternalUser($provider, $externalUserId);
        if ($link === null) {
            return $this->notLinked($provider);
        }

        if ($command->isCommand()) {
            return $this->handleCommand($provider, $command, $link);
        }

        return $this->handleTransaction($command);
    }

    private function handleCommand(BotProvider $provider, ParsedCommand $command, BotUserLink $link): string
    {
        return match ($command->command) {
            CommandParser::COMMAND_HELP => $this->help(),
            CommandParser::COMMAND_BALANCE => $this->balance($command),
            CommandParser::COMMAND_LAST => $this->last($command),
            CommandParser::COMMAND_WHOAMI => $this->whoami($link),
            CommandParser::COMMAND_UNLINK => $this->unlink($link),
            default => $this->help(),
        };
    }

    private function handleTransaction(ParsedCommand $command): string
    {
        try {
            $transaction = $this->executor->createTransaction($command);
        } catch (Throwable $e) {
            return 'Не удалось создать операцию: ' . $e->getMessage();
        }

        return 'Операция создана.' . "\n" . $this->executor->describeTransaction($transaction);
    }

    private function start(BotProvider $provider): string
    {
        return "Бот учёта финансов Finik.\n\n"
            . "Привяжите аккаунт: откройте Finik → «Профиль» → «Мессенджеры» → «Сгенерировать код» "
            . "и отправьте боту команду:\n/link <код>\n\n"
            . "После привязки присылайте операции сообщениями: «5000 такси», «-1200 обед», «+30000 оплата».\n\n"
            . $this->help();
    }

    private function help(): string
    {
        return implode("\n", [
            'Команды:',
            '/balance [кошелёк] — остатки (без аргумента — кошелёк по умолчанию)',
            '/last [N] — последние операции (по умолчанию 5)',
            '/unlink — отвязать аккаунт',
            '/help — эта справка',
            '',
            'Операции сообщением: сумма и описание, например «5000 такси».',
            'Знак «-» — расход, «+» — доход; без знака — ' . $this->directionLabel(),
            'Параметры: /категория <название>, /кошелёк <название>, /проект <название>, /дата <ДД.ММ.ГГГГ>',
            'Суммы: 5000, 5 000,50, 5к, 5к500',
        ]);
    }

    private function directionLabel(): string
    {
        return $this->settings->getDefaultDirection() === 'income' ? 'доход.' : 'расход.';
    }

    private function link(BotProvider $provider, ParsedCommand $command, string $externalUserId): string
    {
        $code = $command->arguments[0] ?? '';
        if (trim($code) === '') {
            return 'Укажите код: /link 123456';
        }

        $now = $this->now();
        $linkCode = $this->linkCodeRepository->findByCode(trim($code));

        if ($linkCode === null || !$linkCode->isValidAt($now)) {
            if ($linkCode !== null) {
                $this->linkCodeRepository->delete($linkCode);
            }

            return 'Код не найден или истёк. Сгенерируйте новый в Finik → «Профиль» → «Мессенджеры».';
        }

        // Код одноразовый: гасим сразу, повторное использование не пройдёт.
        $this->linkCodeRepository->delete($linkCode);

        $existing = $this->linkRepository->findByExternalUser($provider, $externalUserId);
        if ($existing !== null) {
            if ($existing->getUserId() === $linkCode->getUserId()) {
                return 'Аккаунт уже привязан к этому мессенджеру.';
            }

            // Аккаунт мессенджера перепривязываем на другого пользователя.
            $this->linkRepository->delete($existing);
        }

        $this->linkRepository->save(
            new BotUserLink($provider->value, $externalUserId, $linkCode->getUserId()),
        );

        return 'Аккаунт привязан. Присылайте операции сообщениями, например «5000 такси».';
    }

    private function unlink(BotUserLink $link): string
    {
        $this->linkRepository->delete($link);

        return 'Аккаунт отвязан. Чтобы вернуться — сгенерируйте новый код и отправьте /link <код>.';
    }

    private function balance(ParsedCommand $command): string
    {
        try {
            if ($command->arguments === []) {
                return $this->executor->describeWallets();
            }

            $walletId = $this->executor->resolveWallet($command->arguments[0]);

            return $this->executor->balance($walletId);
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    private function last(ParsedCommand $command): string
    {
        $count = 5;
        if ($command->arguments !== []) {
            $requested = (int) $command->arguments[0];
            if ($requested > 0) {
                $count = $requested;
            }
        }

        try {
            $transactions = $this->executor->lastTransactions($count);

            return $this->executor->describeTransactions($transactions);
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    private function whoami(BotUserLink $link): string
    {
        return sprintf(
            'Аккаунт привязан к пользователю Finik #%d (мессенджер %s).',
            $link->getUserId(),
            mb_strtolower($link->getProviderValue()),
        );
    }

    private function notLinked(BotProvider $provider): string
    {
        return "Аккаунт не привязан.\n\n"
            . 'Сгенерируйте код в Finik → «Профиль» → «Мессенджеры» и отправьте боту:\n'
            . "/link <код>\n\n"
            . 'Бот работает в ' . $provider->label() . '.';
    }

    /**
     * Генерация кода привязки для текущего пользователя (API `POST /bot/link-code`).
     *
     * Прежний код пользователя удаляется — выдаётся ровно один действующий.
     */
    public function issueLinkCode(int $userId): BotLinkCode
    {
        $previous = $this->linkCodeRepository->findActiveByUserId($userId);
        if ($previous !== null) {
            $this->linkCodeRepository->delete($previous);
        }

        $code = BotLinkCode::generate($userId, $this->now());
        $this->linkCodeRepository->save($code);

        return $code;
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}