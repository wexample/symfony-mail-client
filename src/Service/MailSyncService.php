<?php

namespace Wexample\SymfonyMailClient\Service;

use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\MailboxInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Wexample\SymfonyMailClient\Class\MailSyncResult;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Entity\MailFolder;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLocation;
use Wexample\SymfonyMailClient\Helper\MailCredentialHelper;
use Wexample\SymfonyMailClient\Repository\MailFolderRepository;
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
        private MailMessageImportService $importService,
    ) {
    }

    /**
     * @param int|null $limit At most this many mails this time; the rest at the next
     * @param bool $dryRun Count what would be fetched, write nothing
     * @param callable(MailSyncResult): void|null $onChunk Told after each chunk saved
     */
    public function syncFolder(MailAccount $account, string $path, ?int $limit = null, bool $dryRun = false, ?callable $onChunk = null): MailSyncResult
    {
        // An earlier sync lets every entity go after each chunk: an account loaded before it is read
        // again, or its folder would be taken for a new one. Not saved yet — a dry run —, it is kept as given.
        $account = $this->entityManager->find(MailAccount::class, $account->getId()) ?? $account;
        $credential = $account->getCredential() ?? throw new RuntimeException(sprintf('The account %s has no credential any more.', $account->getAddress()));
        $result = new MailSyncResult();

        // One session with the server for the whole of it: opened, told and closed by the connector.
        $this->connector->session(
            MailCredentialHelper::createImapAccess($credential),
            function (MailboxInterface $mailbox) use ($account, $path, $limit, $dryRun, $onChunk, $result): void {
                $this->syncMailbox($mailbox, $account, $path, $limit, $dryRun, $onChunk, $result);
            }
        );

        return $result;
    }

    /**
     * What syncFolder() does once the mailbox is open; $result is filled as it goes.
     *
     * @param callable(MailSyncResult): void|null $onChunk
     */
    private function syncMailbox(MailboxInterface $mailbox, MailAccount $account, string $path, ?int $limit, bool $dryRun, ?callable $onChunk, MailSyncResult $result): void
    {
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
            return;
        }

        $accountId = $account->getId();
        $folderId = $folder->getId();

        foreach (array_chunk($uids, self::CHUNK) as $chunk) {
            $this->importChunk($remote, $folder, $chunk, $result);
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
    private function importChunk(FolderInterface $remote, MailFolder $folder, array $uids, MailSyncResult $result): void
    {
        /** @var array<string, MailMessage> $pending */
        $pending = [];
        $toFetch = [];

        $heads = $remote->messages()
            ->leaveUnread()
            ->uid($uids)
            ->withHeaders()
            ->withFlags()
            ->get();

        /** @var MessageInterface $head */
        foreach ($heads as $head) {
            $message = $this->importService->findByMessageId($folder, $this->importService->readMessageId($head));

            if (null === $message) {
                $toFetch[] = $head->uid();

                continue;
            }

            ++$result->fetched;
            ++$result->known;
            $this->importService->addLocation($message, $folder, $head->uid(), array_values($head->flags()));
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
            $flags = array_values($remoteMessage->flags());
            $message = $this->importService->findOrCreate($folder, $remoteMessage, (string) $remoteMessage, in_array('\\Seen', $flags, true), $pending, $result);
            $this->importService->addLocation($message, $folder, $remoteMessage->uid(), $flags);
        }
    }
}
