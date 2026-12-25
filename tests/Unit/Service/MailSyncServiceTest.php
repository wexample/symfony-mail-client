<?php

declare(strict_types=1);

namespace Wexample\SymfonyMailClient\Tests\Unit\Service;

use DirectoryTree\ImapEngine\Connection\Streams\FakeStream;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Entity\MailFolder;
use Wexample\SymfonyMailClient\Repository\MailFolderRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageLocationRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageSourceRepository;
use Wexample\SymfonyMailClient\Service\MailMessageImportService;
use Wexample\SymfonyMailClient\Service\MailSyncService;
use Wexample\SymfonyMailClient\Tests\Unit\Fixtures\TestUser;
use Wexample\SymfonyRemoteImap\Service\ImapConnector;
use Wexample\SymfonyWallet\Entity\AbstractCredential;

/**
 * A sync lets every entity go after each chunk it saves: the accounts a
 * command loaded before it are then instances the entity manager no longer
 * holds, and the next sync is handed one of them.
 */
class MailSyncServiceTest extends TestCase
{
    /** What a server says to a mailbox signing in and asking what its INBOX holds above the last UID read: nothing new. */
    private const array SERVER = [
        '* OK IMAP4rev1 Service Ready',
        'TAG1 OK LOGIN completed',
        '* LIST (\HasNoChildren) "/" "INBOX"',
        'TAG2 OK LIST completed',
        '* STATUS "INBOX" (MESSAGES 40 UIDNEXT 41 UIDVALIDITY 7)',
        'TAG3 OK STATUS completed',
        'TAG4 OK [READ-WRITE] SELECT completed',
        '* SEARCH',
        'TAG5 OK SEARCH completed',
        'TAG6 OK LOGOUT completed',
    ];

    public function testAnAccountLetGoByAnEarlierSyncFindsItsFolderWhereItWasLeft(): void
    {
        $credential = $this->createStub(AbstractCredential::class);
        $credential->method('getParameterValue')->willReturnMap([
            ['username', 'ada@example.org'],
            ['password', 'secret'],
            ['imap_host', 'mail.example.org'],
            ['imap_encryption', 'ssl'],
            ['imap_port', null],
        ]);

        // The account as the entity manager holds it, and the instance of it kept from before a clear().
        $held = new MailAccount(new TestUser(), $credential, 'ada@example.org');
        $letGo = new MailAccount($held->getOwner(), $credential, 'ada@example.org');
        $letGo->setId($held->getId());
        $folder = (new MailFolder($held, 'INBOX'))->resetUidValidity(7)->advanceLastUid(40);

        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('contains')->willReturnCallback(static fn (object $entity): bool => in_array($entity, [$held, $folder], true));
        $entityManager->method('find')->willReturnCallback(
            static fn (string $class, mixed $id): ?object => MailAccount::class === $class && $held->getId()->equals($id) ? $held : null
        );
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $folderRepository = $this->createStub(MailFolderRepository::class);
        $folderRepository->method('findOneBy')->willReturnCallback(
            static fn (array $criteria): ?MailFolder => ['account' => $held, 'path' => 'INBOX'] === $criteria ? $folder : null
        );
        $folderRepository->method('createNewMailFolder')->willReturnCallback(
            static fn (MailAccount $account, string $path): MailFolder => new MailFolder($account, $path)
        );

        $stream = (new FakeStream())->feed(self::SERVER);
        $service = new MailSyncService(
            $entityManager,
            new ImapConnector(null, $stream),
            $folderRepository,
            new MailMessageImportService(
                $entityManager,
                $this->createStub(MailMessageRepository::class),
                $this->createStub(MailMessageSourceRepository::class),
                $this->createStub(MailMessageLocationRepository::class),
            ),
        );

        $result = $service->syncFolder($letGo, 'INBOX');

        // The server is asked above the last UID read, not for the whole mailbox again.
        $stream->assertWritten('UID SEARCH UID 41:');
        // No second folder is made for the one that exists.
        $this->assertSame([], $persisted);
        $this->assertSame(0, $result->pending);
        // What the sync writes of the account lands on the one the entity manager holds.
        $this->assertNotNull($held->getSyncedAt());
    }
}
