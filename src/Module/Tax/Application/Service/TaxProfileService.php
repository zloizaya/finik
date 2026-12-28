<?php

declare(strict_types=1);

namespace App\Module\Tax\Application\Service;

use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Tax\Domain\Entity\TaxCalendarRule;
use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Exception\TaxProfileConflictException;
use App\Module\Tax\Domain\Exception\TaxProfileNotFoundException;
use App\Module\Tax\Domain\Exception\TaxProfileValidationException;
use App\Module\Tax\Domain\Repository\TaxCalendarRuleRepositoryInterface;
use App\Module\Tax\Domain\Repository\TaxObligationRepositoryInterface;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Module\Tax\Domain\Service\TaxProfileServiceInterface;
use App\Module\Tax\Domain\ValueObject\TaxCalendarRuleDefaults;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Tax\TaxRegime;
use DateTimeImmutable;

use function array_key_exists;
use function is_bool;
use function is_int;
use function is_numeric;
use function is_string;
use function sprintf;
use function trim;

final readonly class TaxProfileService implements TaxProfileServiceInterface
{
    public function __construct(
        private TaxProfileRepositoryInterface $profiles,
        private TaxCalendarRuleRepositoryInterface $rules,
        private TaxObligationRepositoryInterface $obligations,
        private LegalEntityRepositoryInterface $legalEntities,
    ) {
    }

    public function list(
        PaginationParams $pagination,
        string $search = '',
        ?string $regime = null,
        ?string $status = null,
        ?int $legalEntityId = null,
        string $sort = 'name',
        string $order = 'asc',
    ): PaginatedResult {
        return $this->profiles->findFiltered(
            $pagination,
            trim($search),
            $regime,
            $status,
            $legalEntityId,
            $sort,
            $order,
        );
    }

    public function findById(int $id): TaxProfile
    {
        return $this->profiles->findById($id) ?? throw TaxProfileNotFoundException::forId($id);
    }

    public function create(array $data): TaxProfile
    {
        $name = $this->parseName($data['name'] ?? null);
        $regime = $this->parseRegime($data['regime'] ?? null);
        if (!array_key_exists('rate', $data) || $data['rate'] === null || $data['rate'] === '') {
            throw TaxProfileValidationException::invalidField('Укажите ставку налога.');
        }
        $rate = $this->parseRate($data['rate']);
        $region = $this->parseOptionalString($data['region'] ?? null, 20, 'region');
        $legalEntityId = $this->parseLegalEntityId($data['legalEntityId'] ?? null);
        $periodStart = $this->parseDate($data['periodStart'] ?? null, 'periodStart');
        $periodEnd = $this->parseDate($data['periodEnd'] ?? null, 'periodEnd');
        $this->assertPeriod($periodStart, $periodEnd);
        $isActive = array_key_exists('isActive', $data) ? $this->parseBool($data['isActive'], 'isActive') : true;
        $note = $this->parseNote($data['note'] ?? null);

        $profile = new TaxProfile(
            $regime,
            $rate,
            $region,
            $isActive,
            $legalEntityId,
            $name,
            $periodStart,
            $periodEnd,
            null,
            $note,
        );
        $this->profiles->save($profile);
        if ($profile->isActive()) {
            $this->deactivateOtherActive($profile);
        }

        return $profile;
    }

    public function update(int $id, array $data): TaxProfile
    {
        $profile = $this->findById($id);

        if (array_key_exists('name', $data)) {
            $profile->changeName($this->parseName($data['name']));
        }
        if (array_key_exists('regime', $data)) {
            $profile->changeRegime($this->parseRegime($data['regime']));
        }
        if (array_key_exists('rate', $data)) {
            $profile->changeRate($this->parseRate($data['rate']));
        }
        if (array_key_exists('region', $data)) {
            $profile->changeRegion($this->parseOptionalString($data['region'], 20, 'region'));
        }
        if (array_key_exists('legalEntityId', $data)) {
            $profile->changeLegalEntity($this->parseLegalEntityId($data['legalEntityId']));
        }
        $periodStart = array_key_exists('periodStart', $data)
            ? $this->parseDate($data['periodStart'], 'periodStart')
            : $profile->getPeriodStart();
        $periodEnd = array_key_exists('periodEnd', $data)
            ? $this->parseDate($data['periodEnd'], 'periodEnd')
            : $profile->getPeriodEnd();
        $this->assertPeriod($periodStart, $periodEnd);
        $profile->changePeriod($periodStart, $periodEnd);
        if (array_key_exists('note', $data)) {
            $profile->changeNote($this->parseNote($data['note']));
        }
        if (array_key_exists('isActive', $data)) {
            $isActive = $this->parseBool($data['isActive'], 'isActive');
            if ($isActive && $profile->isArchived()) {
                throw TaxProfileValidationException::invalidField('Архивный профиль нельзя активировать без восстановления.');
            }
            $profile->changeActive($isActive);
        }

        $this->profiles->save($profile);
        if ($profile->isActive()) {
            $this->deactivateOtherActive($profile);
        }

        return $profile;
    }

    public function archive(int $id): TaxProfile
    {
        $profile = $this->findById($id);
        if (!$profile->isArchived()) {
            $profile->archive();
            $this->profiles->save($profile);
        }

        return $profile;
    }

    public function restore(int $id): TaxProfile
    {
        $profile = $this->findById($id);
        if ($profile->isArchived()) {
            $profile->restore();
            $profile->changeActive(false);
            $this->profiles->save($profile);
        }

        return $profile;
    }

    public function delete(int $id): void
    {
        $profile = $this->findById($id);
        if ($this->obligations->existsByProfileId($id) || $this->rules->existsByProfileId($id)) {
            throw TaxProfileConflictException::inUse($id);
        }
        $this->profiles->delete($profile);
    }

    public function generateRules(int $id): array
    {
        $profile = $this->findById($id);
        if ($profile->isArchived()) {
            throw TaxProfileConflictException::archivedCannotGenerate($id);
        }
        $regime = $profile->getRegime();
        $existing = $this->rules->findAll();
        $lookup = [];
        foreach ($existing as $rule) {
            $key = $rule->getRegime()->value . '|' . $rule->getKind()->value . '|' . $rule->getPeriodicity()->value;
            $lookup[$key] = $rule;
        }
        $created = 0;
        $activated = 0;
        $skipped = 0;
        foreach (TaxCalendarRuleDefaults::definitions() as $definition) {
            if ($definition['regime'] !== $regime) {
                continue;
            }
            $key = $definition['regime']->value . '|' . $definition['kind']->value . '|' . $definition['periodicity']->value;
            if (isset($lookup[$key])) {
                $rule = $lookup[$key];
                $changed = false;
                if (!$rule->isActive()) {
                    $rule->change($rule->getDueMonthOffset(), $rule->getDueDay(), true);
                    $activated++;
                    $changed = true;
                } else {
                    $skipped++;
                }
                if ($rule->getProfileId() === null) {
                    $rule->assignProfile($profile->getId());
                    $changed = true;
                }
                if ($changed) {
                    $this->rules->save($rule);
                }
                continue;
            }
            $rule = new TaxCalendarRule(
                $definition['regime'],
                $definition['kind'],
                $definition['periodicity'],
                $definition['dueMonthOffset'],
                $definition['dueDay'],
                true,
                $definition['note'],
                $profile->getId(),
            );
            $this->rules->save($rule);
            $lookup[$key] = $rule;
            $created++;
        }

        return [
            'profileId' => (int) $profile->getId(),
            'regime' => $regime->value,
            'created' => $created,
            'activated' => $activated,
            'skipped' => $skipped,
        ];
    }

    private function deactivateOtherActive(TaxProfile $profile): void
    {
        foreach ($this->profiles->findActiveByScope($profile->getLegalEntityId()) as $other) {
            if ($other->getId() === $profile->getId()) {
                continue;
            }
            $other->changeActive(false);
            $this->profiles->save($other);
        }
    }

    private function parseName(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw TaxProfileValidationException::invalidField('Укажите название профиля.');
        }
        $name = trim($value);
        if (mb_strlen($name) > 255) {
            throw TaxProfileValidationException::invalidField('Название профиля не должно превышать 255 символов.');
        }

        return $name;
    }

    private function parseRegime(mixed $value): TaxRegime
    {
        $regime = is_string($value) ? TaxRegime::tryFrom($value) : null;
        if ($regime === null) {
            throw TaxProfileValidationException::invalidField('Некорректный налоговый режим.');
        }

        return $regime;
    }

    private function parseRate(mixed $value): int
    {
        if (is_bool($value) || (!is_int($value) && !is_numeric($value))) {
            throw TaxProfileValidationException::invalidField('Ставка налога должна быть целым числом от 0 до 100.');
        }
        if (is_string($value) && preg_match('/^\d+$/', trim($value)) !== 1) {
            throw TaxProfileValidationException::invalidField('Ставка налога должна быть целым числом от 0 до 100.');
        }
        $rate = (int) $value;
        if ($rate < 0 || $rate > 100) {
            throw TaxProfileValidationException::invalidField('Ставка налога должна быть от 0 до 100.');
        }

        return $rate;
    }

    private function parseDate(mixed $value, string $field): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw TaxProfileValidationException::invalidField(sprintf('Некорректная дата поля %s.', $field));
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw TaxProfileValidationException::invalidField(sprintf('Некорректная дата поля %s.', $field));
        }

        return $date;
    }

    private function assertPeriod(?DateTimeImmutable $start, ?DateTimeImmutable $end): void
    {
        if ($start !== null && $end !== null && $start > $end) {
            throw TaxProfileValidationException::invalidField('Дата начала периода не может быть позже даты окончания.');
        }
    }

    private function parseOptionalString(mixed $value, int $max, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw TaxProfileValidationException::invalidField(sprintf('Некорректное поле %s.', $field));
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (mb_strlen($trimmed) > $max) {
            throw TaxProfileValidationException::invalidField(sprintf('Поле %s слишком длинное.', $field));
        }

        return $trimmed;
    }

    private function parseNote(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw TaxProfileValidationException::invalidField('Некорректное примечание.');
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (mb_strlen($trimmed) > 5000) {
            throw TaxProfileValidationException::invalidField('Примечание не должно превышать 5000 символов.');
        }

        return $trimmed;
    }

    private function parseBool(mixed $value, string $field): bool
    {
        if (!is_bool($value)) {
            throw TaxProfileValidationException::invalidField(sprintf('Поле %s должно быть логическим.', $field));
        }

        return $value;
    }

    private function parseLegalEntityId(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw TaxProfileValidationException::invalidField('Некорректное юрлицо.');
        }
        $id = (int) $value;
        if ($id < 1) {
            throw TaxProfileValidationException::invalidField('Некорректное юрлицо.');
        }
        if ($this->legalEntities->findById($id) === null) {
            throw LegalEntityNotFoundException::forId($id);
        }

        return $id;
    }
}
