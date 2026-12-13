<?php

namespace Wexample\SymfonyMailClient\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyMailClient\Repository\MailMessageSourceRepository;

/**
 * A mail as it arrived — its headers and its body, attachments included —,
 * kept apart from what is read of it so that listing messages never loads
 * it. Bytes, not text: a mail need not be UTF-8.
 */
#[ORM\Entity(repositoryClass: MailMessageSourceRepository::class)]
#[ORM\Table(name: 'mail_message_source')]
class MailMessageSource extends AbstractEntity
{
    #[ORM\OneToOne(targetEntity: MailMessage::class)]
    #[ORM\JoinColumn(name: 'message_id', unique: true, nullable: false, onDelete: 'CASCADE')]
    private MailMessage $message;

    /** @var resource|string */
    #[ORM\Column(type: Types::BLOB)]
    private mixed $raw;

    public function __construct(MailMessage $message, string $raw)
    {
        parent::__construct();

        $this->message = $message;
        $this->raw = $raw;
    }

    public function getMessage(): MailMessage
    {
        return $this->message;
    }

    public function getRaw(): string
    {
        return is_resource($this->raw) ? (string) stream_get_contents($this->raw, -1, 0) : (string) $this->raw;
    }
}
