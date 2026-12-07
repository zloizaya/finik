<?php

declare(strict_types=1);

namespace App\Tests\Support\Helper;

use App\Module\Crm\Infrastructure\Amo\LocalAmoRawStorage;
use PDO;
use RuntimeException;

use function file_exists;
use function getenv;
use function hash;
use function is_dir;
use function json_encode;
use function rmdir;
use function scandir;
use function sprintf;
use function unlink;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Фикстура API-тестов маппинга пользователей amoCRM.
 *
 * Кладёт сырые пользователи в тот же runtime-каталог, который читает сервер,
 * и строки `crm_amocrm_raw_entities` в тестовую БД. Это только подготовка
 * данных для HTTP-сценария; приложение работает через Cycle ORM.
 */
final class CrmUserMappingFixture
{
    /**
     * @param list<array{id: int, name: string, email: string}> $users
     */
    public static function create(int $accountId, array $users): void
    {
        $storage = new LocalAmoRawStorage(self::storageRoot());
        $pdo = self::pdo();
        $statement = $pdo->prepare(
            'INSERT INTO crm_amocrm_raw_entities '
            . '(account_id, entity_type, amo_id, storage_path, payload_hash, extracted_at) '
            . 'VALUES (:account_id, :entity_type, :amo_id, :storage_path, :payload_hash, :extracted_at) '
            . 'ON CONFLICT (account_id, entity_type, amo_id) DO UPDATE SET '
            . 'storage_path = EXCLUDED.storage_path, payload_hash = EXCLUDED.payload_hash, '
            . 'extracted_at = EXCLUDED.extracted_at',
        );

        foreach ($users as $user) {
            $payload = [
                'id' => $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
            ];
            $storagePath = $storage->write((string) $accountId, 'users', (string) $user['id'], $payload);
            $statement->execute([
                'account_id' => (string) $accountId,
                'entity_type' => 'users',
                'amo_id' => (string) $user['id'],
                'storage_path' => $storagePath,
                'payload_hash' => hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                'extracted_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public static function clear(int $accountId): void
    {
        $pdo = self::pdo();
        foreach (['crm_amocrm_raw_entities', 'crm_user_mappings'] as $table) {
            $statement = $pdo->prepare('DELETE FROM ' . $table . ' WHERE account_id = :account_id');
            $statement->execute(['account_id' => (string) $accountId]);
        }

        $directory = self::storageRoot() . '/' . $accountId;
        if (is_dir($directory)) {
            self::removeDirectory($directory);
        }
    }

    private static function pdo(): PDO
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            self::env('DB_HOST', 'db'),
            self::env('DB_PORT', '5432'),
            self::env('POSTGRES_DB', 'finance_test'),
        );

        $pdo = new PDO($dsn, self::env('POSTGRES_USER', 'finance'), self::env('POSTGRES_PASSWORD', 'finance'));
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }

    private static function storageRoot(): string
    {
        $path = getenv('AMOCRM_RAW_STORAGE_PATH');

        return $path === false || $path === '' ? '/app/runtime/amocrm-raw' : $path;
    }

    private static function env(string $key, string $default): string
    {
        $value = getenv($key);

        return $value === false || $value === '' ? $default : $value;
    }

    private static function removeDirectory(string $directory): void
    {
        $entries = scandir($directory);
        if ($entries === false) {
            throw new RuntimeException('Failed to scan fixture directory: ' . $directory);
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;
            if (is_dir($path)) {
                self::removeDirectory($path);
            } elseif (file_exists($path)) {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
