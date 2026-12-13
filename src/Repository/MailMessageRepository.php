<?php

namespace Wexample\SymfonyMailClient\Repository;

use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Class\MailMessageQuery;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLabel;
use Wexample\SymfonyMailClient\Entity\MailMessageLocation;

/**
 * @method MailMessage saveNewMailMessage(UserEntityInterface $owner, string $fingerprint)
 */
class MailMessageRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailMessage::class;
    }

    public function createNewMailMessage(UserEntityInterface $owner, string $fingerprint): MailMessage
    {
        return new MailMessage($owner, $fingerprint);
    }

    /**
     * An owner's mails a list shows (MailMessageQuery), every account mixed,
     * the newest first.
     *
     * @return list<MailMessage>
     */
    public function findOfOwner(UserEntityInterface $owner, MailMessageQuery $query, int $limit, int $offset = 0): array
    {
        return $this->createOwnerQueryBuilder($owner, $query)
            ->orderBy('message.date', self::SORT_DESC)
            ->addOrderBy('message.dateImported', self::SORT_DESC)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    public function countOfOwner(UserEntityInterface $owner, MailMessageQuery $query = new MailMessageQuery()): int
    {
        return (int) $this->createOwnerQueryBuilder($owner, $query)
            ->select('COUNT(message.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * How many mails each view holds, for a list of views.
     *
     * @return array<string, int>
     */
    public function countViews(UserEntityInterface $owner): array
    {
        $counts = [];

        foreach (MailMessageQuery::VIEWS as $view) {
            $counts[$view] = $this->countOfOwner($owner, new MailMessageQuery($view));
        }

        return $counts;
    }

    /**
     * How many mails, and unread ones, wear each of the owner's labels — the
     * trash left out —, by label id.
     *
     * @return array<string, array{total: int, unread: int}>
     */
    public function countByLabel(UserEntityInterface $owner): array
    {
        $counts = [];

        foreach ($this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT ml.label_id, COUNT(*) AS total, COUNT(*) FILTER (WHERE NOT m.seen) AS unread
             FROM mail_message_label ml JOIN mail_message m ON m.id = ml.message_id
             WHERE m.owner_id = ? AND m.trashed_at IS NULL GROUP BY ml.label_id',
            [(string) $owner->getId()],
        ) as $row) {
            $counts[$row['label_id']] = ['total' => (int) $row['total'], 'unread' => (int) $row['unread']];
        }

        return $counts;
    }

    /**
     * The labels a mail wears, by path.
     *
     * @return list<string>
     */
    public function findLabelPaths(MailMessage $message): array
    {
        return array_column($this->getEntityManager()->createQueryBuilder()
            ->select('label.path')
            ->from(MailMessageLabel::class, 'messageLabel')
            ->join('messageLabel.label', 'label')
            ->andWhere('messageLabel.message = :message')
            ->setParameter('message', $message)
            ->orderBy('label.path')
            ->getQuery()
            ->getArrayResult(), 'path');
    }

    private function createOwnerQueryBuilder(UserEntityInterface $owner, MailMessageQuery $query): QueryBuilder
    {
        $builder = $this->createQueryBuilder('message')
            ->andWhere('message.owner = :owner')
            ->setParameter('owner', $owner);

        if (MailMessageQuery::VIEW_TRASH === $query->view) {
            $builder->andWhere('message.trashedAt IS NOT NULL');
        } else {
            $builder->andWhere('message.trashedAt IS NULL');
        }

        if (MailMessageQuery::VIEW_UNREAD === $query->view) {
            $builder->andWhere('message.seen = false');
        }

        if (MailMessageQuery::VIEW_UNSORTED === $query->view) {
            $builder->andWhere('NOT EXISTS (SELECT 1 FROM '.MailMessageLabel::class.' anyLabel WHERE anyLabel.message = message)');
        }

        if (null !== $query->labelId && Uuid::isValid($query->labelId)) {
            $builder
                ->andWhere('EXISTS (SELECT 1 FROM '.MailMessageLabel::class.' byLabel WHERE byLabel.message = message AND byLabel.label = :label)')
                ->setParameter('label', Uuid::fromString($query->labelId), 'uuid');
        }

        return $builder;
    }

    /** One of the owner's mails; another's is none. */
    public function findOneOfOwner(string $id, UserEntityInterface $owner): ?MailMessage
    {
        return $this->findOneBy(['id' => $id, 'owner' => $owner]);
    }

    /**
     * The addresses a mail was received at: the accounts it was found in.
     *
     * @return list<string>
     */
    public function findAccountAddresses(MailMessage $message): array
    {
        return array_values(array_unique(array_column($this->getEntityManager()->createQueryBuilder()
            ->select('account.address')
            ->from(MailMessageLocation::class, 'location')
            ->join('location.folder', 'folder')
            ->join('folder.account', 'account')
            ->andWhere('location.message = :message')
            ->setParameter('message', $message)
            ->orderBy('account.address')
            ->getQuery()
            ->getArrayResult(), 'address')));
    }
}
