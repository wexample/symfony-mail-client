<?php

namespace Wexample\SymfonyMailClient\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyMailClient\Repository\MailFolderRepository;

/**
 * A folder of an account on its server, as far as it was read: its
 * UIDVALIDITY, and the highest UID fetched under it. Sync bookkeeping, not
 * where a message is kept — a message is the owner's, its folders are where
 * it was found (MailMessageLocation).
 */
#[ORM\Entity(repositoryClass: MailFolderRepository::class)]
#[ORM\Table(name: 'mail_folder')]
#[ORM\UniqueConstraint(name: 'mail_folder_account_path', columns: ['account_id', 'path'])]
class MailFolder extends AbstractEntity
{
    #[ORM\ManyToOne(targetEntity: MailAccount::class)]
    #[ORM\JoinColumn(name: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private MailAccount $account;

    /** Its path on the server: `INBOX`, `[Gmail]/Sent Mail`. */
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $path;

    /** What the server numbers its UIDs under; another one, they all changed. */
    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?string $uidValidity = null;

    /** The highest UID fetched: the next sync asks above it. */
    #[ORM\Column(type: Types::BIGINT, options: ['default' => 0])]
    private string $lastUid = '0';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $syncedAt = null;

    public function __construct(MailAccount $account, string $path)
    {
        parent::__construct();

        $this->account = $account;
        $this->path = $path;
    }

    public function getAccount(): MailAccount
    {
        return $this->account;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getUidValidity(): ?int
    {
        return null === $this->uidValidity ? null : (int) $this->uidValidity;
    }

    public function getLastUid(): int
    {
        return (int) $this->lastUid;
    }

    /** The UIDs it held were numbered under another validity: read again from the start. */
    public function resetUidValidity(int $uidValidity): static
    {
        $this->uidValidity = (string) $uidValidity;
        $this->lastUid = '0';

        return $this;
    }

    public function advanceLastUid(int $uid): static
    {
        if ($uid > $this->getLastUid()) {
            $this->lastUid = (string) $uid;
        }

        return $this;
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
