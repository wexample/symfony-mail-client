<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailFolder;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLocation;

/**
 * @method MailMessageLocation saveNewMailMessageLocation(MailMessage $message, MailFolder $folder, int $uid, array $flags)
 */
class MailMessageLocationRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailMessageLocation::class;
    }

    /** @param list<string> $flags */
    public function createNewMailMessageLocation(MailMessage $message, MailFolder $folder, int $uid, array $flags): MailMessageLocation
    {
        return new MailMessageLocation($message, $folder, $uid, $flags);
    }
}
