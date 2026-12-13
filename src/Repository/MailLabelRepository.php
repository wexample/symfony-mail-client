<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailLabel;

/**
 * @method MailLabel saveNewMailLabel(UserEntityInterface $owner, string $path)
 */
class MailLabelRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailLabel::class;
    }

    public function createNewMailLabel(UserEntityInterface $owner, string $path): MailLabel
    {
        return new MailLabel($owner, $path);
    }

    /** @return list<MailLabel> An owner's labels, by path */
    public function findOfOwner(UserEntityInterface $owner): array
    {
        return $this->findBy(['owner' => $owner], ['path' => self::SORT_ASC]);
    }
}
