<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailMessage;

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
}
