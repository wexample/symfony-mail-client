<?php

namespace Wexample\SymfonyMailClient\Class;

/**
 * What a sort did: the mails gone over, the labels put — by label —, those
 * marked read or put in the trash, and those left with nothing: to sort by
 * hand.
 */
final class MailSortResult
{
    public int $sorted = 0;

    /** Mails wearing at least one label. */
    public int $withLabel = 0;

    /** @var array<string, int> Mails labelled, by label path */
    public array $labelled = [];

    public int $markedRead = 0;

    public int $trashed = 0;

    /** Neither labelled nor in the trash: left to sort by hand. */
    public int $unsorted = 0;
}
