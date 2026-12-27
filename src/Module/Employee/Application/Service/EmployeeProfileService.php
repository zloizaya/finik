<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Employee\Domain\Entity\EmployeeCertification;
use App\Module\Employee\Domain\Entity\EmployeeConsent;
use App\Module\Employee\Domain\Entity\EmployeeContact;
use App\Module\Employee\Domain\Entity\EmployeeEducation;
use App\Module\Employee\Domain\Entity\EmployeeMilitary;
use App\Module\Employee\Domain\Exception\EmployeeProfileItemNotFoundException;
use App\Module\Employee\Domain\Repository\EmployeeProfileRepositoryInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Employee\Domain\Service\EmployeeProfileServiceInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function filter_var;
use function is_array;
use function is_string;
use function preg_match;
use function trim;

final readonly class EmployeeProfileService implements EmployeeProfileServiceInterface
{
    private const AUDIT = 'employee-profile';

    public function __construct(
        private EmployeeProfileRepositoryInterface $repository,
        private EmployeeRepositoryInterface $employees,
        private AttachmentRepositoryInterface $attachments,
        private AuditServiceInterface $audit,
    ) {
    }

    public function findEducation(int $employeeId): array
    {
        $this->assertEmployee($employeeId);
        return array_map(fn (EmployeeEducation $e): array => $this->presentEducation($e), $this->repository->findEducationByEmployee($employeeId));
    }

    public function createEducation(int $employeeId, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $education = new EmployeeEducation(
            $employeeId,
            $this->educationLevel($data['level'] ?? null),
            $this->required($data, 'institution', 255),
            $this->optional($data, 'faculty', 255),
            $this->optional($data, 'specialty', 255),
            $this->graduationYear($data['graduationYear'] ?? null),
            $this->optional($data, 'documentNumber', 128),
            $this->attachmentId($data),
        );
        $this->repository->saveEducation($education);
        $this->audit($actorId, 'education', $education->getId(), AuditAction::Create);
        return $this->presentEducation($education);
    }

    public function updateEducation(int $employeeId, int $id, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $e = $this->repository->findEducation($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('education', $id);
        $changes = [];
        foreach (['level', 'institution', 'faculty', 'specialty', 'graduationYear', 'documentNumber', 'fileAttachmentId'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = match ($field) {
                    'level' => $this->educationLevel($data[$field]),
                    'institution' => $this->required($data, 'institution', 255),
                    'faculty' => $this->optional($data, 'faculty', 255),
                    'specialty' => $this->optional($data, 'specialty', 255),
                    'graduationYear' => $this->graduationYear($data[$field]),
                    'documentNumber' => $this->optional($data, 'documentNumber', 128),
                    'fileAttachmentId' => $this->nullableAttachmentId($data[$field]),
                };
            }
        }
        if ($changes === []) {
            throw new InvalidArgumentException('No fields to update.');
        }
        $e->update($changes);
        $this->repository->saveEducation($e);
        $this->audit($actorId, 'education', $id, AuditAction::Update);
        return $this->presentEducation($e);
    }

    public function deleteEducation(int $employeeId, int $id, ?int $actorId = null): void
    {
        $this->assertEmployee($employeeId);
        $e = $this->repository->findEducation($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('education', $id);
        $this->repository->deleteEducation($e);
        $this->audit($actorId, 'education', $id, AuditAction::Delete);
    }

    public function findCertifications(int $employeeId): array
    {
        $this->assertEmployee($employeeId);
        return array_map(fn (EmployeeCertification $c): array => $this->presentCertification($c), $this->repository->findCertificationsByEmployee($employeeId));
    }

    public function createCertification(int $employeeId, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $issuedAt = $this->requiredDate($data, 'issuedAt');
        $cert = new EmployeeCertification(
            $employeeId,
            $this->required($data, 'name', 255),
            $this->required($data, 'issuer', 255),
            $issuedAt,
            $this->certExpiry($data, $issuedAt, true),
            $this->optional($data, 'number', 128),
            $this->attachmentId($data),
        );
        $this->repository->saveCertification($cert);
        $this->audit($actorId, 'certification', $cert->getId(), AuditAction::Create);
        return $this->presentCertification($cert);
    }

    public function updateCertification(int $employeeId, int $id, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $cert = $this->repository->findCertification($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('certification', $id);
        $changes = [];
        if (array_key_exists('name', $data)) { $changes['name'] = $this->required($data, 'name', 255); }
        if (array_key_exists('issuer', $data)) { $changes['issuer'] = $this->required($data, 'issuer', 255); }
        $issuedAt = $cert->getIssuedAt();
        if (array_key_exists('issuedAt', $data)) { $issuedAt = $this->requiredDate($data, 'issuedAt'); $changes['issuedAt'] = $issuedAt; }
        if (array_key_exists('expiresAt', $data)) { $changes['expiresAt'] = $this->certExpiry($data, $issuedAt, true); }
        if (array_key_exists('number', $data)) { $changes['number'] = $this->optional($data, 'number', 128); }
        if (array_key_exists('fileAttachmentId', $data)) { $changes['fileAttachmentId'] = $this->nullableAttachmentId($data['fileAttachmentId']); }
        if ($changes === []) { throw new InvalidArgumentException('No fields to update.'); }
        $cert->update($changes);
        $this->repository->saveCertification($cert);
        $this->audit($actorId, 'certification', $id, AuditAction::Update);
        return $this->presentCertification($cert);
    }

    public function deleteCertification(int $employeeId, int $id, ?int $actorId = null): void
    {
        $this->assertEmployee($employeeId);
        $cert = $this->repository->findCertification($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('certification', $id);
        $this->repository->deleteCertification($cert);
        $this->audit($actorId, 'certification', $id, AuditAction::Delete);
    }

    public function findMilitary(int $employeeId): ?array
    {
        $this->assertEmployee($employeeId);
        $military = $this->repository->findMilitaryByEmployee($employeeId);
        return $military === null ? null : $this->presentMilitary($military);
    }

    public function saveMilitary(int $employeeId, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $registration = $this->optionalEnum($data['registrationType'] ?? null, ['general', 'special'], 'registrationType');
        $commission = $this->optionalDate($data, 'commissionDate');
        $fields = [
            'rank' => $this->optional($data, 'rank', 128),
            'category' => $this->optional($data, 'category', 128),
            'vus' => $this->optional($data, 'vus', 128),
            'registrationType' => $registration,
            'commissionDate' => $commission,
            'unfitReason' => $this->optional($data, 'unfitReason', 2000),
            'fileAttachmentId' => $this->attachmentId($data),
        ];
        $military = $this->repository->findMilitaryByEmployee($employeeId);
        if ($military === null) {
            $military = new EmployeeMilitary($employeeId, ...array_values($fields));
        } else {
            $military->update($fields);
        }
        $this->repository->saveMilitary($military);
        $this->audit($actorId, 'military', $employeeId, AuditAction::Update);
        return $this->presentMilitary($military);
    }

    public function deleteMilitary(int $employeeId, ?int $actorId = null): void
    {
        $this->assertEmployee($employeeId);
        $military = $this->repository->findMilitaryByEmployee($employeeId) ?? throw EmployeeProfileItemNotFoundException::forKind('military', $employeeId);
        $this->repository->deleteMilitary($military);
        $this->audit($actorId, 'military', $employeeId, AuditAction::Delete);
    }

    public function findConsents(int $employeeId): array
    {
        $this->assertEmployee($employeeId);
        return array_map(fn (EmployeeConsent $c): array => $this->presentConsent($c), $this->repository->findConsentsByEmployee($employeeId));
    }

    public function createConsent(int $employeeId, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $signedAt = $this->requiredDate($data, 'signedAt');
        $consent = new EmployeeConsent(
            $employeeId,
            $this->consentType($data['type'] ?? null),
            $signedAt,
            $this->optionalDate($data, 'expiresAt'),
            null,
            $this->attachmentId($data),
        );
        $this->repository->saveConsent($consent);
        $this->audit($actorId, 'consent', $consent->getId(), AuditAction::Create);
        return $this->presentConsent($consent);
    }

    public function updateConsent(int $employeeId, int $id, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $consent = $this->repository->findConsent($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('consent', $id);
        $changes = [];
        if (array_key_exists('type', $data)) { $changes['type'] = $this->consentType($data['type']); }
        if (array_key_exists('signedAt', $data)) { $changes['signedAt'] = $this->requiredDate($data, 'signedAt'); }
        if (array_key_exists('expiresAt', $data)) { $changes['expiresAt'] = $this->optionalDate($data, 'expiresAt'); }
        if (array_key_exists('fileAttachmentId', $data)) { $changes['fileAttachmentId'] = $this->nullableAttachmentId($data['fileAttachmentId']); }
        if ($changes === []) { throw new InvalidArgumentException('No fields to update.'); }
        $consent->update($changes);
        $this->repository->saveConsent($consent);
        $this->audit($actorId, 'consent', $id, AuditAction::Update);
        return $this->presentConsent($consent);
    }

    public function revokeConsent(int $employeeId, int $id, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $consent = $this->repository->findConsent($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('consent', $id);
        if ($consent->getRevokedAt() === null) {
            $consent->revoke(new DateTimeImmutable('today'));
            $this->repository->saveConsent($consent);
            $this->audit($actorId, 'consent', $id, AuditAction::Update);
        }
        return $this->presentConsent($consent);
    }

    public function deleteConsent(int $employeeId, int $id, ?int $actorId = null): void
    {
        $this->assertEmployee($employeeId);
        $consent = $this->repository->findConsent($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('consent', $id);
        $this->repository->deleteConsent($consent);
        $this->audit($actorId, 'consent', $id, AuditAction::Delete);
    }

    public function findContacts(int $employeeId): array
    {
        $this->assertEmployee($employeeId);
        return array_map(fn (EmployeeContact $c): array => $this->presentContact($c), $this->repository->findContactsByEmployee($employeeId));
    }

    public function createContact(int $employeeId, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $isPrimary = $this->optionalBool($data, 'isPrimary');
        $contact = new EmployeeContact(
            $employeeId,
            $this->contactType($data['type'] ?? null),
            $this->required($data, 'name', 255),
            $this->optional($data, 'relation', 255),
            $this->phone($data['phone'] ?? null),
            $this->optionalEmail($data['email'] ?? null),
            $isPrimary,
        );
        if ($isPrimary) {
            $this->clearOtherPrimaryContacts($employeeId, null);
        }
        $this->repository->saveContact($contact);
        $this->audit($actorId, 'contact', $contact->getId(), AuditAction::Create);
        return $this->presentContact($contact);
    }

    public function updateContact(int $employeeId, int $id, array $data, ?int $actorId = null): array
    {
        $this->assertEmployee($employeeId);
        $contact = $this->repository->findContact($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('contact', $id);
        $changes = [];
        if (array_key_exists('type', $data)) { $changes['type'] = $this->contactType($data['type']); }
        if (array_key_exists('name', $data)) { $changes['name'] = $this->required($data, 'name', 255); }
        if (array_key_exists('relation', $data)) { $changes['relation'] = $this->optional($data, 'relation', 255); }
        if (array_key_exists('phone', $data)) { $changes['phone'] = $this->phone($data['phone']); }
        if (array_key_exists('email', $data)) { $changes['email'] = $this->optionalEmail($data['email']); }
        if (array_key_exists('isPrimary', $data)) { $changes['isPrimary'] = $this->optionalBool($data, 'isPrimary'); }
        if ($changes === []) { throw new InvalidArgumentException('No fields to update.'); }
        if (($changes['isPrimary'] ?? false) === true) {
            $this->clearOtherPrimaryContacts($employeeId, $id);
        }
        $contact->update($changes);
        $this->repository->saveContact($contact);
        $this->audit($actorId, 'contact', $id, AuditAction::Update);
        return $this->presentContact($contact);
    }

    public function deleteContact(int $employeeId, int $id, ?int $actorId = null): void
    {
        $this->assertEmployee($employeeId);
        $contact = $this->repository->findContact($employeeId, $id) ?? throw EmployeeProfileItemNotFoundException::forKind('contact', $id);
        $this->repository->deleteContact($contact);
        $this->audit($actorId, 'contact', $id, AuditAction::Delete);
    }

    private function assertEmployee(int $employeeId): void
    {
        if ($this->employees->findById($employeeId) === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }
    }

    private function required(array $data, string $field, int $max): string
    {
        $v = $data[$field] ?? null;
        if (!is_string($v) || trim($v) === '' || mb_strlen(trim($v)) > $max) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }
        return trim($v);
    }

    private function optional(array $data, string $field, int $max): ?string
    {
        $v = $data[$field] ?? null;
        if ($v === null || $v === '') { return null; }
        if (!is_string($v) || mb_strlen(trim($v)) > $max) { throw new InvalidArgumentException($field . ' is invalid.'); }
        return trim($v) === '' ? null : trim($v);
    }

    private function educationLevel(mixed $v): string
    {
        return $this->requiredEnum($v, ['secondary', 'vocational', 'higher', 'postgraduate'], 'level');
    }

    private function consentType(mixed $v): string
    {
        return $this->requiredEnum($v, ['personal_data', 'medical', 'military'], 'type');
    }

    private function contactType(mixed $v): string
    {
        return $this->requiredEnum($v, ['emergency', 'family'], 'type');
    }

    private function requiredEnum(mixed $v, array $allowed, string $field): string
    {
        if (!is_string($v) || !in_array($v, $allowed, true)) { throw new InvalidArgumentException($field . ' is invalid.'); }
        return $v;
    }

    private function optionalEnum(mixed $v, array $allowed, string $field): ?string
    {
        if ($v === null || $v === '') { return null; }
        return $this->requiredEnum($v, $allowed, $field);
    }

    private function graduationYear(mixed $v): int
    {
        if (!is_int($v) && !(is_string($v) && ctype_digit($v))) { throw new InvalidArgumentException('graduationYear is invalid.'); }
        $year = (int) $v;
        if ($year < 1900 || $year > (int) (new DateTimeImmutable('today'))->format('Y')) {
            throw new InvalidArgumentException('graduationYear is invalid.');
        }
        return $year;
    }

    private function requiredDate(array $data, string $field): DateTimeImmutable
    {
        $v = $data[$field] ?? null;
        if ($v instanceof DateTimeImmutable) { return $v; }
        if (!is_string($v)) { throw new InvalidArgumentException($field . ' is invalid.'); }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) { throw new InvalidArgumentException($field . ' is invalid.'); }
        return $d;
    }

    private function optionalDate(array $data, string $field): ?DateTimeImmutable
    {
        $v = $data[$field] ?? null;
        if ($v === null || $v === '') { return null; }
        return $this->requiredDate($data, $field);
    }

    private function certExpiry(array $data, DateTimeImmutable $issuedAt, bool $future): ?DateTimeImmutable
    {
        $expiry = $this->optionalDate($data, 'expiresAt');
        if ($expiry !== null) {
            if ($expiry < $issuedAt) { throw new InvalidArgumentException('expiresAt must not be before issuedAt.'); }
            if ($future && $expiry <= new DateTimeImmutable('today')) { throw new InvalidArgumentException('expiresAt must be in the future.'); }
        }
        return $expiry;
    }

    private function attachmentId(array $data): ?int
    {
        return $this->nullableAttachmentId($data['fileAttachmentId'] ?? null);
    }

    private function nullableAttachmentId(mixed $v): ?int
    {
        if ($v === null || $v === '') { return null; }
        if (!is_int($v) && !(is_string($v) && ctype_digit($v))) { throw new InvalidArgumentException('fileAttachmentId is invalid.'); }
        $id = (int) $v;
        if ($id < 1 || $this->attachments->findById($id) === null) { throw new InvalidArgumentException('fileAttachmentId is invalid.'); }
        return $id;
    }

    private function phone(mixed $v): string
    {
        if (!is_string($v) || preg_match('/^\+7\d{10}$/', $v) !== 1) {
            throw new InvalidArgumentException('phone must match +7XXXXXXXXXX.');
        }
        return $v;
    }

    private function optionalEmail(mixed $v): ?string
    {
        if ($v === null || $v === '') { return null; }
        if (!is_string($v) || filter_var($v, FILTER_VALIDATE_EMAIL) === false) { throw new InvalidArgumentException('email is invalid.'); }
        return $v;
    }

    private function audit(?int $actorId, string $kind, ?int $id, AuditAction $action): void
    {
        $this->audit->log(self::AUDIT . '-' . $kind, (string) $id, $action, $actorId);
    }

    private function presentEducation(EmployeeEducation $e): array
    {
        return ['id' => $e->getId(), 'employeeId' => $e->getEmployeeId(), 'level' => $e->getLevel(), 'institution' => $e->getInstitution(), 'faculty' => $e->getFaculty(), 'specialty' => $e->getSpecialty(), 'graduationYear' => $e->getGraduationYear(), 'documentNumber' => $e->getDocumentNumber(), 'fileAttachmentId' => $e->getFileAttachmentId(), 'createdAt' => $e->getCreatedAt()->format(DATE_ATOM), 'updatedAt' => $e->getUpdatedAt()?->format(DATE_ATOM)];
    }

    private function presentCertification(EmployeeCertification $c): array
    {
        return ['id' => $c->getId(), 'employeeId' => $c->getEmployeeId(), 'name' => $c->getName(), 'issuer' => $c->getIssuer(), 'issuedAt' => $c->getIssuedAt()->format('Y-m-d'), 'expiresAt' => $c->getExpiresAt()?->format('Y-m-d'), 'number' => $c->getNumber(), 'fileAttachmentId' => $c->getFileAttachmentId(), 'createdAt' => $c->getCreatedAt()->format(DATE_ATOM), 'updatedAt' => $c->getUpdatedAt()?->format(DATE_ATOM)];
    }

    private function presentMilitary(EmployeeMilitary $m): array
    {
        return ['id' => $m->getId(), 'employeeId' => $m->getEmployeeId(), 'rank' => $m->getRank(), 'category' => $m->getCategory(), 'vus' => $m->getVus(), 'registrationType' => $m->getRegistrationType(), 'commissionDate' => $m->getCommissionDate()?->format('Y-m-d'), 'unfitReason' => $m->getUnfitReason(), 'fileAttachmentId' => $m->getFileAttachmentId(), 'createdAt' => $m->getCreatedAt()->format(DATE_ATOM), 'updatedAt' => $m->getUpdatedAt()?->format(DATE_ATOM)];
    }

    private function presentConsent(EmployeeConsent $c): array
    {
        return ['id' => $c->getId(), 'employeeId' => $c->getEmployeeId(), 'type' => $c->getType(), 'signedAt' => $c->getSignedAt()->format('Y-m-d'), 'expiresAt' => $c->getExpiresAt()?->format('Y-m-d'), 'revokedAt' => $c->getRevokedAt()?->format('Y-m-d'), 'fileAttachmentId' => $c->getFileAttachmentId(), 'createdAt' => $c->getCreatedAt()->format(DATE_ATOM), 'updatedAt' => $c->getUpdatedAt()?->format(DATE_ATOM)];
    }

    /** @param array<string, mixed> $data */
    private function optionalBool(array $data, string $field): bool
    {
        if (!array_key_exists($field, $data)) {
            return false;
        }
        if (!is_bool($data[$field])) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }

        return $data[$field];
    }

    private function clearOtherPrimaryContacts(int $employeeId, ?int $exceptId): void
    {
        foreach ($this->repository->findContactsByEmployee($employeeId) as $contact) {
            if ($contact->getId() === $exceptId || !$contact->isPrimary()) {
                continue;
            }
            $contact->update(['isPrimary' => false]);
            $this->repository->saveContact($contact);
        }
    }

    private function presentContact(EmployeeContact $c): array
    {
        return ['id' => $c->getId(), 'employeeId' => $c->getEmployeeId(), 'type' => $c->getType(), 'name' => $c->getName(), 'relation' => $c->getRelation(), 'phone' => $c->getPhone(), 'email' => $c->getEmail(), 'isPrimary' => $c->isPrimary(), 'createdAt' => $c->getCreatedAt()->format(DATE_ATOM), 'updatedAt' => $c->getUpdatedAt()?->format(DATE_ATOM)];
    }
}
