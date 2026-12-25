<?php

declare(strict_types=1);

namespace Wexample\SymfonyMailClient\Tests\Unit\Fixtures;

use Doctrine\ORM\Mapping as ORM;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;

/**
 * An account as an application maps it: whose the mails, the labels and the
 * rules are.
 */
#[ORM\Entity]
#[ORM\Table(name: 'test_user')]
class TestUser extends AbstractEntity implements UserEntityInterface
{
}
