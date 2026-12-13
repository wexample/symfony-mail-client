<?php

namespace Wexample\SymfonyMailClient\Class;

/**
 * Which of an owner's mails a list shows: a view — every mail, the unread
 * ones, those left to sort by hand, the trash — and maybe a label. The trash
 * shows only in its own view.
 */
final readonly class MailMessageQuery
{
    public const string VIEW_ALL = 'all';
    public const string VIEW_UNREAD = 'unread';
    public const string VIEW_UNSORTED = 'unsorted';
    public const string VIEW_TRASH = 'trash';

    public const array VIEWS = [self::VIEW_ALL, self::VIEW_UNREAD, self::VIEW_UNSORTED, self::VIEW_TRASH];

    public function __construct(
        public string $view = self::VIEW_ALL,
        public ?string $labelId = null,
    ) {
    }

    /** From what a page was asked: an unknown view is every mail. */
    public static function from(?string $view, ?string $labelId): self
    {
        return new self(
            in_array($view, self::VIEWS, true) ? $view : self::VIEW_ALL,
            '' === (string) $labelId ? null : $labelId,
        );
    }
}
