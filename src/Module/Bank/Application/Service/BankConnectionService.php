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

namespace App\Module\Bank\Application\Service;

use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Exception\BankConnectionAlreadyExistsException;
use App\Module\Bank\Domain\Exception\BankConnectionNotFoundException;
use App\Module\Bank\Domain\Exception\BankInvalidCredentialsException;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Domain\Service\BankProviderInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;

use function array_merge;
use function count;
use function is_string;
use function trim;

/**
 * CRUD подключений к банкам.
 */
final class BankConnectionService implements BankConnectionServiceInterface
{
    public function __construct(
        private readonly BankConnectionRepositoryInterface $connectionRepository,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly BankProviderRegistry $providerRegistry,
        private readonly BankCredentialService $credentialService,
    ) {
    }

    public function findAll(): array
    {
        return $this->connectionRepository->findAll();
    }

    public function findById(int $id): ?BankConnection
    {
        return $this->connectionRepository->findById($id);
    }

    public function create(
        string $providerCode,
        int $walletId,
        string $externalAccountNumber,
        ?string $displayName = null,
        bool $isActive = true,
        array $credentials = [],
    ): BankConnection {
        $provider = $this->providerRegistry->get($providerCode);

        $wallet = $this->walletRepository->findById($walletId);
        if ($wallet === null) {
            throw BankConnectionNotFoundException::forWallet($walletId);
        }

        $this->assertCredentials($provider, $credentials);

        $accountNumber = $this->normalizeAccountNumber($externalAccountNumber);

        if ($this->connectionRepository->findByProviderCodeAndAccountNumber($providerCode, $accountNumber) !== null) {
            throw BankConnectionAlreadyExistsException::forAccount($providerCode, $accountNumber);
        }

        $connection = new BankConnection(
            $providerCode,
            $wallet,
            $accountNumber,
            $this->nullable($displayName),
            $isActive,
            $this->credentialService->encrypt($credentials),
        );
        $this->connectionRepository->save($connection);

        return $connection;
    }

    public function update(
        int $id,
        ?int $walletId = null,
        ?string $externalAccountNumber = null,
        ?string $displayName = null,
        ?bool $isActive = null,
        ?array $credentials = null,
    ): BankConnection {
        $connection = $this->findOrThrow($id);
        $provider = $this->providerRegistry->get($connection->getProviderCode());

        if ($walletId !== null) {
            $wallet = $this->walletRepository->findById($walletId);
            if ($wallet === null) {
                throw BankConnectionNotFoundException::forWallet($walletId);
            }
        }

        if ($externalAccountNumber !== null && $externalAccountNumber !== '') {
            $newAccount = $this->normalizeAccountNumber($externalAccountNumber);
            if ($newAccount !== $connection->getExternalAccountNumber()) {
                $existing = $this->connectionRepository->findByProviderCodeAndAccountNumber(
                    $connection->getProviderCode(),
                    $newAccount,
                );
                if ($existing !== null && $existing->getId() !== $connection->getId()) {
                    throw BankConnectionAlreadyExistsException::forAccount(
                        $connection->getProviderCode(),
                        $newAccount,
                    );
                }
            }
        }

        if ($credentials !== null) {
            $this->assertCredentials($provider, $credentials);
            $merged = array_merge($this->credentialService->decrypt($this->safeCiphertext($connection)), $credentials);

            $connection->setCredentialsEncrypted($this->credentialService->encrypt($merged));
        }

        if ($externalAccountNumber !== null && $externalAccountNumber !== '') {
            $connection->changeAccountNumber($this->normalizeAccountNumber($externalAccountNumber));
        }

        if ($displayName !== null) {
            $connection->changeDisplayName($this->nullable($displayName));
        }

        if ($isActive !== null) {
            if ($isActive) {
                $connection->activate();
            } else {
                $connection->deactivate();
            }
        }

        $this->connectionRepository->save($connection);

        return $connection;
    }

    public function delete(int $id): void
    {
        $connection = $this->findOrThrow($id);
        $this->connectionRepository->delete($connection);
    }

    public function decryptCredentials(BankConnection $connection): BankCredentials
    {
        $ciphertext = $connection->getCredentialsEncrypted();
        if ($ciphertext === null || $ciphertext === '') {
            return new BankCredentials([]);
        }

        return BankCredentials::fromArray($this->credentialService->decrypt($ciphertext));
    }

    private function findOrThrow(int $id): BankConnection
    {
        $connection = $this->connectionRepository->findById($id);
        if ($connection === null) {
            throw BankConnectionNotFoundException::forId($id);
        }

        return $connection;
    }

    /**
     * Проверяет обязательные поля провайдера.
     *
     * @param array<string, string> $credentials
     */
    private function assertCredentials(BankProviderInterface $provider, array $credentials): void
    {
        $missing = [];
        foreach ($provider->getSettingFields() as $field) {
            if (!$field->isRequired()) {
                continue;
            }

            $value = $credentials[$field->getKey()] ?? null;
            if (!is_string($value) || trim($value) === '') {
                $missing[] = $field->getKey();
            }
        }

        if (count($missing) > 0) {
            throw BankInvalidCredentialsException::forMissing($missing);
        }
    }

    private function safeCiphertext(BankConnection $connection): string
    {
        return $connection->getCredentialsEncrypted() ?? '';
    }

    private function normalizeAccountNumber(string $accountNumber): string
    {
        return trim($accountNumber);
    }

    private function nullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}