<?php

namespace Wexample\SymfonyMailClient\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;
use Wexample\SymfonyMailClient\Class\MailSyncResult;
use Wexample\SymfonyMailClient\Service\MailAccountService;
use Wexample\SymfonyMailClient\Service\MailSortService;
use Wexample\SymfonyMailClient\Service\MailSyncService;

/**
 * Brings home the new mails of a folder of every mailbox account, or of the
 * one named: read only, nothing changed on the servers. Run again, it goes on
 * from where it stopped. What it brought is sorted (MailSortService).
 */
#[AsCommand(
    name: 'mail-client:sync',
    description: 'Fetch the new mails of a folder of the mailbox accounts, read only',
)]
final class MailSyncCommand extends Command
{
    public function __construct(
        private readonly MailAccountService $accountService,
        private readonly MailSyncService $syncService,
        private readonly MailSortService $sortService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('address', InputArgument::OPTIONAL, 'The address of one account; none, every account')
            ->addOption('folder', null, InputOption::VALUE_REQUIRED, 'The folder, as the server names it', 'INBOX')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'At most this many mails per account this time, oldest first')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count what would be fetched, write nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $folder = (string) $input->getOption('folder');
        $limit = null === $input->getOption('limit') ? null : max(1, (int) $input->getOption('limit'));
        $address = $input->getArgument('address');
        $failed = false;

        $accounts = array_values(array_filter(
            $this->accountService->getAccounts(persist: ! $dryRun),
            static fn ($account): bool => null === $address || 0 === strcasecmp($account->getAddress(), (string) $address),
        ));

        if ([] === $accounts) {
            $io->warning('No mailbox account'.(null === $address ? '' : ' '.$address).'.');

            return Command::SUCCESS;
        }

        foreach ($accounts as $account) {
            $io->section($account->getAddress().' — '.$folder);

            try {
                $result = $this->syncService->syncFolder(
                    $account,
                    $folder,
                    $limit,
                    $dryRun,
                    static fn (MailSyncResult $progress) => $io->writeln(sprintf('  %d fetched…', $progress->fetched)),
                );
            } catch (Throwable $e) {
                $io->error($e->getMessage());
                $failed = true;

                continue;
            }

            foreach ($result->warnings as $warning) {
                $io->warning($warning);
            }

            $io->writeln($dryRun
                ? sprintf('%d new on the server%s.', $result->pending, $result->reset ? ' (its UIDs changed: read again from the start)' : '')
                : sprintf('%d fetched: %d new, %d already here; %d left on the server.', $result->fetched, $result->created, $result->known, $result->pending - $result->fetched));
        }

        if (! $dryRun) {
            // What came in, sorted: each owner's mails not sorted yet.
            $owners = [];

            foreach ($accounts as $account) {
                $owners[(string) $account->getOwner()->getId()] = $account->getOwner();
            }

            foreach ($owners as $owner) {
                $sorted = $this->sortService->sort($owner);
                $sorted->sorted > 0 && $io->writeln(sprintf('%d new mails sorted: %d labelled, %d left to sort by hand.', $sorted->sorted, $sorted->withLabel, $sorted->unsorted));
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
