<?php

namespace Wexample\SymfonyMailClient\Repository;

use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyMailClient\Entity\MailLabel;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLabel;
use Wexample\SymfonyMailClient\Entity\MailRule;

/**
 * @method MailMessageLabel saveNewMailMessageLabel(MailMessage $message, MailLabel $label, string $origin, ?MailRule $rule = null)
 */
class MailMessageLabelRepository extends AbstractRepository
{
    public static function getEntityClassName(): string
    {
        return MailMessageLabel::class;
    }

    public function createNewMailMessageLabel(MailMessage $message, MailLabel $label, string $origin, ?MailRule $rule = null): MailMessageLabel
    {
        return new MailMessageLabel($message, $label, $origin, $rule);
    }
}
