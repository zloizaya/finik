<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Application\Service;

use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRequisiteRepositoryInterface;

use function trim;

/**
 * Синхронизация legacy-банковских полей контрагента с таблицей
 * `counterparty_requisites` для импортов и старых API-клиентов.
 */
final readonly class CounterpartyRequisiteSynchronizer
{
    public function __construct(
        private CounterpartyRequisiteRepositoryInterface $requisites,
        private CounterpartyRepositoryInterface $counterparties,
    ) {
    }

    /**
     * Идемпотентно переносит банковские поля импорта в реквизиты:
     * - совпадение по БИК + расчётный счёт обновляет существующую строку;
     * - новый счёт добавляется отдельной строкой и не крадёт default;
     * - существующие non-default реквизиты не перезаписываются;
     * - при пустых банковских данных ничего не меняется.
     */
    public function syncFromLegacyBankFields(
        int $counterpartyId,
        ?string $accountNumber,
        ?string $bankName,
        ?string $bik,
        ?string $correspondentAccount,
    ): void {
        $accountNumber = self::normalize($accountNumber);
        $bankName = self::normalize($bankName);
        $bik = self::normalize($bik);
        $correspondentAccount = self::normalize($correspondentAccount);

        if ($accountNumber === null && $bankName === null && $bik === null && $correspondentAccount === null) {
            return;
        }

        $existing = $this->requisites->findByCounterpartyId($counterpartyId);
        $matched = null;
        if ($bik !== null && $accountNumber !== null) {
            foreach ($existing as $requisite) {
                if ($requisite->getBankBik() === $bik && $requisite->getBankAccount() === $accountNumber) {
                    $matched = $requisite;
                    break;
                }
            }
        }

        if ($matched !== null) {
            if ($bankName !== null) {
                $matched->changeBankName($bankName);
            }
            if ($bik !== null) {
                $matched->changeBankBik($bik);
            }
            if ($accountNumber !== null) {
                $matched->changeBankAccount($accountNumber);
            }
            if ($correspondentAccount !== null) {
                $matched->changeBankCorrespondentAccount($correspondentAccount);
            }
            $this->requisites->save($matched);
            if ($matched->isDefault()) {
                $this->mirrorDefault($counterpartyId);
            }

            return;
        }

        if ($existing === []) {
            $created = new CounterpartyRequisite(
                $counterpartyId,
                'Основные реквизиты',
                $bankName,
                $bik,
                $accountNumber,
                $correspondentAccount,
                true,
            );
            $this->requisites->save($created);
            $this->mirrorDefault($counterpartyId);

            return;
        }

        // Неполный набор из импорта без совпадения не создаём, чтобы не
        // плодить дубли поверх уже заполненных реквизитов.
        if ($bik === null || $accountNumber === null) {
            return;
        }

        $created = new CounterpartyRequisite(
            $counterpartyId,
            'Основные реквизиты',
            $bankName,
            $bik,
            $accountNumber,
            $correspondentAccount,
            false,
        );
        $this->requisites->save($created);
    }

    /**
     * Обновление из старого PATCH/POST контрагента: если реквизиты уже есть,
     * меняем default-строку (исторический контракт legacy-полей), не создавая
     * дубль. Импорты используют {@see syncFromLegacyBankFields()}.
     */
    public function syncLegacyUpdate(
        int $counterpartyId,
        ?string $accountNumber,
        ?string $bankName,
        ?string $bik,
        ?string $correspondentAccount,
    ): void {
        $existing = $this->requisites->findByCounterpartyId($counterpartyId);
        if ($existing === []) {
            $this->syncFromLegacyBankFields(
                $counterpartyId,
                $accountNumber,
                $bankName,
                $bik,
                $correspondentAccount,
            );

            return;
        }

        $default = null;
        foreach ($existing as $requisite) {
            if ($requisite->isDefault()) {
                $default = $requisite;
                break;
            }
        }
        if ($default === null) {
            $default = $existing[0];
            $default->setDefault(true);
        }

        $default->changeBankName($bankName);
        $default->changeBankBik($bik);
        $default->changeBankAccount($accountNumber);
        $default->changeBankCorrespondentAccount($correspondentAccount);
        $this->requisites->save($default);
        $this->mirrorDefault($counterpartyId);
    }

    /**
     * Legacy-колонки контрагента являются зеркалом default-реквизита.
     */
    public function mirrorDefault(int $counterpartyId): void
    {
        $counterparty = $this->counterparties->findWithDeleted($counterpartyId);
        if ($counterparty === null) {
            return;
        }
        $default = $this->requisites->findDefaultByCounterpartyId($counterpartyId);

        $counterparty->changeAccountNumber($default?->getBankAccount());
        $counterparty->changeBankName($default?->getBankName());
        $counterparty->changeBik($default?->getBankBik());
        $counterparty->changeCorrespondentAccount($default?->getBankCorrespondentAccount());
        $this->counterparties->save($counterparty);
    }

    private static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
