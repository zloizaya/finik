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

use App\Module\Imbox\Infrastructure\Storage\LocalImboxAttachmentStorage;
use Codeception\Test\Unit;
use RuntimeException;

use function bin2hex;
use function is_dir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;

final class LocalImboxAttachmentStorageTest extends Unit
{
    private string $root;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/imbox-attachment-test-' . bin2hex(random_bytes(6));
    }

    protected function _after(): void
    {
        @rmdir($this->root . '/2026/12');
        @rmdir($this->root . '/2026');
        @rmdir($this->root);
    }

    public function testWritesReadsAndDeletesFile(): void
    {
        $storage = new LocalImboxAttachmentStorage($this->root);

        $storage->write('2026/12/file.txt', 'contents');

        self::assertTrue($storage->exists('2026/12/file.txt'));
        self::assertSame('contents', $storage->read('2026/12/file.txt'));

        $storage->delete('2026/12/file.txt');

        self::assertFalse($storage->exists('2026/12/file.txt'));
    }

    public function testRejectsPathTraversal(): void
    {
        $storage = new LocalImboxAttachmentStorage($this->root);

        $this->expectException(RuntimeException::class);

        $storage->write('../outside.txt', 'contents');
    }

    public function testReadMissingFileThrows(): void
    {
        $storage = new LocalImboxAttachmentStorage($this->root);

        $this->expectException(RuntimeException::class);

        $storage->read('missing.txt');
    }
}
