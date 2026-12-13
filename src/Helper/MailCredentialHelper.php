<?php

namespace Wexample\SymfonyMailClient\Helper;

use Wexample\SymfonyRemoteImap\Class\ImapAccess;
use Wexample\SymfonyRemoteImap\Enum\ImapEncryption;
use Wexample\SymfonyWallet\Entity\AbstractCredential;

/**
 * How a mailbox's credential (the `credential_type`) opens it: its
 * parameters `username`, `password`, `imap_host`, `imap_encryption` and
 * `imap_port`.
 */
final class MailCredentialHelper
{
    public static function createImapAccess(AbstractCredential $credential): ImapAccess
    {
        $port = trim((string) $credential->getParameterValue('imap_port'));

        return new ImapAccess(
            host: trim((string) $credential->getParameterValue('imap_host')),
            username: trim((string) $credential->getParameterValue('username')),
            password: (string) $credential->getParameterValue('password'),
            encryption: ImapEncryption::tryFrom((string) $credential->getParameterValue('imap_encryption')) ?? ImapEncryption::Ssl,
            port: '' === $port ? null : (int) $port,
        );
    }
}
