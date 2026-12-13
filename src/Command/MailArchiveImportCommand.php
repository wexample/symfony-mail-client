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
use Wexample\SymfonyMailClient\Class\MailSyncResult;
use Wexample\SymfonyMailClient\Service\MailArchiveImportService;
use Wexample\SymfonyMailClient\Service\MailSortService;

/**
 * Brings in the mails kept on disk — a directory of .eml, a Thunderbird
 * profile's Local Folders — as an archive account of their owner. Reads
 * only; imported twice, an archive adds nothing. What it brought is sorted.
 */
#[AsCommand(
    name: 'mail-client:import:archive',
    description: 'Import the mails of a directory of .eml, or of a Thunderbird profile\'s Local Folders, read only',
)]
final class MailArchiveImportCommand extends Command
{
    public const string FORMAT_EML = 'eml';
    public const string FORMAT_MBOX = 'mbox';

    /** Left out of a profile by default, as `wex .mail/archive` leaves them. */
    public const array MBOX_EXCLUDE = ['Trash', 'SPAM', 'CODES', 'Unsent Messages'];

    public function __construct(
        private readonly MailArchiveImportService $importService,
        private readonly MailSortService $sortService,
        private readonly UserProviderInterface $userProvider,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('format', InputArgument::REQUIRED, 'eml: a directory of .eml files; mbox: a profile\'s Local Folders')
            ->addArgument('directory', InputArgument::REQUIRED, 'The directory read')
            ->addArgument('owner', InputArgument::REQUIRED, 'The account the mails are its: its identifier')
            ->addArgument('name', InputArgument::REQUIRED, 'The archive\'s name: its account is `archive:<name>`')
            ->addOption('strip', null, InputOption::VALUE_REQUIRED, 'eml: leading directories left out of the folders — 1 for `<year>/<folder>`', '0')
            ->addOption('exclude', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Folders left out; mbox, by default: '.implode(', ', self::MBOX_EXCLUDE))
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count what would be imported, write nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $owner = $this->userProvider->loadUserByIdentifier((string) $input->getArgument('owner'));

        if (! $owner instanceof UserEntityInterface) {
            $io->error('The owner is not an account of this application.');

            return Command::FAILURE;
        }

        $format = (string) $input->getArgument('format');
        $directory = (string) $input->getArgument('directory');
        $name = (string) $input->getArgument('name');
        $dryRun = (bool) $input->getOption('dry-run');
        $exclude = $input->getOption('exclude');
        $progress = static fn (MailSyncResult $result) => $io->writeln(sprintf('  %d read, %d new…', $result->fetched, $result->created));

        $result = match ($format) {
            self::FORMAT_EML => $this->importService->importEml($owner, $name, $directory, (int) $input->getOption('strip'), $exclude, $dryRun, $progress),
            self::FORMAT_MBOX => $this->importService->importMbox($owner, $name, $directory, [] === $exclude ? self::MBOX_EXCLUDE : $exclude, $dryRun, $progress),
            default => null,
        };

        if (null === $result) {
            $io->error('The format is eml or mbox.');

            return Command::FAILURE;
        }

        foreach ($result->warnings as $warning) {
            $io->warning($warning);
        }

        $io->success($dryRun
            ? sprintf('%d mails would be read: %d new (%s), %d already here or twice in it; %d left out as removed.', $result->fetched, $result->created, round($result->bytes / 1048576).' MB', $result->known, $result->skipped)
            : sprintf('%d mails read: %d new, %d already here; %d left out as removed.', $result->fetched, $result->created, $result->known, $result->skipped));

        if (! $dryRun && $result->created > 0) {
            $sorted = $this->sortService->sort($owner);
            $io->writeln(sprintf('%d new mails sorted: %d labelled, %d left to sort by hand.', $sorted->sorted, $sorted->withLabel, $sorted->unsorted));
        }

        return Command::SUCCESS;
    }
}
