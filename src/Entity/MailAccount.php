<?php

namespace Wexample\SymfonyMailClient\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Repository\MailAccountRepository;
use Wexample\SymfonyWallet\Entity\AbstractCredential;

/**
 * Where an owner's mails come from, not where they are kept — they land in
 * the owner's messages, whatever the account: a mailbox on a server, opened
 * with its credential (symfony-wallet, the `credential_type`; the app's
 * class given by `resolve_target_entities`), or an archive imported once —
 * an .eml directory, a Thunderbird profile —, which has none and is never
 * synced. The credential gone, the account and what it brought stay.
 */
#[ORM\Entity(repositoryClass: MailAccountRepository::class)]
#[ORM\Table(name: 'mail_account')]
class MailAccount extends AbstractEntity
{
    /** What an archive's address starts with: `archive:master`. */
    final public const string ARCHIVE_PREFIX = 'archive:';

    #[ORM\ManyToOne(targetEntity: UserEntityInterface::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false, onDelete: 'CASCADE')]
    private UserEntityInterface $owner;

    #[ORM\ManyToOne(targetEntity: AbstractCredential::class)]
    #[ORM\JoinColumn(name: 'credential_id', unique: true, nullable: true, onDelete: 'SET NULL')]
    private ?AbstractCredential $credential;

    /** The address it receives at, as its credential said when it was added. */
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $address;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $dateCreated;

    /** Its last sync, whatever folder; null until its first. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $syncedAt = null;

    /** An archive has no credential: its address names it, `archive:master`. */
    public function __construct(UserEntityInterface $owner, ?AbstractCredential $credential, string $address)
    {
        parent::__construct();

        $this->owner = $owner;
        $this->credential = $credential;
        $this->address = $address;
        $this->dateCreated = new DateTimeImmutable();
    }

    public function getOwner(): UserEntityInterface
    {
        return $this->owner;
    }

    public function getCredential(): ?AbstractCredential
    {
        return $this->credential;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    /** An archive imported once, not a mailbox read on a server. */
    public function isArchive(): bool
    {
        return str_starts_with($this->address, self::ARCHIVE_PREFIX);
    }

    public function getDateCreated(): DateTimeImmutable
    {
        return $this->dateCreated;
    }

    public function getSyncedAt(): ?DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function markSynced(): static
    {
        $this->syncedAt = new DateTimeImmutable();

        return $this;
    }
}
