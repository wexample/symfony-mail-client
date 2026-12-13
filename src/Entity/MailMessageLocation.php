<?php

namespace Wexample\SymfonyMailClient\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyMailClient\Repository\MailMessageLocationRepository;

/**
 * Where a message was found: a folder of an account, under a UID, with the
 * server's flags then. A message received at two addresses, or kept in two
 * folders, has two; what is removed from a server is said here, the message
 * itself staying.
 */
#[ORM\Entity(repositoryClass: MailMessageLocationRepository::class)]
#[ORM\Table(name: 'mail_message_location')]
#[ORM\UniqueConstraint(name: 'mail_message_location_folder_uid', columns: ['folder_id', 'uid'])]
class MailMessageLocation extends AbstractEntity
{
    #[ORM\ManyToOne(targetEntity: MailMessage::class)]
    #[ORM\JoinColumn(name: 'message_id', nullable: false, onDelete: 'CASCADE')]
    private MailMessage $message;

    #[ORM\ManyToOne(targetEntity: MailFolder::class)]
    #[ORM\JoinColumn(name: 'folder_id', nullable: false, onDelete: 'CASCADE')]
    private MailFolder $folder;

    #[ORM\Column(type: Types::BIGINT)]
    private string $uid;

    /** The server's flags when it was fetched: `\Seen`, `\Flagged`… @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $flags;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $dateFound;

    /** @param list<string> $flags */
    public function __construct(MailMessage $message, MailFolder $folder, int $uid, array $flags)
    {
        parent::__construct();

        $this->message = $message;
        $this->folder = $folder;
        $this->uid = (string) $uid;
        $this->flags = $flags;
        $this->dateFound = new DateTimeImmutable();
    }

    public function getMessage(): MailMessage
    {
        return $this->message;
    }

    public function getFolder(): MailFolder
    {
        return $this->folder;
    }

    public function getUid(): int
    {
        return (int) $this->uid;
    }

    /** @return list<string> */
    public function getFlags(): array
    {
        return $this->flags;
    }

    public function getDateFound(): DateTimeImmutable
    {
        return $this->dateFound;
    }
}
