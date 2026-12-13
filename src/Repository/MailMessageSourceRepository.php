<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageSource;

/**
 * @method MailMessageSource saveNewMailMessageSource(MailMessage $message, string $raw)
 */
class MailMessageSourceRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailMessageSource::class;
    }

    public function createNewMailMessageSource(MailMessage $message, string $raw): MailMessageSource
    {
        return new MailMessageSource($message, $raw);
    }
}
