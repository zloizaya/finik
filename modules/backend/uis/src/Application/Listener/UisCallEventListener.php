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

namespace App\Module\Uis\Application\Listener;

use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Uis\Domain\Entity\UisCallLog;
use App\Module\Uis\Domain\Repository\UisCallLogRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use Throwable;

use function array_values;
use function preg_replace;
use function strlen;
use function substr;

/**
 * Матчит завершённый звонок UIS с контрагентом/контактом по номеру телефона.
 */
final readonly class UisCallEventListener
{
    public function __construct(
        private UisCallLogRepositoryInterface $calls,
        private CounterpartyRepositoryInterface $counterparties,
        private ContactRepositoryInterface $contacts,
    ) {
    }

    public function __invoke(BusinessEvent $event): void
    {
        if ($event->getName() !== BusinessEvent::UIS_CALL_ENDED) {
            return;
        }

        $callId = $event->getInt('callLogId');
        if ($callId === null || $callId <= 0) {
            return;
        }

        $call = $this->calls->findById($callId);
        if ($call === null) {
            return;
        }

        $changed = $this->match($call);
        if ($changed) {
            $this->calls->save($call);
        }
    }

    private function match(UisCallLog $call): bool
    {
        $changed = false;
        $numbers = $this->candidateNumbers($call);

        if ($call->getCounterpartyId() === null) {
            foreach ($numbers as $number) {
                try {
                    $counterparty = $this->counterparties->findByPhone($number);
                } catch (Throwable) {
                    continue;
                }

                if ($counterparty !== null) {
                    $call->linkCounterparty($counterparty->getId());
                    $changed = true;
                    break;
                }
            }
        }

        if ($call->getContactId() === null) {
            foreach ($numbers as $number) {
                try {
                    $contact = $this->contacts->findByPhone($number);
                } catch (Throwable) {
                    continue;
                }

                if ($contact === null) {
                    continue;
                }

                $call->linkContact($contact->getId());
                $changed = true;

                if ($call->getCounterpartyId() === null && $contact->getCounterpartyId() !== null) {
                    $call->linkCounterparty($contact->getCounterpartyId());
                }

                break;
            }
        }

        return $changed;
    }

    /**
     * @return list<string>
     */
    private function candidateNumbers(UisCallLog $call): array
    {
        $primary = $call->getDirection()->value === 'in'
            ? $call->getFromNumber()
            : $call->getToNumber();
        $secondary = $call->getDirection()->value === 'in'
            ? $call->getToNumber()
            : $call->getFromNumber();

        $candidates = [];
        foreach ([$primary, $secondary] as $number) {
            if ($number === null) {
                continue;
            }

            foreach ($this->phoneVariants($number) as $variant) {
                $candidates[$variant] = $variant;
            }
        }

        return array_values($candidates);
    }

    /**
     * @return list<string>
     */
    private function phoneVariants(string $number): array
    {
        $digits = preg_replace('/\D+/', '', $number);
        if ($digits === null || strlen($digits) < 10) {
            return [];
        }

        $lastTen = substr($digits, -10);

        return [
            '+7' . $lastTen,
            '8' . $lastTen,
            '7' . $lastTen,
            $lastTen,
        ];
    }
}
