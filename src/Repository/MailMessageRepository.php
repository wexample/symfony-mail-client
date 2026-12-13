<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailMessage;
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
     * An owner's mails, every account mixed, the newest first.
     *
     * @return list<MailMessage>
     */
    public function findLatestOfOwner(UserEntityInterface $owner, int $limit, int $offset = 0): array
    {
        return $this->createQueryBuilder('message')
            ->andWhere('message.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('message.date', self::SORT_DESC)
            ->addOrderBy('message.dateImported', self::SORT_DESC)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    public function countOfOwner(UserEntityInterface $owner): int
    {
        return (int) $this->createQueryBuilder('message')
            ->select('COUNT(message.id)')
            ->andWhere('message.owner = :owner')
            ->setParameter('owner', $owner)
            ->getQuery()
            ->getSingleScalarResult();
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
