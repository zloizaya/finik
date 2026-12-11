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

namespace App\Module\Salebot\Application\Service;

use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\ValueObject\Phone;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Salebot\Domain\Entity\SalebotClient;
use App\Module\Salebot\Domain\Exception\SalebotNotFoundException;
use App\Module\Salebot\Domain\Repository\SalebotClientRepositoryInterface;
use App\Module\Salebot\Domain\Service\SalebotClientInterface;
use App\Module\Salebot\Domain\Service\SalebotClientServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use InvalidArgumentException;

use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function mb_strtolower;
use function mb_substr;
use function preg_replace;
use function strlen;
use function substr;
use function trim;

final readonly class SalebotClientService implements SalebotClientServiceInterface
{
    public function __construct(
        private SalebotClientRepositoryInterface $clients,
        private SalebotClientInterface $api,
        private SalebotSettingsServiceInterface $settings,
        private CounterpartyRepositoryInterface $counterparties,
        private ContactRepositoryInterface $contacts,
        private DealRepositoryInterface $deals,
    ) {
    }

    public function get(int $id): SalebotClient
    {
        return $this->clients->findById($id) ?? throw SalebotNotFoundException::forClient($id);
    }

    public function upsertFromWebhook(array $client): SalebotClient
    {
        $data = $this->normalizeClient($client);
        $externalId = $data['externalClientId'];
        $entity = $this->clients->findByExternalId($externalId);

        if ($entity === null) {
            $entity = new SalebotClient(
                externalClientId: $externalId,
                platformId: $data['platformId'],
                clientType: $data['clientType'],
                groupId: $data['groupId'],
                name: $data['name'],
                phone: $data['phone'],
                email: $data['email'],
                rawData: $client,
            );
            $this->clients->save($entity);
        } else {
            $entity->refreshProfile(
                platformId: $data['platformId'] ?? $entity->getPlatformId(),
                clientType: $data['clientType'] ?? $entity->getClientType(),
                groupId: $data['groupId'] ?? $entity->getGroupId(),
                name: $data['name'] ?? $entity->getName(),
                phone: $data['phone'] ?? $entity->getPhone(),
                email: $data['email'] ?? $entity->getEmail(),
                rawData: $client,
                syncedAt: new DateTimeImmutable(),
            );
            $this->clients->save($entity);
        }

        return $this->matchOrCreate($entity);
    }

    public function matchOrCreate(SalebotClient $client): SalebotClient
    {
        $counterpartyId = $client->getCounterpartyId();
        $counterparty = $counterpartyId === null
            ? null
            : $this->counterparties->findById($counterpartyId);
        $contactIdValue = $client->getContactId();
        $contact = $contactIdValue === null
            ? null
            : $this->contacts->findById($contactIdValue);

        if ($contact === null) {
            $contact = $this->findContact($client->getPhone(), $client->getEmail());
        }
        if ($counterparty === null && $contact !== null) {
            $contactCounterpartyId = $contact->getCounterpartyId();
            if ($contactCounterpartyId !== null) {
                $counterparty = $this->counterparties->findById($contactCounterpartyId);
            }
        }
        if ($counterparty === null) {
            $counterparty = $this->findCounterparty($client->getPhone(), $client->getEmail());
        }

        if ($counterparty === null) {
            $counterparty = $this->createCounterparty($client);
        }

        if ($contact === null) {
            $contact = $this->createContact($client, $counterparty);
        } elseif ($contact->getCounterpartyId() === null) {
            $contact->linkCounterparty($counterparty->getId());
            $this->contacts->save($contact);
        }

        $counterpartyId = $counterparty->getId();
        $contactId = $contact->getId();
        if ($counterpartyId === null || $contactId === null) {
            throw new InvalidArgumentException('Не удалось сохранить CRM-сущности для клиента Salebot.');
        }

        $dealId = $client->getDealId() ?? $this->findUnambiguousOpenDeal($counterpartyId);
        $client->linkCrm($counterpartyId, $contactId, $dealId);
        $this->clients->save($client);

        return $client;
    }

    public function syncClient(string $externalClientId): SalebotClient
    {
        $existing = $this->clients->findByExternalId($externalClientId);
        if ($existing === null) {
            throw new InvalidArgumentException('Клиент Salebot не найден: ' . $externalClientId);
        }

        $variables = $this->api->getVariables($externalClientId);
        $payload = $existing->getRawData() ?? [];
        $payload['variables'] = $variables['variables'] ?? $variables;
        $client = $this->upsertFromWebhook($payload + ['id' => $externalClientId]);

        $client->changeRawData($payload);
        $this->clients->save($client);

        return $client;
    }

    public function syncClients(?string $afterId = null, int $limit = 500, int $maxPages = 20): int
    {
        $pages = 0;
        $currentAfter = $afterId;

        while ($pages < $maxPages) {
            $page = $this->api->getClientsPage($currentAfter, $limit);
            foreach ($page->clients as $rawClient) {
                $this->upsertFromWebhook($rawClient);
            }

            ++$pages;
            if ($page->nextAfterId === null || $page->clients === []) {
                break;
            }
            $currentAfter = $page->nextAfterId;
        }

        if ($pages > 0) {
            $this->settings->markSyncedAt(new DateTimeImmutable());
        }

        return $pages;
    }

    public function page(?string $search, ?bool $unmatched, PaginationParams $params): PaginatedResult
    {
        return $this->clients->page($search, $unmatched, $params);
    }

    public function listForCounterparty(int $counterpartyId): array
    {
        return $this->clients->findByCounterparty($counterpartyId);
    }

    /**
     * @param array<string, mixed> $client
     * @return array{externalClientId: string, platformId: ?string, clientType: ?int, groupId: ?string, name: ?string, phone: ?string, email: ?string}
     */
    private function normalizeClient(array $client): array
    {
        /** @var array<string, mixed> $variables */
        $variables = is_array($client['variables'] ?? null) ? $client['variables'] : [];

        $externalId = $client['id'] ?? $client['client_id'] ?? $client['external_client_id'] ?? null;
        if (!is_numeric($externalId) && (!is_string($externalId) || trim($externalId) === '')) {
            throw new InvalidArgumentException('У клиента Salebot отсутствует id.');
        }

        $platformId = $this->stringValue(
            $client['recepient'] ?? $client['recipient'] ?? $client['platform_id'] ?? null,
        );
        $clientType = $client['client_type'] ?? null;
        $groupId = $this->stringValue($client['group'] ?? $client['group_id'] ?? null);
        $name = $this->stringValue($client['name'] ?? null);
        $phone = $this->normalizePhone($this->stringValue(
            $client['phone']
                ?? $variables['phone']
                ?? $variables['client.phone']
                ?? $variables['PHONE']
                ?? null,
        ));
        $email = $this->normalizeEmail($this->stringValue(
            $client['email']
                ?? $variables['email']
                ?? $variables['client.email']
                ?? $variables['EMAIL']
                ?? null,
        ));

        return [
            'externalClientId' => $this->limit((string) $externalId, 64) ?? '',
            'platformId' => $this->limit($platformId, 128),
            'clientType' => is_numeric($clientType) ? (int) $clientType : null,
            'groupId' => $this->limit($groupId, 128),
            'name' => $this->limit($name, 255),
            'phone' => $this->limit($phone, 32),
            'email' => $this->limit($email, 255),
        ];
    }

    private function findContact(?string $phone, ?string $email): ?Contact
    {
        if ($phone !== null) {
            $contact = $this->contacts->findByPhone($phone);
            if ($contact !== null) {
                return $contact;
            }
        }

        return $email === null ? null : $this->contacts->findByEmail($email);
    }

    private function findCounterparty(?string $phone, ?string $email): ?Counterparty
    {
        $counterparty = $email === null ? null : $this->counterparties->findByEmail($email);
        if ($counterparty !== null) {
            return $counterparty;
        }

        return $phone === null ? null : $this->counterparties->findByPhone($phone);
    }

    private function createCounterparty(SalebotClient $client): Counterparty
    {
        $name = $client->getName()
            ?? $client->getPhone()
            ?? $client->getEmail()
            ?? ('Salebot client #' . $client->getExternalClientId());

        $counterparty = new Counterparty(
            name: $name,
            isCustomer: true,
            email: $client->getEmail(),
            phone: $client->getPhone(),
        );
        $this->counterparties->save($counterparty);

        return $counterparty;
    }

    private function createContact(SalebotClient $client, Counterparty $counterparty): Contact
    {
        $contact = new Contact(
            fullName: $client->getName() ?? ('Salebot client #' . $client->getExternalClientId()),
            phone: $client->getPhone(),
            email: $client->getEmail(),
            counterpartyId: $counterparty->getId(),
        );
        $this->contacts->save($contact);

        return $contact;
    }

    private function findUnambiguousOpenDeal(int $counterpartyId): ?int
    {
        $open = [];
        foreach ($this->deals->findByCounterparty($counterpartyId) as $deal) {
            if ($deal->getStatus() === DealStatus::Open) {
                $open[] = $deal;
            }
        }

        return count($open) === 1 ? $open[0]->getId() : null;
    }

    private function normalizePhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        try {
            return Phone::normalize($phone)->value;
        } catch (InvalidArgumentException) {
            $digits = preg_replace('/\D+/', '', $phone) ?? '';
            if (strlen($digits) < 10) {
                return null;
            }

            return strlen($digits) === 11 && $digits[0] === '8'
                ? '+7' . substr($digits, 1)
                : '+' . $digits;
        }
    }

    private function normalizeEmail(?string $email): ?string
    {
        return $email === null || trim($email) === '' ? null : mb_strtolower(trim($email));
    }

    private function limit(?string $value, int $length): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_substr($value, 0, $length);
    }

    private function stringValue(mixed $value): ?string
    {
        if (is_string($value)) {
            return trim($value) === '' ? null : trim($value);
        }
        if (is_int($value)) {
            return (string) $value;
        }

        return null;
    }
}
