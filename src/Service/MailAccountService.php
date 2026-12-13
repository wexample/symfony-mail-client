<?php

namespace Wexample\SymfonyMailClient\Service;

use Doctrine\ORM\EntityManagerInterface;
use Wexample\SymfonyMailClient\Entity\MailAccount;
use Wexample\SymfonyMailClient\Repository\MailAccountRepository;
use Wexample\SymfonyWallet\Entity\AbstractCredential;
use Wexample\SymfonyWallet\Interface\OwnedCredentialInterface;

/**
 * The accounts mails are read from: one per credential of the
 * `credential_type` an account holds (symfony-wallet's
 * OwnedCredentialInterface), added the first time they are asked for.
 */
final readonly class MailAccountService
{
    /**
     * @param class-string<AbstractCredential>|null $credentialClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailAccountRepository $accountRepository,
        private string $credentialType,
        private ?string $credentialClass,
    ) {
    }

    /**
     * Every mailbox credential's account, those missing added — not saved
     * when `$persist` is false, to say what would be read without writing.
     *
     * @return list<MailAccount>
     */
    public function getAccounts(bool $persist = true): array
    {
        if (null === $this->credentialClass || ! is_a($this->credentialClass, OwnedCredentialInterface::class, true)) {
            return [];
        }

        $accounts = [];

        /** @var AbstractCredential&OwnedCredentialInterface $credential */
        foreach ($this->entityManager->getRepository($this->credentialClass)->findBy(['type' => $this->credentialType], ['title' => 'ASC']) as $credential) {
            if (null === $owner = $credential->getOwner()) {
                continue;
            }

            $account = $this->accountRepository->findOneBy(['credential' => $credential]);

            if (null === $account) {
                $address = trim((string) $credential->getParameterValue('username')) ?: (string) $credential->getTitle();
                $account = $this->accountRepository->createNewMailAccount($owner, $credential, $address);

                if ($persist) {
                    $this->entityManager->persist($account);
                }
            }

            $accounts[] = $account;
        }

        if ($persist) {
            $this->entityManager->flush();
        }

        return $accounts;
    }
}
