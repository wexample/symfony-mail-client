<?php

namespace Wexample\SymfonyMailClient\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Repository\MailRuleRepository;

/**
 * How its owner's mails are sorted: when one or all of its conditions hold,
 * it labels the mail, marks it read, or puts it in the trash. It holds for
 * every account but those it excludes — a rule is written once, not once an
 * account. Those made from imported filters say which (`origins`).
 */
#[ORM\Entity(repositoryClass: MailRuleRepository::class)]
#[ORM\Table(name: 'mail_rule')]
#[ORM\Index(name: 'mail_rule_owner_position', columns: ['owner_id', 'position'])]
class MailRule extends AbstractEntity
{
    final public const string MATCH_ANY = MailFilter::MATCH_ANY;
    final public const string MATCH_ALL = MailFilter::MATCH_ALL;

    /** Made from the owner's imported filters: built again with them. */
    final public const string ORIGIN_FILTERS = 'filters';

    #[ORM\ManyToOne(targetEntity: UserEntityInterface::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false, onDelete: 'CASCADE')]
    private UserEntityInterface $owner;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $name;

    /** Its turn among the owner's rules: they run in order. */
    #[ORM\Column(type: Types::INTEGER)]
    private int $position;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $enabled = true;

    #[ORM\Column(name: 'match_mode', type: Types::STRING, length: 8)]
    private string $match;

    /** @var list<array{field: string, operator: string, value: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $conditions;

    /** The label it puts on a mail; none, it does not label. */
    #[ORM\ManyToOne(targetEntity: MailLabel::class)]
    #[ORM\JoinColumn(name: 'label_id', nullable: true, onDelete: 'SET NULL')]
    private ?MailLabel $label;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $markRead;

    /** The mail goes to the trash: unwanted, kept until the trash is emptied. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $trash;

    /** The account addresses it does not hold for; none, it holds for all. @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $excludedAddresses = [];

    /** Where it was made from: `filters`, or null when written here. */
    #[ORM\Column(type: Types::STRING, length: 32, nullable: true)]
    private ?string $origin;

    /** The imported filters it gathers: their source, their name, their address. @var list<array{source: string, name: string, address: ?string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $origins = [];

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $dateCreated;

    /**
     * @param list<array{field: string, operator: string, value: string}> $conditions
     */
    public function __construct(
        UserEntityInterface $owner,
        string $name,
        int $position,
        string $match,
        array $conditions,
        ?MailLabel $label,
        bool $markRead = false,
        bool $trash = false,
        ?string $origin = null,
    ) {
        parent::__construct();

        $this->owner = $owner;
        $this->name = $name;
        $this->position = $position;
        $this->match = $match;
        $this->conditions = $conditions;
        $this->label = $label;
        $this->markRead = $markRead;
        $this->trash = $trash;
        $this->origin = $origin;
        $this->dateCreated = new DateTimeImmutable();
    }

    public function getOwner(): UserEntityInterface
    {
        return $this->owner;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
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

    public function getLabel(): ?MailLabel
    {
        return $this->label;
    }

    public function isMarkRead(): bool
    {
        return $this->markRead;
    }

    public function isTrash(): bool
    {
        return $this->trash;
    }

    /** @return list<string> */
    public function getExcludedAddresses(): array
    {
        return $this->excludedAddresses;
    }

    /** @param list<string> $excludedAddresses */
    public function setExcludedAddresses(array $excludedAddresses): static
    {
        $this->excludedAddresses = array_values(array_unique($excludedAddresses));

        return $this;
    }

    /** Whether it sorts the mails of an account. */
    public function holdsFor(string $address): bool
    {
        return ! in_array(mb_strtolower($address), array_map('mb_strtolower', $this->excludedAddresses), true);
    }

    public function getOrigin(): ?string
    {
        return $this->origin;
    }

    /** @return list<array{source: string, name: string, address: ?string}> */
    public function getOrigins(): array
    {
        return $this->origins;
    }

    /** @param list<array{source: string, name: string, address: ?string}> $origins */
    public function setOrigins(array $origins): static
    {
        $this->origins = $origins;

        return $this;
    }

    public function getDateCreated(): DateTimeImmutable
    {
        return $this->dateCreated;
    }
}
