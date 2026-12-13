<?php

namespace Wexample\SymfonyMailClient\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Repository\MailLabelRepository;

/**
 * What a mail is about, its owner's: `PERSO/SANTE`, `WEX/TPA`. A mail wears
 * as many as it needs, whatever account brought it — the folders of
 * elsewhere become labels here. Its parents are read in its path.
 */
#[ORM\Entity(repositoryClass: MailLabelRepository::class)]
#[ORM\Table(name: 'mail_label')]
#[ORM\UniqueConstraint(name: 'mail_label_owner_path', columns: ['owner_id', 'path'])]
class MailLabel extends AbstractEntity
{
    final public const string SEPARATOR = '/';

    #[ORM\ManyToOne(targetEntity: UserEntityInterface::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false, onDelete: 'CASCADE')]
    private UserEntityInterface $owner;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $path;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $dateCreated;

    public function __construct(UserEntityInterface $owner, string $path)
    {
        parent::__construct();

        $this->owner = $owner;
        $this->path = trim($path, self::SEPARATOR);
        $this->dateCreated = new DateTimeImmutable();
    }

    public function getOwner(): UserEntityInterface
    {
        return $this->owner;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    /** Its own name, its parents left out: `SANTE` of `PERSO/SANTE`. */
    public function getName(): string
    {
        $parts = explode(self::SEPARATOR, $this->path);

        return end($parts);
    }

    public function getParentPath(): ?string
    {
        $position = strrpos($this->path, self::SEPARATOR);

        return false === $position ? null : substr($this->path, 0, $position);
    }

    public function getDateCreated(): DateTimeImmutable
    {
        return $this->dateCreated;
    }
}
