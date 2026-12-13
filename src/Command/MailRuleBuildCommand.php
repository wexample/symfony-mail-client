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
use Wexample\SymfonyMailClient\Service\MailRuleBuilderService;

/**
 * Makes an account's rules from its imported filters: one per thing done,
 * every account at once. Nothing applies them yet. Run again, the rules
 * made from filters are made again; those written here stay.
 */
#[AsCommand(
    name: 'mail-client:rules:build',
    description: 'Make an account\'s sorting rules from its imported filters',
)]
final class MailRuleBuildCommand extends Command
{
    public function __construct(
        private readonly MailRuleBuilderService $builder,
        private readonly UserProviderInterface $userProvider,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('owner', InputArgument::REQUIRED, 'The account whose filters are read: its identifier')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show the rules, write nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $owner = $this->userProvider->loadUserByIdentifier((string) $input->getArgument('owner'));

        if (! $owner instanceof UserEntityInterface) {
            $io->error('The owner is not an account of this application.');

            return Command::FAILURE;
        }

        $plan = $this->builder->plan($owner);

        $io->table(['Rule', 'Does', 'Match', 'Conditions', 'Filters'], array_map(static fn (array $rule): array => [
            $rule['name'],
            implode(' + ', array_filter([
                $rule['trash'] ? 'trash' : null,
                null !== $rule['label'] ? 'label' : null,
                $rule['markRead'] ? 'read' : null,
            ])),
            $rule['match'],
            count($rule['conditions']),
            count($rule['origins']),
        ], $plan));

        if ($input->getOption('dry-run')) {
            $io->note(sprintf('%d rules would be made from %d filters.', count($plan), array_sum(array_map(static fn (array $rule): int => count($rule['origins']), $plan))));

            return Command::SUCCESS;
        }

        $rules = $this->builder->build($owner);
        $io->success(sprintf('%d rules made.', count($rules)));

        return Command::SUCCESS;
    }
}
