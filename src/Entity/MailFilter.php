<?php

namespace Wexample\SymfonyMailClient\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Repository\MailFilterRepository;

/**
 * A sorting rule its owner wrote elsewhere — a Thunderbird filter —, kept as
 * written (`raw`) and as read: its conditions, whether one or all must hold,
 * what it does — put in a folder, mark read, throw away. Nothing applies it
 * yet: it is what sorting the mails here starts from.
 */
#[ORM\Entity(repositoryClass: MailFilterRepository::class)]
#[ORM\Table(name: 'mail_filter')]
#[ORM\Index(name: 'mail_filter_owner_source', columns: ['owner_id', 'source'])]
class MailFilter extends AbstractEntity
{
    final public const string MATCH_ANY = 'any';
    final public const string MATCH_ALL = 'all';

    #[ORM\ManyToOne(targetEntity: UserEntityInterface::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false, onDelete: 'CASCADE')]
    private UserEntityInterface $owner;

    /** Where it was read: `thunderbird/ImapMail/imap.gmail.com`. Imported again, a source's rules are replaced. */
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $source;

    /** The address whose mails it sorted; null, unknown. */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $address;

    /** Its place among its source's rules: they ran in order. */
    #[ORM\Column(type: Types::INTEGER)]
    private int $position;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $name;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $enabled;

    /** `any` of its conditions, or `all` of them. */
    #[ORM\Column(name: 'match_mode', type: Types::STRING, length: 8)]
    private string $match;

    /** @var list<array{field: string, operator: string, value: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $conditions;

    /** @var list<array{type: string, value: ?string, folder: ?string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $actions;

    /** The rule as its source wrote it. */
    #[ORM\Column(type: Types::TEXT)]
    private string $raw;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $dateImported;

    /**
     * @param list<array{field: string, operator: string, value: string}> $conditions
     * @param list<array{type: string, value: ?string, folder: ?string}> $actions
     */
    public function __construct(
        UserEntityInterface $owner,
        string $source,
        ?string $address,
        int $position,
        string $name,
        bool $enabled,
        string $match,
        array $conditions,
        array $actions,
        string $raw,
    ) {
        parent::__construct();

        $this->owner = $owner;
        $this->source = $source;
        $this->address = $address;
        $this->position = $position;
        $this->name = $name;
        $this->enabled = $enabled;
        $this->match = $match;
        $this->conditions = $conditions;
        $this->actions = $actions;
        $this->raw = $raw;
        $this->dateImported = new DateTimeImmutable();
    }

    public function getOwner(): UserEntityInterface
    {
        return $this->owner;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getMatch(): string
    {
        return $this->match;
    }

    /** @return list<array{field: string, operator: string, value: string}> */
    public function getConditions(): array
    {
        return $this->conditions;
    }

    /** @return list<array{type: string, value: ?string, folder: ?string}> */
    public function getActions(): array
    {
        return $this->actions;
    }

    public function getRaw(): string
    {
        return $this->raw;
    }

    public function getDateImported(): DateTimeImmutable
    {
        return $this->dateImported;
    }
}
