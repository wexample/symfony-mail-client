<?php

namespace Wexample\SymfonyMailClient\Class;

/**
 * What one sync of a folder did: the mails the server held above what was
 * already read, those fetched now, how many were new here and how many
 * already known — the same mail found again, in another folder or account.
 */
final class MailSyncResult
{
    /** UIDs above the last one read, before any limit. */
    public int $pending = 0;

    public int $fetched = 0;

    public int $created = 0;

    public int $known = 0;

    /** Its UIDVALIDITY changed: it was read again from the start. */
    public bool $reset = false;

    /** @var list<string> What could not be read of a mail — its source is kept all the same. */
    public array $warnings = [];
}
