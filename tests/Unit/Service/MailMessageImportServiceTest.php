<?php

declare(strict_types=1);

namespace Wexample\SymfonyMailClient\Tests\Unit\Service;

use DirectoryTree\ImapEngine\FileMessage;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Class\MailSyncResult;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Entity\MailFolder;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Repository\MailMessageLocationRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageSourceRepository;
use Wexample\SymfonyMailClient\Service\MailMessageImportService;
use Wexample\SymfonyMailClient\Tests\Unit\Fixtures\TestUser;

/**
 * What is read of a mail when it is first kept, on a server whose clock is
 * Paris's.
 */
class MailMessageImportServiceTest extends TestCase
{
    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    public function testAMailsDateIsKeptAsTheServersClockReadsThatInstant(): void
    {
        $date = $this->read("Date: Fri, 25 Dec 2026 09:00:00 -0800\r\n")->getDate();

        // A datetime column keeps the clock's reading, not the zone it was read in: nine in the morning in California is six in the evening here.
        $this->assertSame('2026-12-25 18:00:00', $date->format('Y-m-d H:i:s'));
        $this->assertSame(gmmktime(17, 0, 0, 12, 25, 2026), $date->getTimestamp());
    }

    public function testAMailWithoutADateKeepsNone(): void
    {
        $this->assertNull($this->read('')->getDate());
    }

    /** The message a mail becomes, its headers being a Message-ID, a subject and those given. */
    private function read(string $headers): MailMessage
    {
        $messageRepository = $this->createStub(MailMessageRepository::class);
        $messageRepository->method('createNewMailMessage')->willReturnCallback(
            static fn (UserEntityInterface $owner, string $fingerprint): MailMessage => new MailMessage($owner, $fingerprint)
        );

        $service = new MailMessageImportService(
            $this->createStub(EntityManagerInterface::class),
            $messageRepository,
            $this->createStub(MailMessageSourceRepository::class),
            $this->createStub(MailMessageLocationRepository::class),
        );

        $raw = "Message-ID: <carol@example.org>\r\n".$headers."Subject: Merry Christmas\r\n\r\nSee you soon.";
        $pending = [];
        $result = new MailSyncResult();
        $folder = new MailFolder(new MailAccount(new TestUser(), null, 'archive:master'), 'INBOX');

        $message = $service->findOrCreate($folder, new FileMessage($raw), $raw, false, $pending, $result);

        // What could not be read of a mail is said as a warning, not thrown.
        $this->assertSame([], $result->warnings);

        return $message;
    }
}
