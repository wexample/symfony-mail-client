<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailLabel;
use Wexample\SymfonyMailClient\Entity\MailRule;

/**
 * @method MailRule saveNewMailRule(UserEntityInterface $owner, string $name, int $position, string $match, array $conditions, ?MailLabel $label, bool $markRead = false, bool $trash = false, ?string $origin = null)
 */
class MailRuleRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailRule::class;
    }

    /**
     * @param list<array{field: string, operator: string, value: string}> $conditions
     */
    public function createNewMailRule(UserEntityInterface $owner, string $name, int $position, string $match, array $conditions, ?MailLabel $label, bool $markRead = false, bool $trash = false, ?string $origin = null): MailRule
    {
        return new MailRule($owner, $name, $position, $match, $conditions, $label, $markRead, $trash, $origin);
    }

    /** @return list<MailRule> An owner's rules, in the order they run */
    public function findOfOwner(UserEntityInterface $owner): array
    {
        return $this->findBy(['owner' => $owner], ['position' => self::SORT_ASC]);
    }

    /** Those made from imported filters gone, to be made again. */
    public function deleteOfOrigin(UserEntityInterface $owner, string $origin): int
    {
        return $this->createQueryBuilder('rule')
            ->delete()
            ->andWhere('rule.owner = :owner')
            ->andWhere('rule.origin = :origin')
            ->setParameter('owner', $owner)
            ->setParameter('origin', $origin)
            ->getQuery()
            ->execute();
    }
}
