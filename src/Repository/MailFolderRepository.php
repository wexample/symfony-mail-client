<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Entity\MailFolder;

/**
 * @method MailFolder saveNewMailFolder(MailAccount $account, string $path)
 */
class MailFolderRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailFolder::class;
    }

    public function createNewMailFolder(MailAccount $account, string $path): MailFolder
    {
        return new MailFolder($account, $path);
    }
}
