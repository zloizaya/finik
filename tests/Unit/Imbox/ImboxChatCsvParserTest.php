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

namespace App\Tests\Unit\Imbox;

use App\Module\Imbox\Application\Service\ImboxChatCsvParser;
use App\Module\Imbox\Domain\Enum\ImboxChannel;
use Codeception\Test\Unit;
use RuntimeException;

use function file_put_contents;
use function implode;
use function tempnam;
use function unlink;

final class ImboxChatCsvParserTest extends Unit
{
    private const HEADER = 'Дата,Направление,Автор,Роль,Канал,Сущность,ID,Название,Контакт,Телефон,Ответственный,Этап,Текст,Медиа,Номер беседы,Ссылка';

    public function testParsesBomQuotedMultilineAndSkipsEmptyLines(): void
    {
        $file = $this->csv([
            self::HEADER,
            '10.11.2026 05:26:30,Входящее,Кувалдина Татьяна,Клиент,ru.mobilon.services,Сделка,26097787,Тестовая сделка,Кувалдина Татьяна,+79095099794; +79133379484,Ирина Власенко,Новая,"Первая строка
вторая строка",,57832,https://amo/leads/detail/26097787',
            '',
            '10.11.2026 05:27:00,Исходящее,Ирина Власенко,Менеджер,ru.mobilon.services,Сделка,26097787,Тестовая сделка,Кувалдина Татьяна,+79095099794,Ирина Власенко,Новая,Ответ,,57832,https://amo/leads/detail/26097787',
        ]);

        try {
            $rows = (new ImboxChatCsvParser())->parse($file);
        } finally {
            unlink($file);
        }

        $this->assertCount(2, $rows);
        $this->assertSame(2, $rows[0]->rowNumber);
        $this->assertSame('57832', $rows[0]->talkId);
        $this->assertSame('26097787', $rows[0]->amoDealId);
        $this->assertSame("Первая строка\nвторая строка", $rows[0]->text);
        $this->assertSame('10.11.2026 05:26:30', $rows[0]->date->format('d.m.Y H:i:s'));
        $this->assertSame('Europe/Moscow', $rows[0]->date->getTimezone()->getName());
        $this->assertTrue($rows[0]->hasContent());
        $this->assertTrue($rows[1]->isOutgoing());
    }

    public function testRejectsMissingColumns(): void
    {
        $file = $this->csv(['Дата,Направление']);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('обязательных колонок');
            (new ImboxChatCsvParser())->parse($file);
        } finally {
            unlink($file);
        }
    }

    public function testMapsHistoricalChannels(): void
    {
        $this->assertSame(ImboxChannel::WHATSAPP, ImboxChannel::fromApi('com.wazzup24.wz'));
        $this->assertSame(ImboxChannel::MAX, ImboxChannel::fromApi('ru.mobilon.services'));
        $this->assertSame(ImboxChannel::MAX, ImboxChannel::fromApi('ru.mobilon.max'));
        $this->assertSame(ImboxChannel::TELEGRAM, ImboxChannel::fromApi('Telegram'));
    }

    /**
     * @param list<string> $lines
     */
    private function csv(array $lines): string
    {
        $file = tempnam(sys_get_temp_dir(), 'imbox-csv-');
        if ($file === false) {
            throw new RuntimeException('Не удалось создать временный CSV.');
        }

        file_put_contents($file, "\xEF\xBB\xBF" . implode("\n", $lines));

        return $file;
    }
}
