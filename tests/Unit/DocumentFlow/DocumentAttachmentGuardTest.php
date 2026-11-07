<?php

declare(strict_types=1);

namespace App\Tests\Unit\DocumentFlow;

use App\Module\Attachment\Application\Service\AttachmentDocumentGuard;
use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use Codeception\Test\Unit;

final class DocumentAttachmentGuardTest extends Unit
{
    public function testHasAttachmentsChecksDocumentEntity(): void
    {
        $repository = $this->createMock(AttachmentRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findByEntity')
            ->with(Attachment::ENTITY_TYPE_DOCUMENT, '42')
            ->willReturn([$this->createMock(Attachment::class)]);

        $guard = new AttachmentDocumentGuard($repository);

        $this->assertTrue($guard->hasAttachments(42));
    }

    public function testHasNoAttachmentsForEmptyResult(): void
    {
        $repository = $this->createMock(AttachmentRepositoryInterface::class);
        $repository->method('findByEntity')->willReturn([]);

        $guard = new AttachmentDocumentGuard($repository);

        $this->assertFalse($guard->hasAttachments(7));
    }
}
