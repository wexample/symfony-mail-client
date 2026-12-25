<?php

declare(strict_types=1);

namespace Wexample\SymfonyMailClient\Tests\Unit\Service;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Wexample\SymfonyMailClient\Entity\MailFilter;
use Wexample\SymfonyMailClient\Helper\MailFolderLabelHelper;
use Wexample\SymfonyMailClient\Helper\ThunderbirdFilterHelper;
use Wexample\SymfonyMailClient\Repository\MailFilterRepository;
use Wexample\SymfonyMailClient\Repository\MailLabelRepository;
use Wexample\SymfonyMailClient\Repository\MailRuleRepository;
use Wexample\SymfonyMailClient\Service\MailRuleBuilderService;
use Wexample\SymfonyMailClient\Tests\Unit\Fixtures\TestUser;

/**
 * The rules an account's Thunderbird filters make, as read from its
 * `msgFilterRules.dat`: a filter filing into a folder labels what it meets
 * as that folder labels the mails found in it.
 */
class MailRuleBuilderServiceTest extends TestCase
{
    /** Three filters of an IMAP account, each moving what a sender writes into a folder. */
    private const string FILTERS = <<<'DAT'
        version="9"
        logging="no"
        name="Clients"
        enabled="yes"
        type="17"
        action="Move to folder"
        actionValue="imap://ada%40example.org@imap.example.org/INBOX/Clients"
        condition="OR (from,contains,@client.example)"
        name="Factures"
        enabled="yes"
        type="17"
        action="Move to folder"
        actionValue="imap://ada%40example.org@imap.example.org/INBOX/Factures%20pay&AOk-es"
        condition="OR (from,contains,@bank.example)"
        name="Publicités"
        enabled="yes"
        type="17"
        action="Move to folder"
        actionValue="imap://ada%40example.org@imap.example.org/Trash"
        condition="OR (from,contains,@shop.example)"
        DAT;

    public function testAFilterFilingIntoAFolderLabelsAsTheFolderDoes(): void
    {
        $labels = array_values(array_filter(array_column($this->plan(self::FILTERS), 'label')));

        // The labels the mails found in those folders get — `INBOX` left out, IMAP's UTF-7 read —, so that a
        // folder is one label and not two; and no label for a trash.
        $this->assertSame(['Clients', 'Factures payées'], $labels);
        $this->assertSame('Clients', MailFolderLabelHelper::labelOf('INBOX/Clients'));
        $this->assertSame('Factures payées', MailFolderLabelHelper::labelOf('INBOX/Factures pay&AOk-es'));
    }

    public function testAFilterFilingIntoTheTrashThrowsAway(): void
    {
        $rules = array_column($this->plan(self::FILTERS), null, 'name');

        $this->assertArrayHasKey(MailRuleBuilderService::NAME_TRASH, $rules);
        $this->assertTrue($rules[MailRuleBuilderService::NAME_TRASH]['trash']);
        $this->assertNull($rules[MailRuleBuilderService::NAME_TRASH]['label']);
        $this->assertSame('@shop.example', $rules[MailRuleBuilderService::NAME_TRASH]['conditions'][0]['value']);
    }

    /**
     * What the builder plans for an owner whose filters are those of a `msgFilterRules.dat`.
     *
     * @return list<array{name: string, label: ?string, markRead: bool, trash: bool, match: string, conditions: list<array>, origins: list<array>}>
     */
    private function plan(string $content): array
    {
        $owner = new TestUser();
        $filters = [];

        foreach (ThunderbirdFilterHelper::parse($content) as $position => $rule) {
            $filters[] = new MailFilter($owner, 'thunderbird/ImapMail/imap.example.org', 'ada@example.org', $position, $rule['name'], $rule['enabled'], $rule['match'], $rule['conditions'], $rule['actions'], $rule['raw']);
        }

        $filterRepository = $this->createStub(MailFilterRepository::class);
        $filterRepository->method('findBy')->willReturn($filters);

        return (new MailRuleBuilderService(
            $this->createStub(EntityManagerInterface::class),
            $filterRepository,
            $this->createStub(MailLabelRepository::class),
            $this->createStub(MailRuleRepository::class),
        ))->plan($owner);
    }
}
