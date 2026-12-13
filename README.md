# symfony-mail-client

Version: 4.0.0

## Table of Contents

- [Installation](#installation)
- [Introduction](#introduction)

## Installation

```php
// config/bundles.php
Wexample\SymfonyMailClient\WexampleSymfonyMailClientBundle::class => ['all' => true],
```

It reads mailboxes with `symfony-wallet` credentials an account holds (`OwnedCredentialInterface`), of a type declared with these parameters:

```yaml
# config/packages/wexample_symfony_wallet.yaml
wexample_symfony_wallet:
    types:
        mailbox:
            parameters:
                - { name: username }
                - { name: password, secret: true }
                - { name: imap_host }
                - { name: imap_encryption, default: ssl, choices: [ssl, starttls, none] }
                - { name: imap_port, required: false }
```

`mailbox` is the type it looks for unless told otherwise (`wexample_symfony_mail_client.credential_type`). Its entities point at the account and the credential classes of the app:

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        resolve_target_entities:
            Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface: App\Entity\User
            Wexample\SymfonyWallet\Entity\AbstractCredential: App\Entity\Credential
```

Then the migration of its tables: `bin/console doctrine:migrations:diff`.

`symfony-mail-client` brings an account's mails home: it reads mailboxes over IMAP (`symfony-remote-imap`) and keeps every mail in the application's base — what is read and searched in tables, the source as it arrived beside it.

A mail is its owner's, not an account's: received at two addresses, or found in a server's folder and again in an archive, it is one message, recognized by its Message-ID. The accounts and their folders are only where mails come from; how they are sorted and viewed is the application's.

Reading never changes a server: nothing is marked read, moved or removed there.
