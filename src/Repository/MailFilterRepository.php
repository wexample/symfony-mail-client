<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailFilter;

/**
 * @method MailFilter saveNewMailFilter(UserEntityInterface $owner, string $source, ?string $address, int $position, string $name, bool $enabled, string $match, array $conditions, array $actions, string $raw)
 */
class MailFilterRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailFilter::class;
    }

    /**
     * @param list<array{field: string, operator: string, value: string}> $conditions
     * @param list<array{type: string, value: ?string, folder: ?string}> $actions
     */
    public function createNewMailFilter(
        UserEntityInterface $owner,
        string $source,
        ?string $address,
        int $position,
        string $name,
        bool $enabled,
        string $match,
        array $conditions,
        array $actions,
        string $raw,
    ): MailFilter {
        return new MailFilter($owner, $source, $address, $position, $name, $enabled, $match, $conditions, $actions, $raw);
    }

    /** A source's rules gone, to be read again. */
    public function deleteOfSource(UserEntityInterface $owner, string $source): int
    {
        return $this->createQueryBuilder('filter')
            ->delete()
            ->andWhere('filter.owner = :owner')
            ->andWhere('filter.source = :source')
            ->setParameter('owner', $owner)
            ->setParameter('source', $source)
            ->getQuery()
            ->execute();
    }
}
