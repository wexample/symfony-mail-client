<?php

declare(strict_types=1);

namespace Wexample\SymfonyMailClient\Tests\Unit\Service;

use Doctrine\ORM\EntityManagerInterface;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Entity\MailFolder;
use Wexample\SymfonyMailClient\Repository\MailAccountRepository;
use Wexample\SymfonyMailClient\Repository\MailFolderRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageLocationRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageSourceRepository;
use Wexample\SymfonyMailClient\Service\MailArchiveImportService;
use Wexample\SymfonyMailClient\Service\MailMessageImportService;
use Wexample\SymfonyMailClient\Tests\Unit\Fixtures\TestUser;

/**
 * Which folders an archive on disk is read as, counted by a dry run: every
 * file is read, nothing is written.
 */
class MailArchiveImportServiceTest extends TestCase
{
    private string $archive;

    /** @var list<string> The folders the import read mails into, in the order it met them */
    private array $folders = [];

    protected function setUp(): void
    {
        $this->archive = sys_get_temp_dir().'/'.uniqid('archive', true);
        mkdir($this->archive);
    }

    protected function tearDown(): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->archive, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->archive);
    }

    public function testAThunderbirdFolderNamedWithADotIsReadLikeAnyOther(): void
    {
        // Local Folders as Thunderbird writes them: a mbox per folder, its index beside it, its subfolders under `<name>.sbd`.
        $this->write('Inbox', $this->mbox('inbox'));
        $this->write('Inbox.msf', '// <!-- <mdb:mork:z v="1.4"/> -->');
        $this->write('amazon.fr', $this->mbox('amazon'));
        $this->write('amazon.fr.msf', '// <!-- <mdb:mork:z v="1.4"/> -->');
        $this->write('amazon.fr.sbd/Commandes', $this->mbox('commandes'));
        $this->write('msgFilterRules.dat', "version=\"9\"\nlogging=\"no\"\n");
        $this->write('filterlog.html', '<!DOCTYPE html><html><body></body></html>');

        $result = $this->service()->importMbox(new TestUser(), 'thunderbird', $this->archive, [], true);

        $this->assertSame(['Inbox', 'amazon.fr', 'amazon.fr/Commandes'], $this->folders);
        $this->assertSame(3, $result->fetched);
    }

    public function testAnEmlLyingAtTheRootOfTheDirectoryIsReadIntoTheInbox(): void
    {
        $this->write('a.eml', $this->eml('a'));
        $this->write('PERSO/b.eml', $this->eml('b'));

        $result = $this->service()->importEml(new TestUser(), 'master', $this->archive, 0, [], true);

        // A file in no directory is in no folder: the inbox, which labels nothing — not a folder named `.`.
        $this->assertSame(['INBOX', 'PERSO'], $this->folders);
        $this->assertSame(2, $result->fetched);
    }

    /** A mail as an .eml file holds it. */
    private function eml(string $name): string
    {
        return 'Message-ID: <'.$name."@example.org>\r\nSubject: ".$name."\r\n\r\nBody.\r\n";
    }

    /** A mbox holding one mail, as Thunderbird's Local Folders start them: on a dated envelope. */
    private function mbox(string $name): string
    {
        return "From - Mon Jan  1 00:00:00 2024\r\nX-Mozilla-Status: 0001\r\n".$this->eml($name);
    }

    private function write(string $relative, string $content): void
    {
        is_dir(dirname($this->archive.'/'.$relative)) || mkdir(dirname($this->archive.'/'.$relative), recursive: true);
        file_put_contents($this->archive.'/'.$relative, $content);
    }

    /** An import into a base that holds nothing yet, the folders it makes noted. */
    private function service(): MailArchiveImportService
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $accountRepository = $this->createStub(MailAccountRepository::class);
        $accountRepository->method('createNewMailAccount')->willReturnCallback(
            static fn (UserEntityInterface $owner, mixed $credential, string $address): MailAccount => new MailAccount($owner, $credential, $address)
        );

        $folderRepository = $this->createStub(MailFolderRepository::class);
        $folderRepository->method('createNewMailFolder')->willReturnCallback(function (MailAccount $account, string $path): MailFolder {
            $this->folders[] = $path;

            return new MailFolder($account, $path);
        });

        return new MailArchiveImportService(
            $entityManager,
            $accountRepository,
            $folderRepository,
            new MailMessageImportService(
                $entityManager,
                $this->createStub(MailMessageRepository::class),
                $this->createStub(MailMessageSourceRepository::class),
                $this->createStub(MailMessageLocationRepository::class),
            ),
        );
    }
}
