<?php

namespace Wexample\SymfonyMailClient\Service;

use DateTimeZone;
use DirectoryTree\ImapEngine\MessageInterface;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;
use Wexample\SymfonyMailClient\Class\MailSyncResult;
use Wexample\SymfonyMailClient\Entity\MailFolder;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLocation;
use Wexample\SymfonyMailClient\Helper\MailMessageHelper;
use Wexample\SymfonyMailClient\Repository\MailMessageLocationRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageSourceRepository;

/**
 * A mail kept, wherever it was read — a server, an .eml, a mbox —: the
 * owner's message it is, created when it is not here yet, recognized by its
 * fingerprint when it is; and where it was found. Saves nothing: the caller
 * flushes, a chunk at a time.
 */
final readonly class MailMessageImportService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailMessageRepository $messageRepository,
        private MailMessageSourceRepository $sourceRepository,
        private MailMessageLocationRepository $locationRepository,
    ) {
    }

    public function readMessageId(MessageInterface $message): ?string
    {
        try {
            return MailMessageHelper::normalizeMessageId($message->messageId());
        } catch (Throwable) {
            return null;
        }
    }

    /** The owner's message of that Message-ID, already here; null, none or not known. */
    public function findByMessageId(MailFolder $folder, ?string $messageId): ?MailMessage
    {
        return null === $messageId ? null : $this->messageRepository->findOneBy([
            'owner' => $folder->getAccount()->getOwner(),
            'fingerprint' => MailMessageHelper::fingerprint($messageId, ''),
        ]);
    }

    /**
     * The owner's message a mail is: found, or created with its source.
     *
     * @param array<string, MailMessage> $pending Those created since the last flush, by fingerprint
     */
    public function findOrCreate(MailFolder $folder, MessageInterface $mail, string $raw, bool $seen, array &$pending, MailSyncResult $result): MailMessage
    {
        $owner = $folder->getAccount()->getOwner();
        $messageId = $this->readMessageId($mail);
        $fingerprint = MailMessageHelper::fingerprint($messageId, $raw);
        $message = $pending[$fingerprint] ?? $this->messageRepository->findOneBy(['owner' => $owner, 'fingerprint' => $fingerprint]);

        if (null !== $message) {
            ++$result->known;

            return $message;
        }

        $message = $this->messageRepository->createNewMailMessage($owner, $fingerprint);
        $message->setMessageId($messageId);
        $message->setSize($mail->size());
        $message->setSeen($seen);

        try {
            $this->read($mail, $message);
        } catch (Throwable $e) {
            $result->warnings[] = sprintf('%s in %s: %s', $messageId ?? substr($fingerprint, 0, 20), $folder->getPath(), $e->getMessage());
        }

        $this->entityManager->persist($message);
        $this->entityManager->persist($this->sourceRepository->createNewMailMessageSource($message, $raw));
        $pending[$fingerprint] = $message;
        ++$result->created;

        return $message;
    }

    /**
     * Where a mail was found. Read there, it is read: a mail read in one of
     * its places is read here.
     *
     * @param list<string> $flags
     */
    public function addLocation(MailMessage $message, MailFolder $folder, int $uid, array $flags): MailMessageLocation
    {
        if (! $message->isSeen() && in_array('\\Seen', $flags, true)) {
            $message->setSeen(true);
        }

        $location = $this->locationRepository->createNewMailMessageLocation($message, $folder, $uid, $flags);
        $this->entityManager->persist($location);

        return $location;
    }

    /** What is read and searched of a mail; its source is kept whatever this manages. */
    private function read(MessageInterface $mail, MailMessage $message): void
    {
        $address = static fn (?object $address): ?array => null === $address ? null : [
            'email' => $address->email(),
            'name' => (string) MailMessageHelper::sanitizeText($address->name()),
        ];
        $addresses = static fn (array $list): array => array_values(array_filter(array_map($address, $list)));
        // A datetime column keeps what the clock reads, not its zone, and is read back as this server's:
        // the date is turned from its sender's offset into it first.
        $date = $mail->date()?->toDateTimeImmutable()->setTimezone(new DateTimeZone(date_default_timezone_get()));

        $message
            ->setSubject(MailMessageHelper::sanitizeText($mail->subject()))
            ->setFrom($address($mail->from()))
            ->setTo($addresses($mail->to()))
            ->setCc($addresses($mail->cc()))
            ->setBcc($addresses($mail->bcc()))
            ->setReplyTo($address($mail->replyTo()))
            ->setDate($date)
            ->setText(MailMessageHelper::sanitizeText($mail->text()))
            ->setHtml(MailMessageHelper::sanitizeText($mail->html()))
            ->setInReplyTo(MailMessageHelper::extractMessageIds($mail->header('In-Reply-To')?->getRawValue()))
            ->setReferences(MailMessageHelper::extractMessageIds($mail->header('References')?->getRawValue()))
            ->setAttachmentCount($mail->attachmentCount());
    }
}
