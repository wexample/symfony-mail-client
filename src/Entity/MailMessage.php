<?php

namespace Wexample\SymfonyMailClient\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Repository\MailMessageRepository;

/**
 * A mail, its owner's, whatever account brought it: one row however many
 * accounts or folders it was found in (MailMessageLocation), recognized by
 * its fingerprint — its Message-ID, or the hash of its source when it has
 * none. What is read and searched is here; its source, as it arrived, apart
 * (MailMessageSource).
 */
#[ORM\Entity(repositoryClass: MailMessageRepository::class)]
#[ORM\Table(name: 'mail_message')]
#[ORM\UniqueConstraint(name: 'mail_message_owner_fingerprint', columns: ['owner_id', 'fingerprint'])]
#[ORM\Index(name: 'mail_message_owner_date', columns: ['owner_id', 'date'])]
#[ORM\Index(name: 'mail_message_owner_sorted', columns: ['owner_id', 'sorted_at'])]
class MailMessage extends AbstractEntity
{
    #[ORM\ManyToOne(targetEntity: UserEntityInterface::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false, onDelete: 'CASCADE')]
    private UserEntityInterface $owner;

    /** `mid:<message-id>`, or `sha256:<hash of the source>`. */
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $fingerprint;

    /** Its Message-ID header, without the angle brackets: not a key of this base, hence its name. */
    #[ORM\Column(name: 'internet_message_id', type: Types::STRING, length: 998, nullable: true)]
    private ?string $messageId = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $subject = null;

    /** @var array{email: string, name: string}|null */
    #[ORM\Column(name: 'mail_from', type: Types::JSON, nullable: true)]
    private ?array $from = null;

    /** @var list<array{email: string, name: string}> */
    #[ORM\Column(name: 'mail_to', type: Types::JSON)]
    private array $to = [];

    /** @var list<array{email: string, name: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $cc = [];

    /** @var list<array{email: string, name: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $bcc = [];

    /** @var array{email: string, name: string}|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $replyTo = null;

    /** The date it says it was written. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $date = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $text = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $html = null;

    /** The Message-IDs it answers (In-Reply-To), then those of its thread (References). @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $inReplyTo = [];

    /** @var list<string> */
    #[ORM\Column(name: 'mail_references', type: Types::JSON)]
    private array $references = [];

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $attachmentCount = 0;

    /** Its size in bytes, as its server said. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $size = null;

    /** Read, here. Set from the server's \Seen when it is first imported. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $seen = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $dateImported;

    /** Put in the trash — by a rule or its owner —, kept until the trash is emptied; null, not there. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $trashedAt = null;

    /** When the rules last went over it; null, not yet: what a sort picks up. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $sortedAt = null;

    public function __construct(UserEntityInterface $owner, string $fingerprint)
    {
        parent::__construct();

        $this->owner = $owner;
        $this->fingerprint = $fingerprint;
        $this->dateImported = new DateTimeImmutable();
    }

    public function getOwner(): UserEntityInterface
    {
        return $this->owner;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function getMessageId(): ?string
    {
        return $this->messageId;
    }

    public function setMessageId(?string $messageId): static
    {
        $this->messageId = $messageId;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    /** @return array{email: string, name: string}|null */
    public function getFrom(): ?array
    {
        return $this->from;
    }

    /** @param array{email: string, name: string}|null $from */
    public function setFrom(?array $from): static
    {
        $this->from = $from;

        return $this;
    }

    /** @return list<array{email: string, name: string}> */
    public function getTo(): array
    {
        return $this->to;
    }

    /** @param list<array{email: string, name: string}> $to */
    public function setTo(array $to): static
    {
        $this->to = $to;

        return $this;
    }

    /** @return list<array{email: string, name: string}> */
    public function getCc(): array
    {
        return $this->cc;
    }

    /** @param list<array{email: string, name: string}> $cc */
    public function setCc(array $cc): static
    {
        $this->cc = $cc;

        return $this;
    }

    /** @return list<array{email: string, name: string}> */
    public function getBcc(): array
    {
        return $this->bcc;
    }

    /** @param list<array{email: string, name: string}> $bcc */
    public function setBcc(array $bcc): static
    {
        $this->bcc = $bcc;

        return $this;
    }

    /** @return array{email: string, name: string}|null */
    public function getReplyTo(): ?array
    {
        return $this->replyTo;
    }

    /** @param array{email: string, name: string}|null $replyTo */
    public function setReplyTo(?array $replyTo): static
    {
        $this->replyTo = $replyTo;

        return $this;
    }

    public function getDate(): ?DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(?DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function setText(?string $text): static
    {
        $this->text = $text;

        return $this;
    }

    public function getHtml(): ?string
    {
        return $this->html;
    }

    public function setHtml(?string $html): static
    {
        $this->html = $html;

        return $this;
    }

    /** @return list<string> */
    public function getInReplyTo(): array
    {
        return $this->inReplyTo;
    }

    /** @param list<string> $inReplyTo */
    public function setInReplyTo(array $inReplyTo): static
    {
        $this->inReplyTo = $inReplyTo;

        return $this;
    }

    /** @return list<string> */
    public function getReferences(): array
    {
        return $this->references;
    }

    /** @param list<string> $references */
    public function setReferences(array $references): static
    {
        $this->references = $references;

        return $this;
    }

    public function getAttachmentCount(): int
    {
        return $this->attachmentCount;
    }

    public function setAttachmentCount(int $attachmentCount): static
    {
        $this->attachmentCount = $attachmentCount;

        return $this;
    }

    public function getSize(): ?int
    {
        return $this->size;
    }

    public function setSize(?int $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function isSeen(): bool
    {
        return $this->seen;
    }

    public function setSeen(bool $seen): static
    {
        $this->seen = $seen;

        return $this;
    }

    public function getDateImported(): DateTimeImmutable
    {
        return $this->dateImported;
    }

    public function getTrashedAt(): ?DateTimeImmutable
    {
        return $this->trashedAt;
    }

    public function isTrashed(): bool
    {
        return null !== $this->trashedAt;
    }

    public function setTrashedAt(?DateTimeImmutable $trashedAt): static
    {
        $this->trashedAt = $trashedAt;

        return $this;
    }

    public function getSortedAt(): ?DateTimeImmutable
    {
        return $this->sortedAt;
    }

    public function setSortedAt(?DateTimeImmutable $sortedAt): static
    {
        $this->sortedAt = $sortedAt;

        return $this;
    }
}
