<?php

namespace Wexample\SymfonyMailClient\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Helper\ThunderbirdFilterHelper;
use Wexample\SymfonyMailClient\Service\ThunderbirdFilterImportService;

/**
 * Imports an account's Thunderbird filters, kept as written and as read;
 * nothing applies them yet. Run again, each source's rules are replaced.
 */
#[AsCommand(
    name: 'mail-client:import:thunderbird-filters',
    description: 'Import the Thunderbird filters under a profile directory, for an account',
)]
final class ThunderbirdFilterImportCommand extends Command
{
    public function __construct(
        private readonly ThunderbirdFilterImportService $importService,
        private readonly UserProviderInterface $userProvider,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('directory', InputArgument::REQUIRED, 'A Thunderbird profile, or a copy of its ImapMail and Mail directories')
            ->addArgument('owner', InputArgument::REQUIRED, 'The account the filters are imported for: its identifier')
            ->addOption('prefs', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A prefs.js telling which address each directory reads; several, the first to tell wins')
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'What the sources are named under', 'thunderbird');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $owner = $this->userProvider->loadUserByIdentifier((string) $input->getArgument('owner'));

        if (! $owner instanceof UserEntityInterface) {
            $io->error('The owner is not an account of this application.');

            return Command::FAILURE;
        }

        $addresses = [];

        foreach ($input->getOption('prefs') as $prefs) {
            $addresses += ThunderbirdFilterHelper::readAccountDirectories((string) file_get_contents($prefs));
        }

        $imported = $this->importService->import($owner, (string) $input->getArgument('directory'), $addresses, (string) $input->getOption('source'));

        $io->table(['Source', 'Address', 'Rules'], array_map(
            static fn (string $source, int $count): array => [$source, $addresses[substr($source, strpos($source, '/') + 1)] ?? '—', $count],
            array_keys($imported),
            $imported,
        ));
        $io->success(sprintf('%d rules imported.', array_sum($imported)));

        return Command::SUCCESS;
    }
}
