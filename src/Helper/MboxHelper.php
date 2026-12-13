<?php

namespace Wexample\SymfonyMailClient\Helper;

use Generator;
use RuntimeException;

/**
 * Reads a mbox file a mail at a time, without loading it whole. A mail
 * starts on an envelope line: a bare `From ` — Thunderbird's IMAP offline
 * stores write it right after the mail before, no empty line between —, or a
 * dated one, `From - Mon Jan  1 00:00:00 2024`. Any other line starting with
 * `From ` is a mail's own. The envelope line is the mbox's: it is left out.
 */
final class MboxHelper
{
    /** A dated envelope: a sender, a day, a month, a time, maybe a zone, a year. */
    private const string DATED = '/^From \S+\s+(Mon|Tue|Wed|Thu|Fri|Sat|Sun)\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}(?:\s+[+-]\d{4})?\s+\d{4}/';

    /** @return Generator<int, string> Each mail, raw */
    public static function readMessages(string $path): Generator
    {
        if (! $handle = fopen($path, 'rb')) {
            throw new RuntimeException('Cannot open the mbox '.$path);
        }

        // Appended in place (`.=`): a mail of several megabytes is read in one pass, not copied at every line.
        $buffer = '';
        $started = false;

        try {
            while (false !== ($line = fgets($handle))) {
                if (self::isEnvelope($line)) {
                    if ($started && '' !== trim($buffer)) {
                        yield self::trimSeparator($buffer);
                    }

                    $buffer = '';
                    $started = true;

                    continue;
                }

                $buffer .= $line;
            }

            if ('' !== trim($buffer)) {
                yield self::trimSeparator($buffer);
            }
        } finally {
            fclose($handle);
        }
    }

    public static function isEnvelope(string $line): bool
    {
        return str_starts_with($line, 'From ')
            && ('' === trim(substr($line, 5)) || 1 === preg_match(self::DATED, $line));
    }

    /** The empty line closing a mail before the next envelope is the mbox's, not the mail's. */
    private static function trimSeparator(string $mail): string
    {
        return preg_replace('/\r?\n\z/', '', $mail);
    }
}
