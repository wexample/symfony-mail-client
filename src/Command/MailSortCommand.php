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
use Wexample\SymfonyMailClient\Class\MailSortResult;
use Wexample\SymfonyMailClient\Service\MailSortService;

/**
 * Sorts an account's mails with its rules and the folders they were found
 * in: those not sorted yet, or all of them again. Deletes nothing.
 */
#[AsCommand(
    name: 'mail-client:sort',
    description: 'Label an account\'s mails with its rules and the folders they were found in',
)]
final class MailSortCommand extends Command
{
    public function __construct(
        private readonly MailSortService $sortService,
        private readonly UserProviderInterface $userProvider,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('owner', InputArgument::REQUIRED, 'The account whose mails are sorted: its identifier')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Sort every mail again, the labels the rules put taken back first')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Say what the sort would do, write nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $owner = $this->userProvider->loadUserByIdentifier((string) $input->getArgument('owner'));

        if (! $owner instanceof UserEntityInterface) {
            $io->error('The owner is not an account of this application.');

            return Command::FAILURE;
        }

        $result = $this->sortService->sort(
            $owner,
            (bool) $input->getOption('all'),
            (bool) $input->getOption('dry-run'),
            static fn (MailSortResult $progress) => $io->writeln(sprintf('  %d sorted…', $progress->sorted)),
        );

        $io->table(['Label', 'Mails'], array_map(null, array_keys($result->labelled), array_values($result->labelled)));
        $io->success(sprintf(
            '%d mails %s: %d labelled, %d marked read, %d in the trash, %d left to sort by hand.',
            $result->sorted,
            $input->getOption('dry-run') ? 'would be sorted' : 'sorted',
            $result->withLabel,
            $result->markedRead,
            $result->trashed,
            $result->unsorted,
        ));

        return Command::SUCCESS;
    }
}
