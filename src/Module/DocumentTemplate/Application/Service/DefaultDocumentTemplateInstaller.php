<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Application\Service;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;
use App\Module\DocumentTemplate\Domain\Service\BuiltinTemplateRegistry;
use App\Module\DocumentTemplate\Domain\Service\TemplateStorageInterface;

use function strlen;

/**
 * Идемпотентная установка встроенных HTML-бланков счёта и акта.
 *
 * Создаёт записи, указывающие на `builtin://…` (файлы лежат в
 * `Resources/defaults`), активирует их и снимает активность с прежних
 * активных шаблонов того же типа — пользовательские шаблоны не удаляются.
 * Повторный запуск не создаёт дубликатов.
 */
final readonly class DefaultDocumentTemplateInstaller
{
    public function __construct(
        private DocumentTemplateRepositoryInterface $repository,
        private TemplateStorageInterface $storage,
    ) {
    }

    /**
     * @return list<array{template: DocumentTemplate, created: bool}>
     */
    public function install(string $uploadedBy = 'system'): array
    {
        $results = [];

        foreach (BuiltinTemplateRegistry::all() as $definition) {
            $contents = $this->storage->read($definition->storagePath);
            $size = strlen($contents);
            $template = $this->findByStoragePath($definition->storagePath);
            $created = false;

            if ($template === null) {
                $template = new DocumentTemplate(
                    $definition->name,
                    $definition->documentType,
                    $definition->fileName,
                    $definition->mimeType,
                    $size,
                    $definition->storagePath,
                    $uploadedBy,
                    true,
                );
                $this->repository->save($template);
                $created = true;
            } else {
                $changed = false;
                if (
                    $template->getFileName() !== $definition->fileName
                    || $template->getMimeType() !== $definition->mimeType
                    || $template->getSize() !== $size
                ) {
                    $template->replaceFile(
                        $definition->fileName,
                        $definition->mimeType,
                        $size,
                        $definition->storagePath,
                    );
                    $changed = true;
                }
                if (!$template->isActive()) {
                    $template->activate();
                    $changed = true;
                }
                if ($changed) {
                    $this->repository->save($template);
                }
            }

            $this->deactivateSiblings($template);
            $results[] = ['template' => $template, 'created' => $created];
        }

        return $results;
    }

    private function findByStoragePath(string $storagePath): ?DocumentTemplate
    {
        foreach ($this->repository->findAll() as $template) {
            if ($template->getStoragePath() === $storagePath) {
                return $template;
            }
        }

        return null;
    }

    private function deactivateSiblings(DocumentTemplate $template): void
    {
        $siblings = $this->repository->deactivateOthers(
            $template->getDocumentType()->value,
            $template->getId(),
        );

        foreach ($siblings as $sibling) {
            $this->repository->save($sibling);
        }
    }
}
