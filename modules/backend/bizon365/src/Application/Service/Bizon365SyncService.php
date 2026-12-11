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

namespace App\Module\Bizon365\Application\Service;

use App\Module\Bizon365\Domain\Entity\Bizon365Order;
use App\Module\Bizon365\Domain\Entity\Bizon365Viewer;
use App\Module\Bizon365\Domain\Entity\Bizon365Webinar;
use App\Module\Bizon365\Domain\Enum\Bizon365Event;
use App\Module\Bizon365\Domain\Enum\BizonWebinarType;
use App\Module\Bizon365\Domain\Exception\Bizon365NotConfiguredException;
use App\Module\Bizon365\Domain\Exception\Bizon365NotFoundException;
use App\Module\Bizon365\Domain\Repository\Bizon365OrderRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365ViewerRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365WebinarRepositoryInterface;
use App\Module\Bizon365\Domain\Service\Bizon365ClientInterface;
use App\Module\Bizon365\Domain\Service\Bizon365SettingsServiceInterface;
use App\Module\Bizon365\Domain\Service\Bizon365SyncServiceInterface;
use App\Module\Bizon365\Domain\ValueObject\MatchResult;
use App\Module\Bizon365\Domain\ValueObject\SyncResult;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Shared\Domain\Money\Money;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;
use Exception;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function count;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_numeric;
use function is_scalar;
use function is_string;
use function json_encode;
use function max;
use function preg_replace;
use function sha1;
use function str_contains;
use function str_replace;
use function strtolower;
use function substr;
use function trim;

final readonly class Bizon365SyncService implements Bizon365SyncServiceInterface
{
    private const PAGE_SIZE = 100;
    private const MATCH_LIMIT = 500;

    public function __construct(
        private Bizon365ClientInterface $client,
        private Bizon365SettingsServiceInterface $settings,
        private Bizon365WebinarRepositoryInterface $webinars,
        private Bizon365ViewerRepositoryInterface $viewers,
        private Bizon365OrderRepositoryInterface $orders,
        private ContactRepositoryInterface $contacts,
        private CounterpartyRepositoryInterface $counterparties,
        private EventDispatcherInterface $events,
    ) {
    }

    public function syncWebinars(): SyncResult
    {
        $this->ensureEnabled();

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $total = 0;
        $skip = 0;
        $now = new DateTimeImmutable();

        do {
            $page = $this->client->getReports($skip, self::PAGE_SIZE);
            $items = $page['items'];
            $pageTotal = $page['total'];
            $count = count($items);
            if ($count === 0) {
                break;
            }

            foreach ($items as $item) {
                $total++;
                $externalId = $this->firstString($item, ['webinarId', 'id', 'webinar_id']);
                if ($externalId === null) {
                    $skipped++;
                    continue;
                }

                $type = BizonWebinarType::fromApi(
                    $this->firstString($item, ['type', 'webinarType', 'webinar_type']),
                );
                $title = $this->firstString($item, ['title', 'name', 'webinarTitle', 'webinar_title'])
                    ?? ('Вебинар ' . $externalId);
                $startedAt = $this->date(
                    $this->firstString($item, ['date', 'startedAt', 'startDate', 'beginDate', 'started_at']),
                );

                $webinar = $this->webinars->findByExternalId($externalId);
                if ($webinar === null) {
                    $this->webinars->save(new Bizon365Webinar($externalId, $type, $title, $startedAt, $item));
                    $created++;
                    continue;
                }

                $webinar->refresh($type, $title, $startedAt, $item, $now);
                $this->webinars->save($webinar);
                $updated++;
            }

            $skip += $count;
            if ($count < self::PAGE_SIZE || ($pageTotal > 0 && $skip >= $pageTotal)) {
                break;
            }
        } while ($skip < 100000);

        $this->settings->markSyncedAt($now);
        $this->events->dispatch(new BusinessEvent(
            Bizon365Event::WEBINAR_SYNCED,
            [
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'total' => $total,
            ],
            'bizon365.webinar_synced:' . $now->format('YmdHis'),
        ));

        return new SyncResult($created, $updated, $skipped, $total);
    }

    public function syncViewers(int $webinarId): SyncResult
    {
        $this->ensureEnabled();

        $webinar = $this->webinars->findById($webinarId)
            ?? throw Bizon365NotFoundException::forWebinar($webinarId);

        $report = $this->client->getReport($webinar->getExternalId());
        $items = $this->listFrom($report, ['viewers', 'visitors', 'users', 'list', 'data']);

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $now = new DateTimeImmutable();
        $entities = [];

        foreach ($items as $item) {
            $externalId = $this->firstString($item, ['userId', 'id', 'viewerId', 'clientId', 'hash']);
            $email = $this->email($this->firstString($item, ['email', 'mail', 'userEmail', 'user_email']));
            $username = $this->firstString($item, ['username', 'name', 'userName', 'user_name', 'clientName']);
            $phone = $this->phone($this->firstString($item, ['phone', 'userPhone', 'user_phone']));

            $externalId ??= $this->fallbackViewerId($email, $phone, $username, $item);
            if ($externalId === null) {
                $skipped++;
                continue;
            }

            $duration = $this->secondsFrom(
                $item['viewDurationSeconds']
                    ?? $item['viewDuration']
                    ?? $item['view_duration']
                    ?? $item['duration']
                    ?? $item['viewingTime']
                    ?? 0,
            );
            $finished = $this->truthy(
                $item['finished'] ?? $item['isFinished'] ?? $item['wasFinished'] ?? false,
            );
            $utm = [
                'source' => $this->firstString($item, ['utm_source', 'utmSource', 'source']),
                'medium' => $this->firstString($item, ['utm_medium', 'utmMedium', 'medium']),
                'campaign' => $this->firstString($item, ['utm_campaign', 'utmCampaign', 'campaign']),
                'content' => $this->firstString($item, ['utm_content', 'utmContent', 'content']),
                'term' => $this->firstString($item, ['utm_term', 'utmTerm', 'term']),
            ];

            $viewer = $this->viewers->findByWebinarAndExternalId($webinarId, $externalId);
            if ($viewer === null) {
                $viewer = new Bizon365Viewer(
                    webinarId: $webinarId,
                    externalViewerId: $externalId,
                    email: $email,
                    username: $username,
                    phone: $phone,
                    viewDurationSeconds: $duration,
                    finished: $finished,
                );
                $created++;
            } else {
                $updated++;
            }

            $viewer->refresh($email, $username, $phone, $duration, $finished, $utm, $item, $now);
            $entities[] = $viewer;
        }

        if ($entities !== []) {
            $this->viewers->saveMany($entities);
        }
        $this->settings->markSyncedAt($now);

        return new SyncResult($created, $updated, $skipped, count($items));
    }

    public function syncOrders(array $filters = []): SyncResult
    {
        $this->ensureEnabled();

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $total = 0;
        $skip = 0;
        $now = new DateTimeImmutable();

        do {
            $page = $this->client->getOrders($skip, self::PAGE_SIZE, $filters);
            $items = $page['items'];
            $pageTotal = $page['total'];
            $count = count($items);
            if ($count === 0) {
                break;
            }

            foreach ($items as $item) {
                $total++;
                $externalId = $this->firstString($item, ['id', 'orderId', 'order_id', 'number', 'orderNumber']);
                if ($externalId === null) {
                    $skipped++;
                    continue;
                }

                $amount = $this->kopecks(
                    $item['sum'] ?? $item['amount'] ?? $item['total'] ?? $item['price'] ?? $item['orderSum'] ?? 0,
                );
                $status = $this->firstString($item, ['status', 'state', 'orderStatus']) ?? '';
                $createdAt = $this->date(
                    $this->firstString($item, ['date', 'createdAt', 'created_at', 'dateCreate', 'created']),
                ) ?? $now;

                $order = $this->orders->findByExternalOrderId($externalId);
                if ($order === null) {
                    $this->orders->save(new Bizon365Order($externalId, $amount, $status, $createdAt, $item));
                    $created++;
                    continue;
                }

                $order->refresh($amount, $status, $createdAt, $item, $now);
                $this->orders->save($order);
                $updated++;
            }

            $skip += $count;
            if ($count < self::PAGE_SIZE || ($pageTotal > 0 && $skip >= $pageTotal)) {
                break;
            }
        } while ($skip < 100000);

        $this->settings->markSyncedAt($now);

        return new SyncResult($created, $updated, $skipped, $total);
    }

    public function matchEntities(): MatchResult
    {
        $this->ensureEnabled();

        $matched = 0;
        $unmatched = 0;
        $ambiguous = 0;

        foreach ($this->viewers->findUnmatched(self::MATCH_LIMIT) as $viewer) {
            $result = $this->matchViewer($viewer);
            if ($result === null) {
                $unmatched++;
                continue;
            }
            if ($result === false) {
                $ambiguous++;
                $unmatched++;
                continue;
            }

            $this->viewers->save($viewer);
            $matched++;
        }

        foreach ($this->orders->findUnmatched(self::MATCH_LIMIT) as $order) {
            if ($this->matchOrder($order)) {
                $this->orders->save($order);
                $matched++;
            } else {
                $unmatched++;
            }
        }

        return new MatchResult($matched, $unmatched, $ambiguous);
    }

    public function status(): array
    {
        return [
            'webinars' => $this->webinars->count(),
            'viewers' => $this->viewers->count(),
            'orders' => $this->orders->count(),
            'unmatchedViewers' => $this->viewers->countUnmatched(),
            'unmatchedOrders' => $this->orders->countUnmatched(),
        ];
    }

    /**
     * @return bool|null null — не найден, false — неоднозначно, true — привязан
     */
    private function matchViewer(Bizon365Viewer $viewer): ?bool
    {
        $email = $this->email($viewer->getEmail());
        $phone = $this->phone($viewer->getPhone());

        $contact = $this->findContact($email, $phone);
        $counterparty = $this->findCounterparty($email, $phone);

        $contactCounterpartyId = $contact?->getCounterpartyId();
        $counterpartyId = $contactCounterpartyId ?? $counterparty?->getId();

        $ambiguous = false;
        if (
            $contactCounterpartyId !== null
            && $counterparty !== null
            && $contactCounterpartyId !== $counterparty->getId()
        ) {
            $ambiguous = true;
        }

        if ($contact !== null) {
            $viewer->linkContact($contact->getId());
        }
        if ($counterpartyId !== null) {
            $viewer->linkCounterparty($counterpartyId);
        }

        if ($ambiguous) {
            return false;
        }

        return $contact !== null || $counterpartyId !== null ? true : null;
    }

    private function matchOrder(Bizon365Order $order): bool
    {
        $data = $order->getRawData() ?? [];
        $email = $this->email($this->firstString($data, [
            'email',
            'clientEmail',
            'client_email',
            'buyerEmail',
            'customerEmail',
        ]));
        $phone = $this->phone($this->firstString($data, [
            'phone',
            'clientPhone',
            'client_phone',
            'buyerPhone',
            'customerPhone',
        ]));

        $counterparty = $this->findCounterparty($email, $phone);
        if ($counterparty === null) {
            return false;
        }

        $order->linkCounterparty($counterparty->getId());

        return true;
    }

    private function findContact(?string $email, ?string $phone): ?\App\Module\Contact\Domain\Entity\Contact
    {
        if ($email !== null) {
            $contact = $this->contacts->findByEmail($email);
            if ($contact !== null) {
                return $contact;
            }
        }
        if ($phone !== null) {
            return $this->contacts->findByPhone($phone);
        }

        return null;
    }

    private function findCounterparty(
        ?string $email,
        ?string $phone,
    ): ?\App\Module\Counterparty\Domain\Entity\Counterparty {
        if ($email !== null) {
            $counterparty = $this->counterparties->findByEmail($email);
            if ($counterparty !== null) {
                return $counterparty;
            }
        }
        if ($phone !== null) {
            return $this->counterparties->findByPhone($phone);
        }

        return null;
    }

    private function ensureEnabled(): void
    {
        if (!$this->settings->isEnabled()) {
            throw Bizon365NotConfiguredException::disabled();
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $keys
     */
    private function firstString(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (is_scalar($value)) {
                $value = trim((string) $value);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $keys
     * @return list<array<string, mixed>>
     */
    private function listFrom(array $data, array $keys): array
    {
        if (array_is_list($data)) {
            $result = [];
            foreach ($data as $item) {
                if (is_array($item)) {
                    /** @var array<string, mixed> $item */
                    $result[] = $item;
                }
            }

            return $result;
        }

        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (is_array($value)) {
                $result = [];
                foreach ($value as $item) {
                    if (is_array($item)) {
                        /** @var array<string, mixed> $item */
                        $result[] = $item;
                    }
                }

                return $result;
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function fallbackViewerId(
        ?string $email,
        ?string $phone,
        ?string $username,
        array $data,
    ): ?string {
        $base = trim(($email ?? '') . '|' . ($phone ?? '') . '|' . ($username ?? ''));
        if ($base === '||') {
            $encoded = json_encode($data);
            $base = is_string($encoded) ? $encoded : '';
        }
        if ($base === '') {
            return null;
        }

        return 'h:' . substr(sha1($base), 0, 40);
    }

    private function email(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = strtolower(trim($value));

        return $value === '' ? null : $value;
    }

    private function phone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '8')) {
            $digits = '7' . substr($digits, 1);
        } elseif (strlen($digits) === 10) {
            $digits = '7' . $digits;
        }
        if (strlen($digits) < 10) {
            return null;
        }

        return '+' . $digits;
    }

    private function date(?string $value): ?DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        if (is_numeric($value)) {
            $timestamp = (int) $value;
            if ($timestamp > 9999999999) {
                $timestamp = intdiv($timestamp, 1000);
            }

            return (new DateTimeImmutable())->setTimestamp($timestamp);
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    private function kopecks(mixed $value): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }
        if (!is_scalar($value)) {
            return 0;
        }

        $raw = str_replace(["\xc2\xa0", ' '], '', (string) $value);
        $raw = str_replace(',', '.', $raw);
        $raw = preg_replace('/[^0-9.\-]/', '', $raw) ?? '';
        if ($raw === '') {
            return 0;
        }

        try {
            return max(0, Money::fromRubles($raw)->getAmount());
        } catch (Throwable) {
            return 0;
        }
    }

    private function secondsFrom(mixed $value): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }
        if (is_float($value)) {
            return max(0, (int) $value);
        }
        if (!is_string($value)) {
            return 0;
        }

        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        if (str_contains($value, ':')) {
            $parts = explode(':', $value);
            $seconds = 0;
            foreach ($parts as $part) {
                $seconds = $seconds * 60 + (int) $part;
            }

            return max(0, $seconds);
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return $digits === '' ? 0 : max(0, (int) $digits);
    }

    private function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $value = strtolower(trim($value));

            return $value === '1' || $value === 'true' || $value === 'yes' || $value === 'да';
        }

        return false;
    }
}
