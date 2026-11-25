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

namespace App\Module\Bank\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Bank\Application\Service\BankCredentialService;
use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Enum\BankProviderCode;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function array_key_exists;
use function trim;

/**
 * @implements PresenterInterface<BankConnection>
 */
final readonly class BankConnectionPresenter implements PresenterInterface
{
    public function __construct(
        private BankProviderRegistry $providerRegistry,
        private BankCredentialService $credentialService,
        private LoggerInterface $logger,
        private WalletRepositoryInterface $walletRepository,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof BankConnection) {
            return [];
        }

        $providerCode = $value->getProviderCode();
        $providerDisplayName = $this->providerRegistry->has($providerCode)
            ? $this->providerRegistry->get($providerCode)->getDisplayName()
            : (BankProviderCode::tryFrom($providerCode)?->label() ?? $providerCode);

        return [
            'id' => $value->getId(),
            'providerCode' => $providerCode,
            'providerDisplayName' => $providerDisplayName,
            'walletId' => $value->getWalletId(),
            'walletName' => $this->walletRepository->findById($value->getWalletId())?->getName(),
            'externalAccountNumber' => $value->getExternalAccountNumber(),
            'displayName' => $value->getDisplayName(),
            'isActive' => $value->isActive(),
            'credentials' => $this->credentials($value),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function credentials(BankConnection $value): array
    {
        $providerCode = $value->getProviderCode();
        if (!$this->providerRegistry->has($providerCode)) {
            return [];
        }

        $provider = $this->providerRegistry->get($providerCode);

        $values = [];
        $ciphertext = $value->getCredentialsEncrypted();
        if ($ciphertext !== null && trim($ciphertext) !== '') {
            try {
                $values = $this->credentialService->decrypt($ciphertext);
            } catch (Throwable $e) {
                $this->logger->warning(
                    'Failed to decrypt bank connection credentials.',
                    ['connectionId' => $value->getId(), 'error' => $e->getMessage()],
                );
                $values = [];
            }
        }

        $result = [];
        foreach ($provider->getSettingFields() as $field) {
            $key = $field->getKey();
            if ($field->isSecret()) {
                $result[$key] = array_key_exists($key, $values) ? '***' : null;
            } else {
                $result[$key] = $values[$key] ?? null;
            }
        }

        return $result;
    }
}