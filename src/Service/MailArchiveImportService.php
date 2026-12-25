<?php

namespace Wexample\SymfonyMailClient\Service;

use DirectoryTree\ImapEngine\FileMessage;
use Doctrine\ORM\EntityManagerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Class\MailSyncResult;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Entity\MailFolder;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLocation;
use Wexample\SymfonyMailClient\Helper\MboxHelper;
use Wexample\SymfonyMailClient\Repository\MailAccountRepository;
use Wexample\SymfonyMailClient\Repository\MailFolderRepository;

/**
 * Mails kept on disk brought in once: a directory of .eml files, or the mbox
 * files of a Thunderbird profile's Local Folders. The archive is an account
 * of its own, never synced (`archive:<name>`), whose folders keep the
 * directories' structure — what sorting here will start from. A mail already
 * here is not stored again; imported twice, an archive adds nothing. Reads
 * only: nothing on disk changes.
 */
final readonly class MailArchiveImportService
{
    /** Mails saved and let go at once. */
    public const int CHUNK = 50;

    /** Thunderbird's X-Mozilla-Status: read, and removed but not compacted away yet. */
    private const int MOZILLA_READ = 0x0001;
    private const int MOZILLA_EXPUNGED = 0x0008;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailAccountRepository $accountRepository,
        private MailFolderRepository $folderRepository,
        private MailMessageImportService $importService,
    ) {
    }

    /**
     * Every .eml under a directory, its folder the directory it is in —
     * `$strip` leading parts left out: 1 makes `2024/PERSO/SANTE` the folder
     * `PERSO/SANTE`. Directories starting with a dot are left out.
     *
     * @param list<string> $exclude Folders left out, as named once stripped
     * @param callable(MailSyncResult): void|null $onChunk
     */
    public function importEml(UserEntityInterface $owner, string $name, string $directory, int $strip = 0, array $exclude = [], bool $dryRun = false, ?callable $onChunk = null): MailSyncResult
    {
        $files = [];

        foreach ($this->findFiles($directory, static fn (SplFileInfo $file): bool => 'eml' === strtolower($file->getExtension())) as $relative) {
            // A file at the root is in no directory, which `dirname()` writes `.`: not a folder's name.
            $parent = dirname($relative);
            $folder = implode('/', array_slice('.' === $parent ? [] : explode('/', $parent), $strip)) ?: 'INBOX';

            if (! in_array($folder, $exclude, true)) {
                $files[$folder][] = $relative;
            }
        }

        return $this->import($owner, $name, $files, false, $dryRun, $onChunk, static function (string $relative) use ($directory): iterable {
            yield (string) file_get_contents($directory.'/'.$relative);
        });
    }

    /**
     * Every mbox of a Thunderbird profile's Local Folders, its folder its path
     * with `.sbd` dropped: `PERSO.sbd/SANTE` is `PERSO/SANTE`. A mail
     * Thunderbird removed but did not compact away yet is left out; its read
     * state is kept.
     *
     * @param list<string> $exclude Folders left out, at any depth: `Trash`, `SPAM`…
     * @param callable(MailSyncResult): void|null $onChunk
     */
    public function importMbox(UserEntityInterface $owner, string $name, string $directory, array $exclude = [], bool $dryRun = false, ?callable $onChunk = null): MailSyncResult
    {
        $files = [];
        // A folder may be named with a dot (`amazon.fr`): such a file is a mbox when it starts as one,
        // which an index (`.msf`) or the filters (`.dat`) do not.
        $isMbox = static fn (SplFileInfo $file): bool => $file->getSize() > 0
            && ('' === $file->getExtension() || self::startsOnEnvelope($file->getPathname()));

        foreach ($this->findFiles($directory, $isMbox) as $relative) {
            $folder = str_replace('.sbd/', '/', $relative);

            // Left out wherever it lies: `Trash`, as `INBOX/Trash` or `imap.gmail.com/[Gmail]/Corbeille`.
            if ([] === array_intersect(explode('/', $folder), $exclude)) {
                $files[$folder][] = $relative;
            }
        }

        return $this->import($owner, $name, $files, true, $dryRun, $onChunk, static function (string $relative) use ($directory): iterable {
            yield from MboxHelper::readMessages($directory.'/'.$relative);
        });
    }

    /**
     * @param array<string, list<string>> $files By folder
     * @param bool $skipExpunged Leave out what Thunderbird removed: a mbox's, not an .eml's, which may carry the header of the mbox it was taken from
     * @param callable(string): iterable<string> $read The mails of a file, raw
     */
    private function import(UserEntityInterface $owner, string $name, array $files, bool $skipExpunged, bool $dryRun, ?callable $onChunk, callable $read): MailSyncResult
    {
        ksort($files);
        $result = new MailSyncResult();
        /** @var array<string, true> $seen What a dry run met, by Message-ID */
        $seen = [];
        $account = $this->findAccount($owner, MailAccount::ARCHIVE_PREFIX.$name, $dryRun);

        foreach ($files as $path => $relatives) {
            $folder = $this->findFolder($account, $path, $dryRun);
            $folderId = $folder->getId();
            $accountId = $account->getId();
            $uid = $this->entityManager->contains($folder) ? $this->getLastUid($folder) : 0;
            /** @var array<string, MailMessage> $pending */
            $pending = [];
            $count = 0;

            foreach ($relatives as $relative) {
                foreach ($read($relative) as $raw) {
                    ++$result->pending;
                    $mail = new FileMessage($raw);
                    $status = hexdec((string) ($mail->header('X-Mozilla-Status')?->getValue() ?? '0'));

                    if ($skipExpunged && ($status & self::MOZILLA_EXPUNGED)) {
                        ++$result->skipped;

                        continue;
                    }

                    ++$result->fetched;

                    if ($dryRun) {
                        // What would be new, read only: here already, or met earlier in this archive.
                        $messageId = $this->importService->readMessageId($mail);
                        $key = $messageId ?? hash('sha256', $raw);

                        if (isset($seen[$key]) || null !== $this->importService->findByMessageId($folder, $messageId)) {
                            ++$result->known;
                        } else {
                            ++$result->created;
                            $result->bytes += strlen($raw);
                        }

                        $seen[$key] = true;

                        continue;
                    }

                    $message = $this->importService->findOrCreate($folder, $mail, $raw, (bool) ($status & self::MOZILLA_READ), $pending, $result);

                    // Imported again, found where it already is: nothing to add.
                    if (! $this->isLocatedIn($message, $folder)) {
                        $this->importService->addLocation($message, $folder, ++$uid, ($status & self::MOZILLA_READ) ? ['\\Seen'] : []);
                    }

                    if (0 === ++$count % self::CHUNK) {
                        $this->entityManager->flush();
                        $this->entityManager->clear();
                        $pending = [];
                        $folder = $this->entityManager->find(MailFolder::class, $folderId);
                        $account = $this->entityManager->find(MailAccount::class, $accountId);

                        if (null !== $onChunk) {
                            $onChunk($result);
                        }
                    }
                }
            }

            if (! $dryRun) {
                $folder->markSynced();
                $this->entityManager->flush();
                $this->entityManager->clear();
                $account = $this->entityManager->find(MailAccount::class, $accountId);
            }
        }

        if (! $dryRun) {
            $account->markSynced();
            $this->entityManager->flush();
        }

        return $result;
    }

    private function findAccount(UserEntityInterface $owner, string $address, bool $dryRun): MailAccount
    {
        $account = $this->accountRepository->findOneBy(['owner' => $owner, 'address' => $address]);

        if (null === $account) {
            $account = $this->accountRepository->createNewMailAccount($owner, null, $address);

            if (! $dryRun) {
                $this->entityManager->persist($account);
                $this->entityManager->flush();
            }
        }

        return $account;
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
                $this->entityManager->flush();
            }
        }

        return $folder;
    }

    /** The highest place given in an archive's folder: a mail has no UID there, its place stands for one. */
    private function getLastUid(MailFolder $folder): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('MAX(location.uid)')
            ->from(MailMessageLocation::class, 'location')
            ->andWhere('location.folder = :folder')
            ->setParameter('folder', $folder)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function isLocatedIn(MailMessage $message, MailFolder $folder): bool
    {
        return $this->entityManager->contains($message)
            && null !== $this->entityManager->getRepository(MailMessageLocation::class)->findOneBy(['message' => $message, 'folder' => $folder]);
    }

    /** Whether a file starts as a mbox does, on an envelope line; only its first bytes are read. */
    private static function startsOnEnvelope(string $path): bool
    {
        if (! $handle = fopen($path, 'rb')) {
            return false;
        }

        try {
            return MboxHelper::isEnvelope((string) fgets($handle, 1024));
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param callable(SplFileInfo): bool $accept
     *
     * @return list<string> Relative to the directory, sorted
     */
    private function findFiles(string $directory, callable $accept): array
    {
        $directory = rtrim($directory, '/');
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            $relative = substr($file->getPathname(), strlen($directory) + 1);

            // A directory starting with a dot — a backup, a trash — is not mail kept.
            if (preg_match('~(^|/)\.~', $relative) || ! $accept($file)) {
                continue;
            }

            $files[] = $relative;
        }

        sort($files);

        return $files;
    }
}
