<?php

namespace Wexample\SymfonyMailClient\Service;

use Doctrine\ORM\EntityManagerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Helper\ThunderbirdFilterHelper;
use Wexample\SymfonyMailClient\Repository\MailFilterRepository;

/**
 * An owner's Thunderbird filters, every `msgFilterRules.dat` under a profile
 * directory — or a copy of one —, each file a source named after its
 * directory: imported again, a source's rules are replaced, not added.
 */
final readonly class ThunderbirdFilterImportService
{
    public const string FILE = 'msgFilterRules.dat';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailFilterRepository $filterRepository,
    ) {
    }

    /**
     * @param array<string, string> $addresses The address of each account directory (readAccountDirectories)
     * @param string $sourcePrefix What the sources are named under: `thunderbird`
     *
     * @return array<string, int> The rules imported, by source
     */
    public function import(UserEntityInterface $owner, string $directory, array $addresses = [], string $sourcePrefix = 'thunderbird'): array
    {
        $imported = [];
        $directory = rtrim($directory, '/');

        foreach ($this->findFiles($directory) as $file) {
            $relative = ltrim(substr(dirname($file), strlen($directory)), '/');
            $source = $sourcePrefix.'/'.$relative;
            $this->filterRepository->deleteOfSource($owner, $source);

            foreach (ThunderbirdFilterHelper::parse((string) file_get_contents($file)) as $position => $rule) {
                $this->entityManager->persist($this->filterRepository->createNewMailFilter(
                    $owner,
                    $source,
                    $addresses[$relative] ?? null,
                    $position,
                    $rule['name'],
                    $rule['enabled'],
                    $rule['match'],
                    $rule['conditions'],
                    $rule['actions'],
                    $rule['raw'],
                ));
                $imported[$source] = ($imported[$source] ?? 0) + 1;
            }
        }

        $this->entityManager->flush();
        ksort($imported);

        return $imported;
    }

    /** @return list<string> */
    private function findFiles(string $directory): array
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if (self::FILE === $file->getFilename() && $file->getSize() > 0) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
