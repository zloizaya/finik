<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Console;

use App\Module\DocumentTemplate\Application\Service\DefaultDocumentTemplateInstaller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function array_filter;
use function count;
use function sprintf;

#[AsCommand(
    name: 'document-template:install-defaults',
    description: 'Install/activate built-in HTML templates for invoice and act (idempotent)',
)]
final class InstallDefaultDocumentTemplatesCommand extends Command
{
    public function __construct(
        private readonly DefaultDocumentTemplateInstaller $installer,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $results = $this->installer->install();
        $created = count(array_filter(
            $results,
            static fn(array $result): bool => $result['created'],
        ));

        $output->writeln(sprintf(
            'Built-in HTML templates installed: %d created, %d total.',
            $created,
            count($results),
        ));

        return Command::SUCCESS;
    }
}
