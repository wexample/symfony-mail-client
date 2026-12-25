<?php

namespace Wexample\SymfonyMailClient\Service;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Class\MailSortResult;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Entity\MailLabel;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLabel;
use Wexample\SymfonyMailClient\Entity\MailRule;
use Wexample\SymfonyMailClient\Helper\MailFolderLabelHelper;
use Wexample\SymfonyMailClient\Helper\MailRuleHelper;
use Wexample\SymfonyMailClient\Repository\MailLabelRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageLabelRepository;
use Wexample\SymfonyMailClient\Repository\MailRuleRepository;

/**
 * Sorts an owner's mails: each gets the labels of the folders it was found
 * in (MailFolderLabelHelper), then those of the rules it meets — a rule
 * holding unless every account the mail came through is one it excludes —,
 * read when a rule marks it, in the trash when one throws it there. The
 * mails not sorted yet by default; all of them again with `$all`, the
 * labels the rules put taken back first — those of folders and of its owner
 * stay. Deletes nothing.
 */
final readonly class MailSortService
{
    /** Mails read, sorted and let go at once. */
    public const int CHUNK = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailRuleRepository $ruleRepository,
        private MailLabelRepository $labelRepository,
        private MailMessageLabelRepository $messageLabelRepository,
    ) {
    }

    /**
     * @param callable(MailSortResult): void|null $onChunk
     */
    public function sort(UserEntityInterface $owner, bool $all = false, bool $dryRun = false, ?callable $onChunk = null): MailSortResult
    {
        $result = new MailSortResult();
        $connection = $this->entityManager->getConnection();
        $ownerId = (string) $owner->getId();
        // An import or a sync before it may have let the owner go: a label made for that instance
        // would be refused when saved, so the one the entity manager holds is taken.
        $owner = $this->entityManager->getReference($owner::class, Uuid::fromString($ownerId));
        $rules = $this->readRules($owner);
        $labels = [];

        foreach ($this->labelRepository->findOfOwner($owner) as $label) {
            $labels[$label->getPath()] = (string) $label->getId();
        }

        if ($all && ! $dryRun) {
            $connection->executeStatement(
                'DELETE FROM mail_message_label WHERE origin = ? AND message_id IN (SELECT id FROM mail_message WHERE owner_id = ?)',
                [MailMessageLabel::ORIGIN_RULE, $ownerId],
            );
        }

        $lastId = '00000000-0000-0000-0000-000000000000';
        $now = new DateTimeImmutable();

        while (true) {
            $rows = $connection->fetchAllAssociative(
                'SELECT id, subject, mail_from, mail_to, cc, text FROM mail_message WHERE owner_id = ? AND id > ?'.($all ? '' : ' AND sorted_at IS NULL').' ORDER BY id LIMIT '.self::CHUNK,
                [$ownerId, $lastId],
            );

            if ([] === $rows) {
                break;
            }

            $ids = array_column($rows, 'id');
            $lastId = end($ids);
            $places = $this->readPlaces($ids);
            $existing = $this->readLabels($ids);
            /** @var list<array{0: string, 1: bool, 2: bool, 3: string, 4: string}> $stamps What marks each mail of the chunk as sorted */
            $stamps = [];

            foreach ($rows as $row) {
                $id = $row['id'];
                $mail = [
                    'subject' => $row['subject'],
                    'from' => null === $row['mail_from'] ? null : json_decode($row['mail_from'], true),
                    'to' => json_decode($row['mail_to'], true) ?: [],
                    'cc' => json_decode($row['cc'], true) ?: [],
                    'text' => $row['text'],
                ];
                $addresses = array_values(array_filter($places[$id]['addresses'] ?? [], static fn (string $address): bool => ! str_starts_with($address, MailAccount::ARCHIVE_PREFIX)));
                /** @var array<string, array{origin: string, rule: ?string}> $put */
                $put = [];
                $markRead = false;
                $trash = false;

                foreach ($places[$id]['folders'] ?? [] as $folder) {
                    if (null !== $path = MailFolderLabelHelper::labelOf($folder)) {
                        $put[$path] ??= ['origin' => MailMessageLabel::ORIGIN_FOLDER, 'rule' => null];
                    }
                }

                foreach ($rules as $rule) {
                    // Excluded only when every account it came through is.
                    if ([] !== $addresses && [] === array_diff($addresses, $rule['excluded'])) {
                        continue;
                    }

                    if (! MailRuleHelper::matches($rule['match'], $rule['conditions'], $mail)) {
                        continue;
                    }

                    if (null !== $rule['label']) {
                        $put[$rule['label']] ??= ['origin' => MailMessageLabel::ORIGIN_RULE, 'rule' => $rule['id']];
                    }

                    $markRead = $markRead || $rule['markRead'];
                    $trash = $trash || $rule['trash'];
                }

                ++$result->sorted;
                $markRead && ++$result->markedRead;
                $trash && ++$result->trashed;

                foreach (array_keys($put) as $path) {
                    $result->labelled[$path] = ($result->labelled[$path] ?? 0) + 1;
                }

                [] !== $put && ++$result->withLabel;

                if ([] === $put && ! $trash) {
                    ++$result->unsorted;
                }

                if ($dryRun) {
                    continue;
                }

                $message = $this->entityManager->getReference(MailMessage::class, Uuid::fromString($id));

                foreach ($put as $path => $how) {
                    $labelId = $labels[$path] ??= $this->createLabel($owner, $path);

                    if (isset($existing[$id][$labelId])) {
                        continue;
                    }

                    $this->entityManager->persist($this->messageLabelRepository->createNewMailMessageLabel(
                        $message,
                        $this->entityManager->getReference(MailLabel::class, Uuid::fromString($labelId)),
                        $how['origin'],
                        null === $how['rule'] ? null : $this->entityManager->getReference(MailRule::class, Uuid::fromString($how['rule'])),
                    ));
                }

                $stamps[] = [$now->format('Y-m-d H:i:s'), $markRead, $trash, $now->format('Y-m-d H:i:s'), $id];
            }

            if (! $dryRun) {
                $this->entityManager->flush();

                // Stamped once its labels are saved: a mail whose labels were refused stays to be
                // sorted, and the next sort picks it up.
                foreach ($stamps as $stamp) {
                    $connection->executeStatement(
                        'UPDATE mail_message SET sorted_at = ?, seen = seen OR ?, trashed_at = CASE WHEN ? THEN COALESCE(trashed_at, ?) ELSE trashed_at END WHERE id = ?',
                        $stamp,
                        [ParameterType::STRING, ParameterType::BOOLEAN, ParameterType::BOOLEAN, ParameterType::STRING, ParameterType::STRING],
                    );
                }

                $this->entityManager->clear();
                $owner = $this->entityManager->getReference($owner::class, Uuid::fromString($ownerId));
            }

            if (null !== $onChunk) {
                $onChunk($result);
            }
        }

        arsort($result->labelled);

        return $result;
    }

    /**
     * The owner's enabled rules, ready to be met: in their order, their
     * label's path, their exclusions in lower case.
     *
     * @return list<array{id: string, match: string, conditions: list<array>, label: ?string, markRead: bool, trash: bool, excluded: list<string>}>
     */
    private function readRules(UserEntityInterface $owner): array
    {
        return array_values(array_map(static fn (MailRule $rule): array => [
            'id' => (string) $rule->getId(),
            'match' => $rule->getMatch(),
            'conditions' => $rule->getConditions(),
            'label' => $rule->getLabel()?->getPath(),
            'markRead' => $rule->isMarkRead(),
            'trash' => $rule->isTrash(),
            'excluded' => array_map('mb_strtolower', $rule->getExcludedAddresses()),
        ], array_filter($this->ruleRepository->findOfOwner($owner), static fn (MailRule $rule): bool => $rule->isEnabled())));
    }

    /**
     * Where each mail was found: its folders' paths, its accounts' addresses.
     *
     * @param list<string> $ids
     *
     * @return array<string, array{folders: list<string>, addresses: list<string>}>
     */
    private function readPlaces(array $ids): array
    {
        $places = [];

        foreach ($this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT l.message_id, f.path, a.address FROM mail_message_location l JOIN mail_folder f ON f.id = l.folder_id JOIN mail_account a ON a.id = f.account_id WHERE l.message_id IN (?)',
            [$ids],
            [ArrayParameterType::STRING],
        ) as $row) {
            $places[$row['message_id']]['folders'][] = $row['path'];
            $places[$row['message_id']]['addresses'][] = mb_strtolower($row['address']);
        }

        return $places;
    }

    /**
     * The labels each mail already wears, by label id.
     *
     * @param list<string> $ids
     *
     * @return array<string, array<string, true>>
     */
    private function readLabels(array $ids): array
    {
        $labels = [];

        foreach ($this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT message_id, label_id FROM mail_message_label WHERE message_id IN (?)',
            [$ids],
            [ArrayParameterType::STRING],
        ) as $row) {
            $labels[$row['message_id']][$row['label_id']] = true;
        }

        return $labels;
    }

    private function createLabel(UserEntityInterface $owner, string $path): string
    {
        $label = $this->labelRepository->createNewMailLabel($owner, $path);
        $this->entityManager->persist($label);
        $this->entityManager->flush();

        return (string) $label->getId();
    }
}
