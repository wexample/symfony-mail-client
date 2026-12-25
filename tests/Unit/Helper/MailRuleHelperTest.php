<?php

declare(strict_types=1);

namespace Wexample\SymfonyMailClient\Tests\Unit\Helper;

use PHPUnit\Framework\TestCase;
use Wexample\SymfonyMailClient\Entity\MailRule;
use Wexample\SymfonyMailClient\Helper\MailRuleHelper;

/**
 * A rule's conditions met by a mail as Thunderbird meets them: an address
 * is compared by its name and by its address, each on its own.
 */
class MailRuleHelperTest extends TestCase
{
    /** A mail from a named sender to two recipients, one of them named; no copy. */
    private const array MAIL = [
        'subject' => 'Votre commande',
        'from' => ['email' => 'John@Corp.com', 'name' => 'John Doe'],
        'to' => [['email' => 'ada@example.org', 'name' => ''], ['email' => 'bob@example.org', 'name' => 'Bob']],
        'cc' => [],
        'text' => 'Bonjour, votre commande est partie.',
    ];

    public function testAnAddressIsWhatItsNameOrItsAddressIs(): void
    {
        $this->assertTrue($this->holds('from', 'is', 'john@corp.com'));
        $this->assertTrue($this->holds('from', 'is', 'john doe'));
        // One recipient among several is enough.
        $this->assertTrue($this->holds('to', 'is', 'bob@example.org'));
        $this->assertTrue($this->holds('all addresses', 'is', 'ada@example.org'));
        $this->assertFalse($this->holds('from', 'is', 'john'));
        $this->assertFalse($this->holds('cc', 'is', 'bob@example.org'));
    }

    public function testAnAddressBeginsAndEndsAsItsNameOrItsAddressDoes(): void
    {
        $this->assertTrue($this->holds('from', 'ends with', '@corp.com'));
        $this->assertTrue($this->holds('from', 'begins with', 'john@'));
        $this->assertTrue($this->holds('from', 'ends with', 'Doe'));
        $this->assertTrue($this->holds('to or cc', 'ends with', '@example.org'));
        $this->assertFalse($this->holds('from', 'ends with', '@example.org'));
        $this->assertFalse($this->holds('from', 'begins with', 'doe'));
    }

    public function testAnAddressIsNotAValueWhenNeitherItsNameNorItsAddressIs(): void
    {
        // The sender is that address: a rule throwing away what is not from it lets the mail be.
        $this->assertFalse($this->holds('from', "isn't", 'john@corp.com'));
        $this->assertFalse($this->holds('from', "isn't", 'John Doe'));
        $this->assertFalse($this->holds('to', "isn't", 'bob@example.org'));
        $this->assertTrue($this->holds('from', "isn't", 'boss@corp.com'));
        // No address at all is none of them.
        $this->assertTrue($this->holds('cc', "isn't", 'boss@corp.com'));
    }

    public function testContainsReadsTheAddressAsWritten(): void
    {
        $this->assertTrue($this->holds('from', 'contains', 'doe <john@'));
        $this->assertTrue($this->holds('to', 'contains', 'example.org'));
        $this->assertFalse($this->holds('from', "doesn't contain", 'corp.com'));
        $this->assertTrue($this->holds('from', "doesn't contain", 'example.org'));
    }

    public function testATextIsComparedWhole(): void
    {
        $this->assertTrue($this->holds('subject', 'is', 'votre commande'));
        $this->assertTrue($this->holds('subject', 'begins with', 'Votre'));
        $this->assertTrue($this->holds('body', 'ends with', 'partie.'));
        $this->assertTrue($this->holds('subject', "isn't", 'commande'));
        $this->assertFalse($this->holds('subject', 'is', 'commande'));
    }

    public function testARuleLeftWithNoConditionHoldsForNoMail(): void
    {
        $this->assertFalse(MailRuleHelper::matches(MailRule::MATCH_ALL, [], self::MAIL));
        $this->assertFalse(MailRuleHelper::matches(MailRule::MATCH_ANY, [], self::MAIL));
    }

    private function holds(string $field, string $operator, string $value): bool
    {
        return MailRuleHelper::holds(['field' => $field, 'operator' => $operator, 'value' => $value], self::MAIL);
    }
}
