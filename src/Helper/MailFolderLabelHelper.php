<?php

namespace Wexample\SymfonyMailClient\Helper;

/**
 * The label a folder gives the mails found in it. A folder sorted by its
 * owner — `PERSO/SANTE`, `WEX/TPA` — gives its own path; what every mailbox
 * has, whatever it is called, gives one label (`Envoyés`, `Brouillons`,
 * `Suivis`); what says nothing of a mail — `INBOX`, `[Gmail]/Tous les
 * messages`, a year under `Archives` — gives none, nor does a trash.
 */
final class MailFolderLabelHelper
{
    public const string LABEL_SENT = 'Envoyés';
    public const string LABEL_DRAFTS = 'Brouillons';
    public const string LABEL_FLAGGED = 'Suivis';

    /** What every mailbox has, by the names servers and clients give it. */
    private const array SPECIAL = [
        self::LABEL_SENT => ['sent', 'sent-1', 'sent items', 'sent messages', 'messages envoyés', 'éléments envoyés'],
        self::LABEL_DRAFTS => ['drafts', 'brouillons'],
        self::LABEL_FLAGGED => ['suivis', 'starred', 'flagged'],
    ];

    /** A folder holding nothing to keep. */
    private const array DISCARDED = ['trash', 'corbeille', 'deleted messages', 'junk', 'spam', 'unsent messages'];

    /** Segments saying where a mail is, not what it is about. */
    private const array NEUTRAL = ['inbox', 'inbox-1', '[gmail]', 'archives', 'archives-1', 'tous les messages', 'all mail', 'important'];

    public static function labelOf(string $path): ?string
    {
        $segments = array_values(array_filter(array_map(
            static fn (string $segment): string => trim(self::decode($segment)),
            explode('/', $path),
        ), static fn (string $segment): bool => '' !== $segment));

        foreach ($segments as $segment) {
            $lower = mb_strtolower($segment);

            if (in_array($lower, self::DISCARDED, true)) {
                return null;
            }

            foreach (self::SPECIAL as $label => $names) {
                if (in_array($lower, $names, true)) {
                    return $label;
                }
            }
        }

        $kept = array_filter($segments, static fn (string $segment): bool => ! in_array(mb_strtolower($segment), self::NEUTRAL, true) && ! preg_match('/^\d{4}$/', $segment));

        return [] === $kept ? null : implode('/', $kept);
    }

    /**
     * Whether a folder holds nothing to keep — a trash, a junk folder, whatever
     * a mailbox calls it: what a filter files there is thrown away.
     */
    public static function isDiscarded(string $path): bool
    {
        foreach (explode('/', $path) as $segment) {
            if (in_array(mb_strtolower(trim(self::decode($segment))), self::DISCARDED, true)) {
                return true;
            }
        }

        return false;
    }

    /** A folder name as IMAP writes it, modified UTF-7: `Messages envoy&AOk-s` → `Messages envoyés`. */
    public static function decode(string $name): string
    {
        if (! str_contains($name, '&')) {
            return $name;
        }

        $decoded = @mb_convert_encoding($name, 'UTF-8', 'UTF7-IMAP');

        return false === $decoded || '' === $decoded ? $name : $decoded;
    }
}
