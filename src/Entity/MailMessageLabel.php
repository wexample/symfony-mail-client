<?php

namespace Wexample\SymfonyMailClient\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyMailClient\Repository\MailMessageLabelRepository;

/**
 * A label a mail wears, and why: a rule put it (and which), the folder it
 * was found in gave it, or its owner did. Sorting again takes back only
 * what the rules put.
 */
#[ORM\Entity(repositoryClass: MailMessageLabelRepository::class)]
#[ORM\Table(name: 'mail_message_label')]
#[ORM\UniqueConstraint(name: 'mail_message_label_message_label', columns: ['message_id', 'label_id'])]
#[ORM\Index(name: 'mail_message_label_label', columns: ['label_id'])]
class MailMessageLabel extends AbstractEntity
{
    final public const string ORIGIN_RULE = 'rule';
    final public const string ORIGIN_FOLDER = 'folder';
    final public const string ORIGIN_MANUAL = 'manual';

    #[ORM\ManyToOne(targetEntity: MailMessage::class)]
    #[ORM\JoinColumn(name: 'message_id', nullable: false, onDelete: 'CASCADE')]
    private MailMessage $message;

    #[ORM\ManyToOne(targetEntity: MailLabel::class)]
    #[ORM\JoinColumn(name: 'label_id', nullable: false, onDelete: 'CASCADE')]
    private MailLabel $label;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $origin;

    /** The rule that put it, when one did. */
    #[ORM\ManyToOne(targetEntity: MailRule::class)]
    #[ORM\JoinColumn(name: 'rule_id', nullable: true, onDelete: 'SET NULL')]
    private ?MailRule $rule;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $dateCreated;

    public function __construct(MailMessage $message, MailLabel $label, string $origin, ?MailRule $rule = null)
    {
        parent::__construct();

        $this->message = $message;
        $this->label = $label;
        $this->origin = $origin;
        $this->rule = $rule;
        $this->dateCreated = new DateTimeImmutable();
    }

    public function getMessage(): MailMessage
    {
        return $this->message;
    }

    public function getLabel(): MailLabel
    {
        return $this->label;
    }

    public function getOrigin(): string
    {
        return $this->origin;
    }

    public function getRule(): ?MailRule
    {
        return $this->rule;
    }

    public function getDateCreated(): DateTimeImmutable
    {
        return $this->dateCreated;
    }
}
