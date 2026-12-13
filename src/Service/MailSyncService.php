<?php

namespace Wexample\SymfonyMailClient\Service;

use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Throwable;
use Wexample\SymfonyMailClient\Class\MailSyncResult;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Entity\MailFolder;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLocation;
use Wexample\SymfonyMailClient\Helper\MailCredentialHelper;
use Wexample\SymfonyMailClient\Helper\MailMessageHelper;
use Wexample\SymfonyMailClient\Repository\MailFolderRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageLocationRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageSourceRepository;
use Wexample\SymfonyRemoteImap\Service\ImapConnector;

/**
 * Brings a folder's new mails home: those above the highest UID read, oldest
 * first, a chunk at a time — each saved before the next is asked, so a sync
 * stopped resumes where it was. Reads only: nothing is marked read, moved or
 * removed on the server.
 */
final readonly class MailSyncService
{
    /** Mails fetched, saved and let go at once. */
    public const int CHUNK = 20;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ImapConnector $connector,
        private MailFolderRepository $folderRepository,
        private MailMessageRepository $messageRepository,
        private MailMessageSourceRepository $sourceRepository,
        private MailMessageLocationRepository $locationRepository,
    ) {
    }

    /**
     * @param int|null $limit At most this many mails this time; the rest at the next
     * @param bool $dryRun Count what would be fetched, write nothing
     * @param callable(MailSyncResult): void|null $onChunk Told after each chunk saved
     */
    public function syncFolder(MailAccount $account, string $path, ?int $limit = null, bool $dryRun = false, ?callable $onChunk = null): MailSyncResult
    {
        $credential = $account->getCredential() ?? throw new RuntimeException(sprintf('The account %s has no credential any more.', $account->getAddress()));
        $result = new MailSyncResult();
        $mailbox = $this->connector->open(MailCredentialHelper::createImapAccess($credential));

        try {
            $remote = $mailbox->folders()->findOrFail($path);
            $uidValidity = (int) ($remote->status()['UIDVALIDITY'] ?? 0);
            $folder = $this->findFolder($account, $path, $dryRun);

            if ($folder->getUidValidity() !== $uidValidity) {
                $result->reset = null !== $folder->getUidValidity();

                if (! $dryRun) {
                    // Its UIDs were numbered under another validity: where its mails were is read again.
                    $this->entityManager->createQuery('DELETE FROM '.MailMessageLocation::class.' location WHERE location.folder = :folder')
                        ->setParameter('folder', $folder)
                        ->execute();
                }

                $folder->resetUidValidity($uidValidity);
            }

            $lastUid = $folder->getLastUid();
            // `n:*` holds the highest UID even below n: those not above the last read are dropped.
            $uids = array_values(array_filter(
                array_map('intval', $remote->messages()->uid($lastUid + 1, INF)->uids()->all()),
                static fn (int $uid): bool => $uid > $lastUid,
            ));
            sort($uids);
            $result->pending = count($uids);

            if (null !== $limit) {
                $uids = array_slice($uids, 0, $limit);
            }

            if ($dryRun) {
                return $result;
            }

            $accountId = $account->getId();
            $folderId = $folder->getId();

            foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                $this->importChunk($remote, $account, $folder, $chunk, $result);
                $folder->advanceLastUid(max($chunk));
                $this->entityManager->flush();

                if (null !== $onChunk) {
                    $onChunk($result);
                }

                // Let the chunk's mails go, sources included, before the next.
                $this->entityManager->clear();
                $account = $this->entityManager->find(MailAccount::class, $accountId);
                $folder = $this->entityManager->find(MailFolder::class, $folderId);
            }

            $folder->markSynced();
            $account->markSynced();
            $this->entityManager->flush();
        } finally {
            $mailbox->disconnect();
        }

        return $result;
    }

    private function findFolder(MailAccount $account, string $path, bool $dryRun): MailFolder
    {
        $folder = $this->entityManager->contains($account)
            ? $this->folderRepository->findOneBy(['account' => $account, 'path' => $path])
            : null;

        if (null === $folder) {
            $folder = $this->folderRepository->createNewMailFolder($account, $path);

            if (! $dryRun) {
                $this->entityManager->persist($folder);
            }
        }

        return $folder;
    }

    /**
     * A chunk in two steps: its headers first, then the bodies of the mails
     * not here yet — one found again, in another folder, costs a header, not
     * a download.
     *
     * @param list<int> $uids
     */
    private function importChunk(FolderInterface $remote, MailAccount $account, MailFolder $folder, array $uids, MailSyncResult $result): void
    {
        $owner = $account->getOwner();
        /** @var array<string, MailMessage> $created Those of this chunk, not flushed yet. */
        $created = [];
        $toFetch = [];

        $heads = $remote->messages()
            ->leaveUnread()
            ->uid($uids)
            ->withHeaders()
            ->withFlags()
            ->get();

        /** @var MessageInterface $head */
        foreach ($heads as $head) {
            $messageId = $this->readMessageId($head);
            $message = null === $messageId
                ? null
                : $this->messageRepository->findOneBy(['owner' => $owner, 'fingerprint' => MailMessageHelper::fingerprint($messageId, '')]);

            if (null === $message) {
                $toFetch[] = $head->uid();

                continue;
            }

            ++$result->fetched;
            ++$result->known;
            $this->addLocation($message, $folder, $head);
        }

        if ([] === $toFetch) {
            return;
        }

        $messages = $remote->messages()
            ->leaveUnread()
            ->uid($toFetch)
            ->withHeaders()
            ->withBody()
            ->withFlags()
            ->withSize()
            ->get();

        /** @var MessageInterface $remoteMessage */
        foreach ($messages as $remoteMessage) {
            ++$result->fetched;
            $raw = (string) $remoteMessage;
            $messageId = $this->readMessageId($remoteMessage);
            $fingerprint = MailMessageHelper::fingerprint($messageId, $raw);
            $message = $created[$fingerprint] ?? $this->messageRepository->findOneBy(['owner' => $owner, 'fingerprint' => $fingerprint]);

            if (null !== $message) {
                ++$result->known;
            } else {
                $message = $this->messageRepository->createNewMailMessage($owner, $fingerprint);
                $message->setMessageId($messageId);
                $message->setSize($remoteMessage->size());
                $message->setSeen(in_array('\\Seen', $remoteMessage->flags(), true));

                try {
                    $this->read($remoteMessage, $message);
                } catch (Throwable $e) {
                    $result->warnings[] = sprintf('UID %d of %s: %s', $remoteMessage->uid(), $folder->getPath(), $e->getMessage());
                }

                $this->entityManager->persist($message);
                $this->entityManager->persist($this->sourceRepository->createNewMailMessageSource($message, $raw));
                $created[$fingerprint] = $message;
                ++$result->created;
            }

            $this->addLocation($message, $folder, $remoteMessage);
        }
    }

    private function readMessageId(MessageInterface $message): ?string
    {
        try {
            return MailMessageHelper::normalizeMessageId($message->messageId());
        } catch (Throwable) {
            return null;
        }
    }

    private function addLocation(MailMessage $message, MailFolder $folder, MessageInterface $remoteMessage): void
    {
        $this->entityManager->persist($this->locationRepository->createNewMailMessageLocation(
            $message,
            $folder,
            $remoteMessage->uid(),
            array_values($remoteMessage->flags()),
        ));
    }

    /** What is read and searched of a mail; its source is kept whatever this manages. */
    private function read(MessageInterface $remoteMessage, MailMessage $message): void
    {
        $address = static fn (?object $address): ?array => null === $address ? null : [
            'email' => $address->email(),
            'name' => (string) MailMessageHelper::sanitizeText($address->name()),
        ];
        $addresses = static fn (array $list): array => array_values(array_filter(array_map($address, $list)));

        $message
            ->setSubject(MailMessageHelper::sanitizeText($remoteMessage->subject()))
            ->setFrom($address($remoteMessage->from()))
            ->setTo($addresses($remoteMessage->to()))
            ->setCc($addresses($remoteMessage->cc()))
            ->setBcc($addresses($remoteMessage->bcc()))
            ->setReplyTo($address($remoteMessage->replyTo()))
            ->setDate($remoteMessage->date()?->toDateTimeImmutable())
            ->setText(MailMessageHelper::sanitizeText($remoteMessage->text()))
            ->setHtml(MailMessageHelper::sanitizeText($remoteMessage->html()))
            ->setInReplyTo(MailMessageHelper::extractMessageIds($remoteMessage->header('In-Reply-To')?->getRawValue()))
            ->setReferences(MailMessageHelper::extractMessageIds($remoteMessage->header('References')?->getRawValue()))
            ->setAttachmentCount($remoteMessage->attachmentCount());
    }
}
