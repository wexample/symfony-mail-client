<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyWallet\Entity\AbstractCredential;

/**
 * @method MailAccount saveNewMailAccount(UserEntityInterface $owner, ?AbstractCredential $credential, string $address)
 */
class MailAccountRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailAccount::class;
    }

    public function createNewMailAccount(UserEntityInterface $owner, ?AbstractCredential $credential, string $address): MailAccount
    {
        return new MailAccount($owner, $credential, $address);
    }
}
